<?php

declare(strict_types=1);

namespace Drupal\ruby_queue;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Site\Settings;
use Drupal\ruby_queue\Entity\StaffAttendance;
use Drupal\ruby_queue\Entity\StaffAttendanceCorrection;

/**
 * Issues rotating clinic QR tokens and records staff attendance.
 */
final class StaffAttendanceManager {

  private const TOKEN_WINDOW_SECONDS = 180;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LockBackendInterface $lock,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
  ) {}

  /**
   * The attendance QR token for the current time window.
   */
  public function currentToken(): string {
    $window = intdiv($this->time->getRequestTime(), self::TOKEN_WINDOW_SECONDS);
    return $window . '.' . $this->signature($window);
  }

  /**
   * Whether a scanned token belongs to the current or previous window.
   */
  public function isValidToken(string $token): bool {
    if (!preg_match('/^(\d{7,10})\.([a-f0-9]{64})$/D', $token, $matches)) {
      return FALSE;
    }
    $window = (int) $matches[1];
    $current = intdiv($this->time->getRequestTime(), self::TOKEN_WINDOW_SECONDS);
    if ($window !== $current && $window !== $current - 1) {
      return FALSE;
    }
    return hash_equals($this->signature($window), $matches[2]);
  }

  /**
   * Finds today's attendance record for a staff account.
   */
  public function attendanceFor(int $uid, string $date): ?StaffAttendance {
    $ids = $this->entityTypeManager->getStorage('ruby_staff_attendance')->getQuery()
      ->accessCheck(FALSE)
      ->condition('staff', $uid)
      ->condition('attendance_date', $date)
      ->range(0, 1)
      ->execute();
    $attendance = $ids
      ? $this->entityTypeManager->getStorage('ruby_staff_attendance')->load(reset($ids))
      : NULL;
    return $attendance instanceof StaffAttendance ? $attendance : NULL;
  }

  /**
   * Records a check-in or check-out under a per-user/day lock.
   *
   * @return string
   *   The machine name of the recorded action.
   *
   * @throws \RuntimeException
   *   If the QR token is invalid, the record is already complete, or locked.
   */
  public function punch(string $token): string {
    if (!$this->isValidToken($token)) {
      throw new \RuntimeException('The clinic QR code has expired. Scan the refreshed code.');
    }
    $uid = (int) $this->currentUser->id();
    $date = $this->clinicDate();
    $lock_name = "ruby_attendance:$uid:$date";
    if (!$this->lock->acquire($lock_name, 10.0)) {
      throw new \RuntimeException('Attendance is being updated. Please try again.');
    }
    try {
      $attendance = $this->attendanceFor($uid, $date);
      $now = $this->time->getRequestTime();
      if (!$attendance) {
        $attendance = $this->entityTypeManager->getStorage('ruby_staff_attendance')->create([
          'staff' => $uid,
          'attendance_date' => $date,
          'check_in' => $now,
          'source' => 'qr',
          'created_by' => $uid,
          'changed_by' => $uid,
        ]);
        $attendance->save();
        return 'check_in';
      }
      if (!$attendance->get('check_in')->value) {
        throw new \RuntimeException('This attendance record needs manager review before a QR punch can be recorded.');
      }
      if ($attendance->get('check_out')->value) {
        throw new \RuntimeException('You have already checked out today.');
      }
      if ($now < (int) $attendance->get('check_in')->value + 15 * 60) {
        throw new \RuntimeException('Check-out is available 15 minutes after check-in.');
      }
      $attendance->set('check_out', $now)->set('changed_by', $uid)->save();
      return 'check_out';
    }
    finally {
      $this->lock->release($lock_name);
    }
  }

  /**
   * Approves a correction and records its previous values for audit.
   */
  public function approveCorrection(StaffAttendanceCorrection $correction, int $reviewer): void {
    $staff_id = (int) $correction->get('staff')->target_id;
    $date = (string) $correction->get('attendance_date')->value;
    $lock_name = "ruby_attendance:$staff_id:$date";
    if (!$this->lock->acquire($lock_name, 10.0)) {
      throw new \RuntimeException('Attendance is being updated. Please review this request again.');
    }
    try {
      $correction = $this->entityTypeManager->getStorage('ruby_attendance_correction')->loadUnchanged($correction->id());
      if (!$correction instanceof StaffAttendanceCorrection || $correction->get('status')->value !== 'pending') {
        throw new \RuntimeException('This attendance correction has already been reviewed.');
      }
      $attendance = $this->attendanceFor($staff_id, $date);
      if (!$attendance) {
        $attendance = $this->entityTypeManager->getStorage('ruby_staff_attendance')->create([
          'staff' => $staff_id,
          'attendance_date' => $date,
          'source' => 'correction',
          'created_by' => $staff_id,
        ]);
      }
      $old_check_in = $attendance->get('check_in')->value;
      $old_check_out = $attendance->get('check_out')->value;
      $check_in = $correction->get('requested_check_in')->value
        ? $this->timestamp($date, $correction->get('requested_check_in')->value)
        : ($old_check_in ? (int) $old_check_in : NULL);
      $check_out = $correction->get('requested_check_out')->value
        ? $this->timestamp($date, $correction->get('requested_check_out')->value)
        : ($old_check_out ? (int) $old_check_out : NULL);
      if ($check_in && $check_out && $check_out <= $check_in) {
        throw new \RuntimeException('The proposed check-out must be later than check-in.');
      }
      if (!$check_in) {
        throw new \RuntimeException('A check-in time must exist before a check-out can be approved.');
      }
      $attendance->set('check_in', $check_in)
        ->set('check_out', $check_out)
        ->set('source', 'correction')
        ->set('changed_by', $reviewer)
        ->save();
      $correction->set('previous_check_in', $old_check_in)
        ->set('previous_check_out', $old_check_out)
        ->set('status', 'approved')
        ->set('reviewed_by', $reviewer)
        ->set('reviewed', $this->time->getRequestTime())
        ->save();
    }
    finally {
      $this->lock->release($lock_name);
    }
  }

  /**
   * Rejects an attendance correction request and records the reviewer.
   */
  public function rejectCorrection(StaffAttendanceCorrection $correction, int $reviewer): void {
    $staff_id = (int) $correction->get('staff')->target_id;
    $date = (string) $correction->get('attendance_date')->value;
    $lock_name = "ruby_attendance:$staff_id:$date";
    if (!$this->lock->acquire($lock_name, 10.0)) {
      throw new \RuntimeException('Attendance is being updated. Please review this request again.');
    }
    try {
      $correction = $this->entityTypeManager->getStorage('ruby_attendance_correction')->loadUnchanged($correction->id());
      if (!$correction instanceof StaffAttendanceCorrection || $correction->get('status')->value !== 'pending') {
        throw new \RuntimeException('This attendance correction has already been reviewed.');
      }
      $correction->set('status', 'rejected')
        ->set('reviewed_by', $reviewer)
        ->set('reviewed', $this->time->getRequestTime())
        ->save();
    }
    finally {
      $this->lock->release($lock_name);
    }
  }

  /**
   * Today's clinic date (Y-m-d) in the clinic's time zone.
   */
  public function clinicDate(): string {
    return (new \DateTimeImmutable('@' . $this->time->getRequestTime()))
      ->setTimezone(new \DateTimeZone(QueueManager::TIMEZONE))
      ->format('Y-m-d');
  }

  /**
   * The HMAC signature for one time window, keyed with the site hash salt.
   */
  private function signature(int $window): string {
    $salt = (string) Settings::get('hash_salt', '');
    if ($salt === '') {
      throw new \LogicException('The Drupal hash salt is required for attendance QR tokens.');
    }
    return hash_hmac('sha256', 'ruby-staff-attendance:' . $window, $salt);
  }

  /**
   * A clinic date and time (HH:MM) as a Unix timestamp.
   */
  private function timestamp(string $date, string $time): int {
    if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $time)) {
      throw new \RuntimeException('The requested attendance time is invalid.');
    }
    return (new \DateTimeImmutable($date . ' ' . $time, new \DateTimeZone(QueueManager::TIMEZONE)))->getTimestamp();
  }

}
