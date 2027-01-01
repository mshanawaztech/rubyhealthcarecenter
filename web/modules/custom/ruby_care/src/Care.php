<?php

declare(strict_types=1);

namespace Drupal\ruby_care;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_care\Entity\CarePlan;
use Drupal\ruby_care\Entity\Package;
use Drupal\ruby_care\Entity\PackageBooking;
use Drupal\ruby_care\Entity\VaccineCard;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Psr\Log\LoggerInterface;

/**
 * BP and sugar charts, check-up recalls, vaccination cards and packages.
 */
final class Care {

  /**
   * Days before a due date that the reminder email goes.
   */
  public const NOTICE_DAYS = 3;

  /**
   * Entity types that can be removed and restored, by short name.
   */
  public const REMOVABLE = [
    'reading' => 'ruby_care_reading',
    'vaccination' => 'ruby_vaccination',
    'package' => 'ruby_package',
  ];

  /**
   * Constructs the service.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly QueueManager $queue,
    private readonly AccountInterface $currentUser,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly StateInterface $state,
    private readonly MailManagerInterface $mailManager,
    private readonly LoggerInterface $logger,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Blood pressure from the vitals taken at each visit, oldest first.
   *
   * @return array
   *   One row per visit with a BP reading.
   */
  public function bpSeries(Patient $patient): array {
    $rows = [];
    foreach ($this->storage('ruby_visit')->loadByProperties(['patient' => $patient->id()]) as $visit) {
      $systolic = $visit->get('bp_systolic')->value;
      $diastolic = $visit->get('bp_diastolic')->value;
      if ($systolic === NULL || $diastolic === NULL) {
        continue;
      }
      $rows[] = [
        'date' => (string) $visit->get('visit_date')->value,
        'systolic' => (int) $systolic,
        'diastolic' => (int) $diastolic,
      ];
    }
    usort($rows, fn($a, $b) => strcmp($a['date'], $b['date']));
    return $rows;
  }

  /**
   * Sugar and HbA1c readings, oldest first.
   *
   * @return \Drupal\ruby_care\Entity\Reading[]
   *   The readings.
   */
  public function readings(Patient $patient, ?string $kind = NULL, bool $removed = FALSE): array {
    $query = $this->storage('ruby_care_reading')->getQuery()->accessCheck(FALSE)
      ->condition('patient', $patient->id())
      ->condition('removed', NULL, $removed ? 'IS NOT NULL' : 'IS NULL')
      ->sort('taken_on')
      ->sort('id');
    if ($kind !== NULL) {
      $query->condition('kind', $kind);
    }
    return array_values($this->storage('ruby_care_reading')->loadMultiple($query->execute()));
  }

  /**
   * The patient's regular check-up plan, if there is one.
   */
  public function plan(Patient $patient): ?CarePlan {
    $plans = $this->storage('ruby_care_plan')->loadByProperties(['patient' => $patient->id()]);
    $plan = reset($plans);
    return $plan instanceof CarePlan ? $plan : NULL;
  }

  /**
   * Whether an HbA1c test is due: on a diabetes plan, none in the interval.
   */
  public function hba1cDue(Patient $patient): bool {
    $plan = $this->plan($patient);
    if (!$plan || !$plan->get('active')->value || !$plan->get('diabetes')->value) {
      return FALSE;
    }
    $months = max(1, (int) $plan->get('every_months')->value);
    $readings = $this->readings($patient, 'hba1c');
    $last = end($readings);
    if (!$last) {
      return TRUE;
    }
    $since = (new \DateTimeImmutable($this->queue->today()))->modify("-$months month")->format('Y-m-d');
    return (string) $last->get('taken_on')->value <= $since;
  }

  /**
   * Moves the next check-up on when a patient on a plan is seen.
   */
  public function afterVisit(Visit $visit): void {
    $patient = $visit->patient();
    $plan = $patient ? $this->plan($patient) : NULL;
    if (!$plan || !$plan->get('active')->value) {
      return;
    }
    $months = max(1, (int) $plan->get('every_months')->value);
    $next = (new \DateTimeImmutable((string) $visit->get('visit_date')->value))->modify("+$months month")->format('Y-m-d');
    if ((string) $plan->get('next_check')->value < $next) {
      $plan->set('next_check', $next)->save();
    }
  }

  /**
   * The child's vaccination card, if there is one.
   */
  public function card(Patient $patient): ?VaccineCard {
    $cards = $this->storage('ruby_vaccine_card')->loadByProperties(['patient' => $patient->id()]);
    $card = reset($cards);
    return $card instanceof VaccineCard ? $card : NULL;
  }

  /**
   * Doses given, by dose key.
   *
   * @return array
   *   Dates given (Y-m-d).
   */
  public function given(Patient $patient): array {
    $given = [];
    foreach ($this->vaccinations($patient) as $dose) {
      $given[(string) $dose->get('dose')->value] = (string) $dose->get('given_on')->value;
    }
    return $given;
  }

  /**
   * Doses recorded for a patient, oldest first.
   *
   * @return \Drupal\ruby_care\Entity\Vaccination[]
   *   The vaccinations.
   */
  public function vaccinations(Patient $patient, bool $removed = FALSE): array {
    $storage = $this->storage('ruby_vaccination');
    $ids = $storage->getQuery()->accessCheck(FALSE)
      ->condition('patient', $patient->id())
      ->condition('removed', NULL, $removed ? 'IS NOT NULL' : 'IS NULL')
      ->sort('given_on')
      ->execute();
    return array_values($storage->loadMultiple($ids));
  }

  /**
   * The child's schedule with the status of each dose.
   *
   * @return array
   *   Rows from VaccineSchedule::forChild(), or none without a card.
   */
  public function schedule(Patient $patient): array {
    $card = $this->card($patient);
    if (!$card) {
      return [];
    }
    return VaccineSchedule::forChild((string) $card->get('birth_date')->value, $this->queue->today(), $this->given($patient));
  }

  /**
   * Check-up packages.
   *
   * @return \Drupal\ruby_care\Entity\Package[]
   *   In display order.
   */
  public function packages(bool $removed = FALSE, bool $shown_only = FALSE): array {
    $storage = $this->storage('ruby_package');
    $query = $storage->getQuery()->accessCheck(FALSE)
      ->condition('removed', NULL, $removed ? 'IS NOT NULL' : 'IS NULL')
      ->sort('weight')
      ->sort('label');
    if ($shown_only) {
      $query->condition('active', 1);
    }
    return array_values($storage->loadMultiple($query->execute()));
  }

  /**
   * Records the package chosen with a booking.
   */
  public function setPackage(Booking $booking, Package $package): PackageBooking {
    $link = PackageBooking::create([
      'booking' => $booking->id(),
      'package' => $package->id(),
      'price' => $package->get('price')->value,
    ]);
    $link->save();
    return $link;
  }

  /**
   * The package chosen with a booking, if any.
   */
  public function packageFor(Booking $booking): ?PackageBooking {
    $links = $this->storage('ruby_package_booking')->loadByProperties(['booking' => $booking->id()]);
    $link = reset($links);
    return $link instanceof PackageBooking && $link->get('package')->entity ? $link : NULL;
  }

  /**
   * Upcoming open bookings with a package, soonest first.
   *
   * @return array
   *   Bookings from today on.
   */
  public function upcomingPackageBookings(): array {
    $rows = [];
    $today = $this->queue->today();
    foreach ($this->storage('ruby_package_booking')->loadMultiple() as $link) {
      $booking = $link->get('booking')->entity;
      if ($booking instanceof Booking && $booking->get('status')->value === 'booked' && (string) $booking->get('booking_date')->value >= $today) {
        $rows[] = ['booking' => $booking, 'link' => $link];
      }
    }
    usort($rows, fn($a, $b) => strcmp((string) $a['booking']->get('booking_date')->value, (string) $b['booking']->get('booking_date')->value));
    return $rows;
  }

  /**
   * Removes or restores a reading, dose or package.
   *
   * @return bool
   *   TRUE when something changed.
   */
  public function toggle(string $type, int $id, bool $remove): bool {
    $entity = isset(self::REMOVABLE[$type]) ? $this->storage(self::REMOVABLE[$type])->load($id) : NULL;
    if (!$entity instanceof ContentEntityInterface) {
      return FALSE;
    }
    $entity->set('removed', $remove ? $this->time->getRequestTime() : NULL)->save();
    $this->logger->notice('@type @id @action by @user.', [
      '@type' => $type,
      '@id' => $id,
      '@action' => $remove ? 'removed' : 'restored',
      '@user' => $this->currentUser->getAccountName(),
    ]);
    return TRUE;
  }

  /**
   * Sends the day's reminders once, after the reminder time.
   *
   * Uses the reminder switch and time from Reminders and feedback settings.
   *
   * @return array
   *   Emails sent, by kind.
   */
  public function cron(): array {
    $engage = $this->configFactory->get('ruby_engage.settings');
    if ($engage->isNew() || !$engage->get('reminders')) {
      return [];
    }
    $today = $this->queue->today();
    $after = QueueManager::minutes((string) ($engage->get('reminder_after') ?: '18:00'));
    if ($this->queue->clinicMinutes() < $after || $this->state->get('ruby_care.reminders_sent') === $today) {
      return [];
    }
    $this->state->set('ruby_care.reminders_sent', $today);
    return [
      'check_up' => $this->sendCheckUpReminders($today),
      'vaccination' => $this->sendVaccinationReminders($today),
    ];
  }

  /**
   * Reminds patients whose regular check-up is a few days away.
   */
  public function sendCheckUpReminders(string $today): int {
    $day = (new \DateTimeImmutable($today))->modify('+' . self::NOTICE_DAYS . ' day')->format('Y-m-d');
    $count = 0;
    foreach ($this->storage('ruby_care_plan')->loadByProperties(['next_check' => $day, 'active' => 1]) as $plan) {
      $patient = $plan->get('patient')->entity;
      $email = (string) ($patient?->get('email')->value ?? '');
      if ($email === '' || $this->hasBooking((string) $patient->get('mobile')->value, $today)) {
        continue;
      }
      $count += (int) $this->mail('check_up', $email, [
        'name' => (string) $patient->get('first_name')->value,
        'date' => (new \DateTimeImmutable($day))->format('D j M'),
      ]);
    }
    return $count;
  }

  /**
   * Reminds parents a few days before a child's next vaccination is due.
   *
   * One email per child, naming no vaccine: emails carry no medical details.
   */
  public function sendVaccinationReminders(string $today): int {
    $day = (new \DateTimeImmutable($today))->modify('+' . self::NOTICE_DAYS . ' day')->format('Y-m-d');
    $count = 0;
    foreach ($this->storage('ruby_vaccine_card')->loadByProperties(['reminders' => 1]) as $card) {
      $patient = $card->get('patient')->entity;
      $email = (string) ($patient?->get('email')->value ?? '');
      if ($email === '') {
        continue;
      }
      $due = array_filter($this->schedule($patient), fn($row) => $row['status'] !== 'given' && $row['due'] === $day);
      if (!$due) {
        continue;
      }
      $count += (int) $this->mail('vaccination', $email, [
        'name' => (string) $patient->get('first_name')->value,
        'date' => (new \DateTimeImmutable($day))->format('D j M'),
      ]);
    }
    return $count;
  }

  /**
   * Whether the mobile number already has an open booking from today on.
   */
  private function hasBooking(string $mobile, string $today): bool {
    if ($mobile === '' || !$this->entityTypeManager->hasDefinition('ruby_booking')) {
      return FALSE;
    }
    return (bool) $this->storage('ruby_booking')->getQuery()->accessCheck(FALSE)
      ->condition('mobile', $mobile)
      ->condition('status', 'booked')
      ->condition('booking_date', $today, '>=')
      ->range(0, 1)
      ->execute();
  }

  /**
   * Sends one email from the appointments address.
   */
  private function mail(string $key, string $to, array $params): bool {
    $from = $this->configFactory->get('ruby_engage.settings')->get('mail_from');
    $params['from'] = (string) ($from ?: 'appointments@rubyhealthcarecenter.com');
    $params['url'] = Url::fromRoute('ruby_booking.book', [], ['absolute' => TRUE])->toString();
    $result = $this->mailManager->mail('ruby_care', $key, $to, 'en', $params);
    if (empty($result['result'])) {
      $this->logger->warning('Email @key could not be sent.', ['@key' => $key]);
      return FALSE;
    }
    return TRUE;
  }

  /**
   * An entity storage.
   */
  private function storage(string $type): EntityStorageInterface {
    return $this->entityTypeManager->getStorage($type);
  }

}
