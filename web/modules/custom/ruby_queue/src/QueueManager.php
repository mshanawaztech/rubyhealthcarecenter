<?php

declare(strict_types=1);

namespace Drupal\ruby_queue;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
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
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly LockBackendInterface $lock,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * How many patients a shift can see: per doctor-hour x hours x doctors.
   */
  public function capacity(string $shift): int {
    $config = $this->configFactory->get('ruby_queue.settings');
    $per_hour = (int) ($config->get('patients_per_doctor_hour') ?? 10);
    $hours = (float) ($config->get("shifts.$shift.hours") ?? 4);
    $doctors = (int) ($config->get("shifts.$shift.doctors") ?? 1);
    return (int) floor($per_hour * $hours * $doctors);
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
      $or = $q->orConditionGroup()
        ->condition('first_name', $query, 'CONTAINS')
        ->condition('last_name', $query, 'CONTAINS');
      $q->condition($or);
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
      $squeeze = !empty($values['squeeze_in']);
      $auto = !$squeeze && $this->shiftCount($date, $shift) >= $this->capacity($shift);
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
   * Morning before 3 pm clinic time, evening after.
   */
  public function currentShift(): string {
    $hour = (int) $this->dateFormatter->format($this->time->getRequestTime(), 'custom', 'G', self::TIMEZONE);
    return $hour < 15 ? 'morning' : 'evening';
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
