<?php

declare(strict_types=1);

namespace Drupal\ruby_engage;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreExpirableInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\ruby_booking\BookingManager;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Psr\Log\LoggerInterface;

/**
 * Reminders, the live "your turn" link and the after-visit email.
 *
 * Emails carry no medical details: dates, times, references and links only.
 */
final class Engagement {

  /**
   * How long a "your turn" link works, in seconds.
   */
  public const TURN_TTL = 36 * 3600;

  /**
   * How long a feedback link works, in seconds.
   */
  public const FEEDBACK_TTL = 14 * 86400;

  /**
   * Days ahead a follow-up reminder is sent.
   */
  public const FOLLOW_UP_NOTICE_DAYS = 2;

  /**
   * Constructs the service.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly QueueManager $queue,
    private readonly BookingManager $bookings,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly StateInterface $state,
    private readonly KeyValueExpirableFactoryInterface $keyValue,
    private readonly MailManagerInterface $mailManager,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * The settings.
   */
  public function settings(): ImmutableConfig {
    return $this->configFactory->get('ruby_engage.settings');
  }

  /**
   * The private link where a patient follows their place in the queue.
   */
  public function turnUrl(Visit $visit): Url {
    return Url::fromRoute('ruby_engage.turn', ['token' => $this->token('turn', $visit, self::TURN_TTL)], ['absolute' => TRUE]);
  }

  /**
   * The private link to rate a visit.
   */
  public function feedbackUrl(Visit $visit): Url {
    return Url::fromRoute('ruby_engage.feedback', ['token' => $this->token('feedback', $visit, self::FEEDBACK_TTL)], ['absolute' => TRUE]);
  }

  /**
   * The visit a link belongs to, if the link still works.
   */
  public function visitFor(string $kind, string $token): ?Visit {
    $id = $this->store($kind . '_token')->get($token);
    $visit = $id ? $this->entityTypeManager->getStorage('ruby_visit')->load($id) : NULL;
    return $visit instanceof Visit ? $visit : NULL;
  }

  /**
   * What the "your turn" page shows: token and place in line, never a name.
   *
   * @return array
   *   Keys token, status, ahead (patients before them), minutes and done.
   */
  public function turnState(Visit $visit): array {
    $status = $visit->status();
    $done = in_array($status, ['completed', 'no_show', 'cancelled'], TRUE);
    $ahead = 0;
    if (in_array($status, QueueManager::WAITING, TRUE)) {
      $ahead = (int) $this->entityTypeManager->getStorage('ruby_visit')->getQuery()->accessCheck(FALSE)
        ->condition('visit_date', $visit->get('visit_date')->value)
        ->condition('shift', $visit->get('shift')->value)
        ->condition('status', QueueManager::WAITING, 'IN')
        ->condition('token_number', (int) $visit->get('token_number')->value, '<')
        ->count()
        ->execute();
    }
    $doctors = max(1, $this->queue->doctorsOnDuty((string) $visit->get('visit_date')->value, (string) $visit->get('shift')->value));
    return [
      'token' => (string) $visit->get('token')->value,
      'status' => $status,
      'ahead' => $ahead,
      'minutes' => (int) ceil(($ahead + 1) / $doctors) * $this->queue->averageConsultMinutes(),
      'done' => $done,
    ];
  }

  /**
   * Emails the "your turn" link when a patient with an email joins the queue.
   */
  public function sendTurnLink(Visit $visit): void {
    $email = (string) ($visit->patient()?->get('email')->value ?? '');
    if ($email === '') {
      return;
    }
    $this->mail('turn_link', $email, [
      'name' => (string) $visit->patient()->get('first_name')->value,
      'token' => (string) $visit->get('token')->value,
      'url' => $this->turnUrl($visit)->toString(),
    ]);
  }

  /**
   * Daily jobs, each once a day after its time (cron).
   *
   * @return array<string, int>
   *   Emails sent, by kind.
   */
  public function cron(): array {
    $sent = [];
    $today = $this->queue->today();
    $now = $this->queue->clinicMinutes();
    $settings = $this->settings();
    if ($settings->get('reminders') && $now >= QueueManager::minutes((string) ($settings->get('reminder_after') ?: '18:00'))
      && $this->state->get('ruby_engage.reminders_sent') !== $today) {
      $this->state->set('ruby_engage.reminders_sent', $today);
      $sent['booking_reminder'] = $this->sendBookingReminders($today);
      $sent['follow_up_reminder'] = $this->sendFollowUpReminders($today);
    }
    if ($settings->get('feedback') && $now >= QueueManager::minutes((string) ($settings->get('feedback_after') ?: '21:45'))
      && $this->state->get('ruby_engage.feedback_sent') !== $today) {
      $this->state->set('ruby_engage.feedback_sent', $today);
      $sent['feedback'] = $this->sendFeedbackRequests($today);
    }
    return $sent;
  }

  /**
   * Reminds tomorrow's booked patients who gave an email.
   */
  public function sendBookingReminders(string $today): int {
    $tomorrow = (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
    $count = 0;
    $storage = $this->entityTypeManager->getStorage('ruby_booking');
    foreach ($storage->loadByProperties(['booking_date' => $tomorrow, 'status' => 'booked']) as $booking) {
      $email = (string) $booking->get('email')->value;
      if ($email === '') {
        continue;
      }
      $count += (int) $this->mail('booking_reminder', $email, [
        'name' => (string) $booking->get('first_name')->value,
        'ref' => $booking->label(),
        'when' => $this->bookings->slotLabel($tomorrow, (string) $booking->get('shift')->value),
        'url' => $this->bookings->manageUrl($booking)->toString(),
      ]);
    }
    return $count;
  }

  /**
   * Reminds patients whose follow-up is in two days and who have not booked.
   */
  public function sendFollowUpReminders(string $today): int {
    if (!$this->entityTypeManager->hasDefinition('ruby_consultation')) {
      return 0;
    }
    $day = (new \DateTimeImmutable($today))->modify('+' . self::FOLLOW_UP_NOTICE_DAYS . ' day')->format('Y-m-d');
    $count = 0;
    $seen = [];
    $consultations = $this->entityTypeManager->getStorage('ruby_consultation')->loadByProperties([
      'status' => 'final',
      'follow_up' => $day,
    ]);
    foreach ($consultations as $consultation) {
      $patient = $consultation->get('patient')->entity;
      $email = (string) ($patient?->get('email')->value ?? '');
      if ($email === '' || isset($seen[$patient->id()]) || $this->hasBookingFrom((string) $patient->get('mobile')->value, $today)) {
        continue;
      }
      $seen[$patient->id()] = TRUE;
      $count += (int) $this->mail('follow_up_reminder', $email, [
        'name' => (string) $patient->get('first_name')->value,
        'date' => (new \DateTimeImmutable($day))->format('D j M'),
        'url' => Url::fromRoute('ruby_booking.book', [], ['absolute' => TRUE])->toString(),
      ]);
    }
    return $count;
  }

  /**
   * One email per visit seen today: private feedback and a Google review.
   *
   * Everyone gets the same email: reviews are never asked only of happy
   * patients.
   */
  public function sendFeedbackRequests(string $today): int {
    $count = 0;
    $review = (string) $this->settings()->get('google_review_url');
    foreach ($this->queue->visitsForDay($today, ['completed']) as $visit) {
      $patient = $visit->patient();
      $email = (string) ($patient?->get('email')->value ?? '');
      if ($email === '') {
        continue;
      }
      $extra = [];
      foreach ($this->moduleHandler->invokeAll('ruby_engage_after_visit', [$visit]) as $line) {
        $extra[] = (string) $line;
      }
      $count += (int) $this->mail('feedback', $email, [
        'name' => (string) $patient->get('first_name')->value,
        'url' => $this->feedbackUrl($visit)->toString(),
        'review' => $review,
        'extra' => $extra,
      ]);
    }
    return $count;
  }

  /**
   * Whether a mobile has an open booking from a date on.
   */
  private function hasBookingFrom(string $mobile, string $date): bool {
    if ($mobile === '') {
      return FALSE;
    }
    return (bool) $this->entityTypeManager->getStorage('ruby_booking')->getQuery()->accessCheck(FALSE)
      ->condition('mobile', $mobile)
      ->condition('booking_date', $date, '>=')
      ->condition('status', 'booked')
      ->count()
      ->execute();
  }

  /**
   * A random link token for a visit, the same one while it lasts.
   */
  private function token(string $kind, Visit $visit, int $ttl): string {
    $byVisit = $this->store($kind . '_visit');
    $token = $byVisit->get((string) $visit->id());
    if (!$token) {
      $token = Crypt::randomBytesBase64(32);
      $byVisit->setWithExpire((string) $visit->id(), $token, $ttl);
      $this->store($kind . '_token')->setWithExpire($token, (int) $visit->id(), $ttl);
    }
    return (string) $token;
  }

  /**
   * Expiring storage for link tokens.
   */
  private function store(string $name): KeyValueStoreExpirableInterface {
    return $this->keyValue->get('ruby_engage.' . $name);
  }

  /**
   * Sends one email from the clinic address.
   */
  private function mail(string $key, string $to, array $params): bool {
    $params['from'] = (string) ($this->settings()->get('mail_from') ?: 'appointments@rubyhealthcarecenter.com');
    $result = $this->mailManager->mail('ruby_engage', $key, $to, 'en', $params);
    if (empty($result['result'])) {
      $this->logger->warning('Email @key could not be sent.', ['@key' => $key]);
      return FALSE;
    }
    return TRUE;
  }

}
