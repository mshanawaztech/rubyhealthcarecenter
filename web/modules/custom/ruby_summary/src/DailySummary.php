<?php

declare(strict_types=1);

namespace Drupal\ruby_summary;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\ruby_queue\QueueManager;
use Psr\Log\LoggerInterface;

/**
 * The day in numbers, emailed to the clinic each night.
 *
 * Counts and rupees only: never a patient's name, number or health details.
 */
final class DailySummary {

  /**
   * State key holding the last day a summary was sent.
   */
  public const LAST_SENT = 'ruby_summary.last_sent';

  /**
   * Constructs the summary.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly QueueManager $queue,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly StateInterface $state,
    private readonly MailManagerInterface $mailManager,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * The figures for one clinic day.
   *
   * @return array<string, mixed>
   *   Counts and amounts, keyed by name.
   */
  public function figures(string $date): array {
    $f = [
      'visits' => 0,
      'source' => ['walk_in' => 0, 'phone' => 0, 'online' => 0],
      'status' => ['completed' => 0, 'no_show' => 0, 'cancelled' => 0, 'open' => 0],
      'paid' => ['cash' => 0.0, 'upi' => 0.0, 'card' => 0.0, 'online' => 0.0],
      'free' => 0,
      'collected' => 0.0,
      'booked_for_day' => 0,
      'booked_came' => 0,
      'booked_missed' => 0,
      'booked_cancelled' => 0,
      'made_online' => 0,
      'made_phone' => 0,
      'offers' => 0,
      'offer_discount' => 0.0,
      'tomorrow' => ['morning' => 0, 'evening' => 0],
    ];
    foreach ($this->queue->visitsForDay($date) as $visit) {
      $f['visits']++;
      $source = (string) $visit->get('source')->value ?: 'walk_in';
      $f['source'][$source] = ($f['source'][$source] ?? 0) + 1;
      $status = (string) $visit->get('status')->value;
      $key = in_array($status, ['completed', 'no_show', 'cancelled'], TRUE) ? $status : 'open';
      $f['status'][$key]++;
      $method = (string) $visit->get('payment_method')->value;
      if ($method === 'free') {
        $f['free']++;
      }
      elseif ($method !== '') {
        $amount = (float) $visit->get('fee')->value;
        $f['paid'][$method] = ($f['paid'][$method] ?? 0) + $amount;
        $f['collected'] += $amount;
      }
    }

    $bookings = $this->entityTypeManager->getStorage('ruby_booking');
    foreach ($bookings->loadByProperties(['booking_date' => $date]) as $booking) {
      $status = (string) $booking->get('status')->value;
      if ($status === 'cancelled') {
        $f['booked_cancelled']++;
        continue;
      }
      $f['booked_for_day']++;
      $status === 'checked_in' ? $f['booked_came']++ : $f['booked_missed']++;
    }
    [$start, $end] = $this->dayRange($date);
    $made = $bookings->getQuery()->accessCheck(FALSE)
      ->condition('created', $start, '>=')
      ->condition('created', $end, '<')
      ->execute();
    foreach ($bookings->loadMultiple($made) as $booking) {
      $booking->get('channel')->value === 'phone' ? $f['made_phone']++ : $f['made_online']++;
    }
    $tomorrow = (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
    foreach ($bookings->loadByProperties(['booking_date' => $tomorrow, 'status' => 'booked']) as $booking) {
      $shift = (string) $booking->get('shift')->value;
      $f['tomorrow'][$shift] = ($f['tomorrow'][$shift] ?? 0) + 1;
    }

    if ($this->entityTypeManager->hasDefinition('ruby_promotion_use')) {
      $uses = $this->entityTypeManager->getStorage('ruby_promotion_use');
      $ids = $uses->getQuery()->accessCheck(FALSE)
        ->condition('created', $start, '>=')
        ->condition('created', $end, '<')
        ->notExists('released')
        ->execute();
      foreach ($uses->loadMultiple($ids) as $use) {
        $f['offers']++;
        $f['offer_discount'] += (float) $use->get('discount')->value;
      }
    }
    return $f;
  }

  /**
   * The email's subject and lines for one clinic day.
   *
   * @return array{subject: string, lines: string[]}
   *   The subject and the body lines.
   */
  public function message(string $date): array {
    $f = $this->figures($date);
    $day = (new \DateTimeImmutable($date))->format('D j M Y');
    $rupees = fn(float $amount): string => '₹' . number_format($amount);
    $paid = [];
    foreach (['cash' => 'cash', 'upi' => 'UPI', 'card' => 'card', 'online' => 'online'] as $key => $label) {
      if ($f['paid'][$key] > 0) {
        $paid[] = $label . ' ' . $rupees($f['paid'][$key]);
      }
    }
    $lines = [
      sprintf('Ruby Health Care Center: the day in numbers, %s.', $day),
      sprintf(
        'Visits: %d (walk-in %d, phone %d, online %d). Seen %d, no-show %d, cancelled %d, still open %d.',
        $f['visits'],
        $f['source']['walk_in'],
        $f['source']['phone'],
        $f['source']['online'],
        $f['status']['completed'],
        $f['status']['no_show'],
        $f['status']['cancelled'],
        $f['status']['open'],
      ),
      sprintf(
        'Collected: %s%s.%s',
        $rupees($f['collected']),
        $paid ? ' (' . implode(', ', $paid) . ')' : '',
        $f['free'] ? sprintf(' Free visits: %d.', $f['free']) : '',
      ),
      sprintf(
        'Bookings for today: %d (came %d, did not come %d). Cancelled: %d.',
        $f['booked_for_day'],
        $f['booked_came'],
        $f['booked_missed'],
        $f['booked_cancelled'],
      ),
      sprintf('New bookings made today: %d (online %d, by phone %d).', $f['made_online'] + $f['made_phone'], $f['made_online'], $f['made_phone']),
    ];
    if ($this->entityTypeManager->hasDefinition('ruby_promotion_use')) {
      $lines[] = sprintf('Offers used today: %d (%s off in total).', $f['offers'], $rupees($f['offer_discount']));
    }
    $lines[] = sprintf(
      'Tomorrow: %d booked (morning %d, evening %d).',
      $f['tomorrow']['morning'] + $f['tomorrow']['evening'],
      $f['tomorrow']['morning'],
      $f['tomorrow']['evening'],
    );
    $lines[] = 'Only counts and totals are in this email: no patient names, numbers or health details. For details, sign in and open Reception desk → Daily collection and Bookings.';
    return ['subject' => sprintf('Daily summary %s, Ruby Health Care Center', $day), 'lines' => $lines];
  }

  /**
   * The addresses that get the summary.
   *
   * @return string[]
   *   Valid email addresses.
   */
  public function recipients(): array {
    $raw = (string) $this->configFactory->get('ruby_summary.settings')->get('recipients');
    $list = array_map('trim', preg_split('/[\s,;]+/', $raw) ?: []);
    return array_values(array_unique(array_filter($list, fn($a) => filter_var($a, FILTER_VALIDATE_EMAIL))));
  }

  /**
   * Sends one day's summary to the recipients.
   *
   * @return bool
   *   Whether it was sent to everyone.
   */
  public function send(string $date): bool {
    $to = $this->recipients();
    if (!$to) {
      return FALSE;
    }
    $message = $this->message($date);
    $from = (string) ($this->configFactory->get('ruby_summary.settings')->get('mail_from') ?: 'info@rubyhealthcarecenter.com');
    $result = $this->mailManager->mail('ruby_summary', 'daily', implode(', ', $to), 'en', $message + ['from' => $from], $from);
    $ok = !empty($result['result']);
    $ok
      ? $this->logger->notice('Daily summary for @date sent to @count address(es).', [
        '@date' => $date,
        '@count' => count($to),
      ])
      : $this->logger->error('Daily summary for @date could not be sent.', ['@date' => $date]);
    return $ok;
  }

  /**
   * Sends today's summary once, after the set time (cron).
   *
   * @return bool
   *   Whether a summary was sent now.
   */
  public function sendIfDue(): bool {
    $today = $this->queue->today();
    $after = QueueManager::minutes((string) ($this->configFactory->get('ruby_summary.settings')->get('send_after') ?: '22:00'));
    if ($this->state->get(self::LAST_SENT) === $today || $this->queue->clinicMinutes() < $after || !$this->recipients()) {
      return FALSE;
    }
    // Mark first, so a mail failure does not resend every cron run.
    $this->state->set(self::LAST_SENT, $today);
    return $this->send($today);
  }

  /**
   * The start and end of a clinic day as timestamps.
   *
   * @return int[]
   *   Start (inclusive) and end (exclusive).
   */
  private function dayRange(string $date): array {
    $start = new \DateTimeImmutable($date . ' 00:00:00', new \DateTimeZone(QueueManager::TIMEZONE));
    return [$start->getTimestamp(), $start->modify('+1 day')->getTimestamp()];
  }

}
