<?php

declare(strict_types=1);

namespace Drupal\ruby_queue;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\Visit;

/**
 * Creates visits with daily tokens, moves them through the queue and logs it.
 */
final class QueueManager {

  /**
   * The clinic's time zone: clinic days start at midnight in Hyderabad.
   */
  public const TIMEZONE = 'Asia/Kolkata';

  /**
   * Token prefix: RHC001, RHC002 and so on, restarting each clinic day.
   */
  public const TOKEN_PREFIX = 'RHC';

  /**
   * Constructs the queue manager.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Database\Connection $database
   *   The database, for the token lookup.
   * @param \Drupal\Core\Lock\LockBackendInterface $lock
   *   The lock backend, so two desks never get the same token.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The staff member doing the action.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory, for shift capacity.
   * @param \Drupal\Core\State\StateInterface $state
   *   State, for the waiting-room screen's secret link (kept out of config so
   *   it never reaches the repository).
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly LockBackendInterface $lock,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly StateInterface $state,
  ) {}

  /**
   * State key of the waiting-room screen's secret link.
   */
  public const MONITOR_KEY = 'ruby_queue.monitor_key';

  /**
   * Statuses that count as waiting to be seen.
   */
  public const WAITING = ['arrived', 'waiting'];

  /**
   * A shift's start and end as minutes after midnight, clinic time.
   *
   * @return int[]
   *   [start, end].
   */
  public function shiftWindow(string $shift): array {
    $defaults = ['morning' => ['09:00', '13:00'], 'evening' => ['17:00', '21:00']];
    $config = $this->configFactory->get('ruby_queue.settings');
    $start = (string) ($config->get("shifts.$shift.start") ?? $defaults[$shift][0] ?? '09:00');
    $end = (string) ($config->get("shifts.$shift.end") ?? $defaults[$shift][1] ?? '13:00');
    return [self::minutes($start), self::minutes($end)];
  }

  /**
   * Converts "HH:MM" to minutes after midnight.
   */
  public static function minutes(string $time): int {
    [$h, $m] = array_map('intval', explode(':', $time . ':0'));
    return $h * 60 + $m;
  }

  /**
   * Minutes after midnight in the clinic for a timestamp (default: now).
   */
  public function clinicMinutes(?int $timestamp = NULL): int {
    $time = $this->dateFormatter->format($timestamp ?? $this->time->getRequestTime(), 'custom', 'H:i', self::TIMEZONE);
    return self::minutes($time);
  }

  /**
   * How many patients a shift can see: per doctor-hour x hours x doctors.
   */
  public function capacity(string $shift, ?string $date = NULL): int {
    $date = $date ?? $this->today();
    if ($this->isClinicHoliday($date)) {
      return 0;
    }
    $config = $this->configFactory->get('ruby_queue.settings');
    $per_hour = (int) ($config->get('patients_per_doctor_hour') ?? 10);
    [$start, $end] = $this->shiftWindow($shift);
    $hours = max(0, $end - $start) / 60;
    $doctors = $this->doctorsOnDuty($date, $shift);
    return (int) floor($per_hour * $hours * $doctors);
  }

  /**
   * Whether the clinic has a holiday on the supplied clinic date.
   */
  public function isClinicHoliday(string $date): bool {
    return (bool) $this->entityTypeManager->getStorage('ruby_clinic_holiday')->getQuery()
      ->accessCheck(FALSE)
      ->condition('holiday_date', $date)
      ->range(0, 1)
      ->execute();
  }

  /**
   * Counts doctors rostered for a date and shift, excluding approved leave.
   */
  public function doctorsOnDuty(string $date, string $shift): int {
    $config = $this->configFactory->get('ruby_queue.settings');
    if (!$config->get('use_weekly_roster')) {
      return max(0, (int) ($config->get("shifts.$shift.doctors") ?? 1));
    }

    $weekday = (new \DateTimeImmutable($date, new \DateTimeZone(self::TIMEZONE)))->format('N');
    $doctor_ids = array_values(array_filter(array_map(
      'intval',
      $config->get("weekly_roster.$weekday.$shift") ?? [],
    )));
    if (!$doctor_ids) {
      return 0;
    }

    $storage = $this->entityTypeManager->getStorage('ruby_staff_leave');
    $leave_ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('staff', $doctor_ids, 'IN')
      ->condition('status', 'approved')
      ->condition('start_date', $date, '<=')
      ->condition('end_date', $date, '>=')
      ->execute();
    $away = [];
    foreach ($storage->loadMultiple($leave_ids) as $leave) {
      $away[] = (int) $leave->get('staff')->target_id;
    }
    $active_ids = [];
    foreach ($this->entityTypeManager->getStorage('user')->loadMultiple(array_unique($doctor_ids)) as $user) {
      if ($user->isActive() && $user->hasRole('doctor')) {
        $active_ids[] = (int) $user->id();
      }
    }
    return count(array_diff($active_ids, $away));
  }

  /**
   * Visits already given to a shift on a day, not counting cancellations.
   */
  public function shiftCount(string $date, string $shift): int {
    return (int) $this->entityTypeManager->getStorage('ruby_visit')->getQuery()
      ->accessCheck(FALSE)
      ->condition('visit_date', $date)
      ->condition('shift', $shift)
      ->condition('status', 'cancelled', '<>')
      ->count()
      ->execute();
  }

  /**
   * Today's clinic date as Y-m-d.
   */
  public function today(): string {
    return $this->dateFormatter->format($this->time->getRequestTime(), 'custom', 'Y-m-d', self::TIMEZONE);
  }

  /**
   * Finds patients by mobile number or by name.
   *
   * @return \Drupal\ruby_queue\Entity\Patient[]
   *   Up to 20 matches, newest first.
   */
  public function findPatients(string $query): array {
    $query = trim($query);
    if ($query === '') {
      return [];
    }
    $storage = $this->entityTypeManager->getStorage('ruby_patient');
    $q = $storage->getQuery()->accessCheck(FALSE)->sort('id', 'DESC')->range(0, 20);
    $digits = Patient::normaliseMobile($query);
    // No letters at all: treat it as (part of) a mobile number.
    if (strlen($digits) >= 4 && !preg_match('/\pL/u', $query)) {
      $q->condition('mobile', $digits, strlen($digits) === 10 ? '=' : 'CONTAINS');
    }
    else {
      // Every word must match the first name or the surname, so "Asha Reddy"
      // and "Reddy Asha" both find Asha Reddy, and "Asha" alone still does.
      $words = array_slice(preg_split('/\s+/u', $query) ?: [], 0, 4);
      foreach (array_filter($words, fn($word) => $word !== '') as $word) {
        $or = $q->orConditionGroup()
          ->condition('first_name', $word, 'CONTAINS')
          ->condition('last_name', $word, 'CONTAINS');
        $q->condition($or);
      }
    }
    return $storage->loadMultiple($q->execute());
  }

  /**
   * Adds a patient to today's queue with the next token.
   *
   * @param \Drupal\ruby_queue\Entity\Patient $patient
   *   The patient, saved or new.
   * @param array $values
   *   Visit values: shift, visit_type, source, squeeze_in. When the shift is
   *   already at capacity the visit becomes a squeeze-in automatically.
   *
   * @throws \RuntimeException
   *   When the token lock can't be taken (another desk is adding a patient).
   */
  public function addToQueue(Patient $patient, array $values): Visit {
    $date = $this->today();
    $lockName = 'ruby_queue_token:' . $date;
    if (!$this->lock->acquire($lockName, 10.0)) {
      $this->lock->wait($lockName, 5);
      if (!$this->lock->acquire($lockName, 10.0)) {
        throw new \RuntimeException('The queue is busy. Please try again.');
      }
    }
    try {
      if (!$patient->isNew() && ($existing = $this->activeVisitToday($patient))) {
        throw new \RuntimeException(sprintf('%s is already in today\'s queue as %s.', $patient->label(), $existing->get('token')->value));
      }
      $shift = $values['shift'] ?? $this->currentShift();
      $capacity = $this->capacity($shift, $date);
      if ($capacity === 0) {
        throw new \RuntimeException('No doctors are rostered for this shift. Choose another shift or contact the clinic manager.');
      }
      $squeeze = !empty($values['squeeze_in']);
      $auto = !$squeeze && $this->shiftCount($date, $shift) >= $capacity;
      if ($patient->isNew()) {
        $patient->set('created_by', $this->currentUser->id());
        $patient->save();
      }
      $next = (int) $this->database->select('ruby_visit', 'v')
        ->condition('v.visit_date', $date)
        ->fields('v', ['token_number'])
        ->orderBy('v.token_number', 'DESC')
        ->range(0, 1)
        ->execute()
        ->fetchField() + 1;

      /** @var \Drupal\ruby_queue\Entity\Visit $visit */
      $visit = $this->entityTypeManager->getStorage('ruby_visit')->create([
        'patient' => $patient->id(),
        'visit_date' => $date,
        'token_number' => $next,
        'token' => self::TOKEN_PREFIX . str_pad((string) $next, 3, '0', STR_PAD_LEFT),
        'shift' => $shift,
        'visit_type' => $values['visit_type'] ?? 'general',
        'source' => $values['source'] ?? 'walk_in',
        'status' => $values['status'] ?? 'arrived',
        'squeeze_in' => $squeeze || $auto,
        'created_by' => $this->currentUser->id(),
      ]);
      $visit->save();
    }
    finally {
      $this->lock->release($lockName);
    }
    $details = (string) $visit->get('source')->value;
    if ($auto) {
      $details = 'squeeze-in (shift full)';
    }
    elseif ($squeeze) {
      $details = 'squeeze-in';
    }
    $this->log($visit, 'added', '', $visit->status(), $details);
    return $visit;
  }

  /**
   * The patient's visit that is still in today's queue, if any.
   */
  public function activeVisitToday(Patient $patient): ?Visit {
    $storage = $this->entityTypeManager->getStorage('ruby_visit');
    $ids = $storage->getQuery()->accessCheck(FALSE)
      ->condition('patient', $patient->id())
      ->condition('visit_date', $this->today())
      ->condition('status', Visit::ACTIVE, 'IN')
      ->range(0, 1)
      ->execute();
    $visit = $ids ? $storage->load(reset($ids)) : NULL;
    return $visit instanceof Visit ? $visit : NULL;
  }

  /**
   * Moves a visit to a new status, refusing changes the flow doesn't allow.
   */
  public function moveTo(Visit $visit, string $status): bool {
    if (!$visit->canMoveTo($status)) {
      return FALSE;
    }
    $from = $visit->status();
    // Only one patient per shift is "called" at a time: send the previous
    // one back to waiting so the monitor never shows two.
    if ($status === 'called') {
      foreach ($this->visitsForDay($visit->get('visit_date')->value, ['called']) as $other) {
        if ($other->id() !== $visit->id() && $other->get('shift')->value === $visit->get('shift')->value) {
          $other->set('status', 'waiting')->save();
          $this->log($other, 'status', 'called', 'waiting', 'another patient was called');
        }
      }
    }
    $visit->set('status', $status)->save();
    $this->log($visit, 'status', $from, $status);
    return TRUE;
  }

  /**
   * Records vitals and logs that they were taken (not their values).
   */
  public function recordVitals(Visit $visit, array $vitals): void {
    foreach (['bp_systolic', 'bp_diastolic', 'pulse', 'temperature_c', 'weight_kg', 'spo2'] as $key) {
      $visit->set($key, ($vitals[$key] ?? '') === '' ? NULL : $vitals[$key]);
    }
    $visit->set('vitals_by', $this->currentUser->id())->save();
    $this->log($visit, 'vitals', $visit->status(), $visit->status(), 'vitals recorded');
  }

  /**
   * Records a desk payment.
   */
  public function recordPayment(Visit $visit, string $method, float $amount, string $reference = ''): void {
    $visit->set('fee', $amount)
      ->set('payment_method', $method)
      ->set('payment_ref', $reference)
      ->set('paid_at', $this->time->getRequestTime())
      ->set('paid_by', $this->currentUser->id())
      ->save();
    $this->log($visit, 'payment', $visit->status(), $visit->status(), sprintf('₹%s %s', number_format($amount, 2), $method));
  }

  /**
   * Visits for a clinic day, in token order.
   *
   * @param string $date
   *   Y-m-d.
   * @param string[] $statuses
   *   Only these statuses; empty for all.
   *
   * @return \Drupal\ruby_queue\Entity\Visit[]
   *   The visits.
   */
  public function visitsForDay(string $date, array $statuses = []): array {
    $storage = $this->entityTypeManager->getStorage('ruby_visit');
    $q = $storage->getQuery()->accessCheck(FALSE)->condition('visit_date', $date)->sort('token_number');
    if ($statuses) {
      $q->condition('status', $statuses, 'IN');
    }
    return $storage->loadMultiple($q->execute());
  }

  /**
   * The shift on now or next: morning until halfway to the evening start.
   */
  public function currentShift(?int $timestamp = NULL): string {
    [, $morning_end] = $this->shiftWindow('morning');
    [$evening_start] = $this->shiftWindow('evening');
    $split = intdiv($morning_end + $evening_start, 2);
    return $this->clinicMinutes($timestamp) < $split ? 'morning' : 'evening';
  }

  /**
   * Typical consultation length in minutes.
   *
   * Uses the median of the last 14 days' real consultations (time from "With
   * doctor" to "Done") once there are at least 20; until then the setting.
   */
  public function averageConsultMinutes(): int {
    $fallback = max(1, (int) ($this->configFactory->get('ruby_queue.settings')->get('average_consult_minutes') ?? 8));
    $since = $this->time->getRequestTime() - 14 * 86400;
    $rows = $this->database->select('ruby_visit_log', 'l')
      ->fields('l', ['visit', 'to_status', 'created'])
      ->condition('l.created', $since, '>=')
      ->condition('l.action', 'status')
      ->condition('l.to_status', ['with_doctor', 'completed'], 'IN')
      ->orderBy('l.id')
      ->execute()
      ->fetchAll();
    $started = [];
    $durations = [];
    foreach ($rows as $row) {
      if ($row->to_status === 'with_doctor') {
        $started[$row->visit] = (int) $row->created;
      }
      elseif (isset($started[$row->visit])) {
        $minutes = ((int) $row->created - $started[$row->visit]) / 60;
        // Ignore buttons pressed late or by mistake.
        if ($minutes >= 2 && $minutes <= 40) {
          $durations[] = $minutes;
        }
        unset($started[$row->visit]);
      }
    }
    if (count($durations) < 20) {
      return $fallback;
    }
    sort($durations);
    return (int) round($durations[intdiv(count($durations), 2)]);
  }

  /**
   * Patients waiting in a shift today.
   */
  public function waitingCount(string $date, string $shift): int {
    return (int) $this->entityTypeManager->getStorage('ruby_visit')->getQuery()
      ->accessCheck(FALSE)
      ->condition('visit_date', $date)
      ->condition('shift', $shift)
      ->condition('status', self::WAITING, 'IN')
      ->count()
      ->execute();
  }

  /**
   * Rough wait in minutes for someone joining the end of the queue now.
   */
  public function waitMinutes(string $date, string $shift): int {
    $doctors = max(1, (int) ($this->configFactory->get('ruby_queue.settings')->get("shifts.$shift.doctors") ?? 1));
    $rounds = (int) ceil($this->waitingCount($date, $shift) / $doctors);
    return $rounds * $this->averageConsultMinutes();
  }

  /**
   * What the waiting-room screen shows: token numbers only, never names.
   */
  public function monitorState(): array {
    $date = $this->today();
    $shift = $this->currentShift();
    $serving = [];
    $next = [];
    foreach ($this->visitsForDay($date, ['called', 'with_doctor', 'arrived', 'waiting']) as $visit) {
      if ($visit->get('shift')->value !== $shift) {
        continue;
      }
      $token = (string) $visit->get('token')->value;
      if (in_array($visit->status(), ['called', 'with_doctor'], TRUE)) {
        $serving[] = ['token' => $token, 'called' => $visit->status() === 'called'];
      }
      elseif (count($next) < 6) {
        $next[] = $token;
      }
    }
    return [
      'shift' => $shift,
      'serving' => $serving,
      'next' => $next,
      'waiting' => $this->waitingCount($date, $shift),
      'wait_minutes' => $this->waitMinutes($date, $shift),
      'updated' => $this->dateFormatter->format($this->time->getRequestTime(), 'custom', 'H:i', self::TIMEZONE),
    ];
  }

  /**
   * The line the public website may show; no personal data.
   *
   * Hidden unless switched on in the settings, and only during a shift
   * (from 30 minutes before it starts) on a day the desk is in use.
   */
  public function publicStatus(?int $timestamp = NULL): array {
    $config = $this->configFactory->get('ruby_queue.settings');
    $shift = $this->currentShift($timestamp);
    [$start, $end] = $this->shiftWindow($shift);
    $now = $this->clinicMinutes($timestamp);
    if ($now < $start - 30 || $now >= $end) {
      return ['show' => FALSE];
    }
    $date = $this->today();
    if ($this->capacity($shift, $date) === 0) {
      return [
        'show' => TRUE,
        'shift' => $shift,
        'closed' => TRUE,
      ];
    }
    if (!$config->get('show_public_wait')) {
      return ['show' => FALSE];
    }
    if ($this->shiftCount($date, $shift) === 0 && $now >= $start + 30) {
      // Nobody registered half an hour into the shift: the desk is not in
      // use today, so a "no wait" would be a guess.
      return ['show' => FALSE];
    }
    $waiting = $this->waitingCount($date, $shift);
    return [
      'show' => TRUE,
      'shift' => $shift,
      'waiting' => $waiting,
      'wait_minutes' => $waiting ? $this->waitMinutes($date, $shift) : 0,
      'full' => $this->shiftCount($date, $shift) >= $this->capacity($shift, $date),
    ];
  }

  /**
   * The waiting-room screen's secret link key, or '' when switched off.
   */
  public function monitorKey(): string {
    return (string) $this->state->get(self::MONITOR_KEY, '');
  }

  /**
   * Appends an audit entry.
   */
  public function log(Visit $visit, string $action, string $from, string $to, string $details = ''): void {
    $this->entityTypeManager->getStorage('ruby_visit_log')->create([
      'visit' => $visit->id(),
      'uid' => $this->currentUser->id(),
      'action' => $action,
      'from_status' => $from,
      'to_status' => $to,
      'details' => mb_substr($details, 0, 255),
    ])->save();
  }

}
