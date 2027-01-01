<?php

declare(strict_types=1);

namespace Drupal\ruby_payroll;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\ruby_payroll\Entity\PayProfile;
use Drupal\ruby_queue\QueueManager;
use Psr\Log\LoggerInterface;

/**
 * Builds the monthly pay sheet and the Zoho Payroll exports.
 *
 * Fixed salaries are paid in Zoho Payroll as usual; the portal adds what
 * changes month to month: days present, approved leave, a doctor's share of
 * fees above the target, and one-off amounts.
 */
final class PayrollManager {

  /**
   * Constructs the manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly QueueManager $queue,
    private readonly AccountInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * The current month, clinic time, as YYYY-MM.
   */
  public function thisMonth(): string {
    return substr($this->queue->today(), 0, 7);
  }

  /**
   * Pay profiles, by name.
   *
   * @return \Drupal\ruby_payroll\Entity\PayProfile[]
   *   The profiles.
   */
  public function profiles(bool $removed = FALSE): array {
    $query = $this->storage('ruby_pay_profile')->getQuery()->accessCheck(FALSE)->sort('name');
    $removed ? $query->exists('removed') : $query->notExists('removed');
    return $this->storage('ruby_pay_profile')->loadMultiple($query->execute());
  }

  /**
   * One-off amounts for a month.
   *
   * @return \Drupal\ruby_payroll\Entity\PayAdjustment[]
   *   The adjustments.
   */
  public function adjustments(string $month, bool $removed = FALSE): array {
    $query = $this->storage('ruby_pay_adjustment')->getQuery()->accessCheck(FALSE)
      ->condition('month', $month)
      ->sort('id');
    $removed ? $query->exists('removed') : $query->notExists('removed');
    return $this->storage('ruby_pay_adjustment')->loadMultiple($query->execute());
  }

  /**
   * The pay sheet for a month: one row per active profile.
   *
   * @return array<int, array<string, mixed>>
   *   Rows keyed by profile id.
   */
  public function sheet(string $month): array {
    [$first, $last] = $this->monthRange($month);
    $extra = [];
    foreach ($this->adjustments($month) as $adjustment) {
      $extra[(int) $adjustment->get('profile')->target_id][] = $adjustment;
    }
    $rows = [];
    foreach ($this->profiles() as $id => $profile) {
      if (!$profile->get('active')->value) {
        continue;
      }
      $uid = (int) $profile->get('account')->target_id;
      $fees = $uid ? $this->fees($uid, $first, $last) : 0.0;
      $target = (float) $profile->get('share_target')->value;
      $percent = (float) $profile->get('share_percent')->value;
      $share = $percent > 0 ? round(max(0, $fees - $target) * $percent / 100) : 0.0;
      $adjust = 0.0;
      foreach ($extra[$id] ?? [] as $adjustment) {
        $adjust += (float) $adjustment->get('amount')->value;
      }
      $fixed = (float) $profile->get('monthly_salary')->value;
      $rows[(int) $id] = [
        'profile' => $profile,
        'fixed' => $fixed,
        'present' => $uid ? $this->daysPresent($uid, $first, $last) : NULL,
        'leave' => $uid ? $this->leaveDays($uid, $first, $last) : NULL,
        'fees' => $percent > 0 ? $fees : NULL,
        'share' => (float) $share,
        'adjustments' => $adjust,
        'adjustment_list' => $extra[$id] ?? [],
        'total' => $fixed + $share + $adjust,
      ];
    }
    return $rows;
  }

  /**
   * A CSV export for a month.
   *
   * @param string $month
   *   YYYY-MM.
   * @param string $kind
   *   One of: 'zoho-earnings' (share and one-off amounts, one line each),
   *   'zoho-attendance' (days present and leave) or 'pay-sheet' (all).
   */
  public function csv(string $month, string $kind): string {
    $sheet = $this->sheet($month);
    $lines = [];
    if ($kind === 'zoho-earnings') {
      $lines[] = ['Employee ID', 'Employee Name', 'Earning Name', 'Amount', 'Month'];
      foreach ($sheet as $row) {
        $p = $row['profile'];
        if ($row['share'] > 0) {
          $lines[] = [
            $p->get('employee_id')->value,
            $p->label(),
            'Incentive (share above target)',
            $this->amount($row['share']),
            $month,
          ];
        }
        foreach ($row['adjustment_list'] as $adjustment) {
          $amount = (float) $adjustment->get('amount')->value;
          $name = $amount < 0 ? 'Deduction: ' : '';
          $lines[] = [
            $p->get('employee_id')->value,
            $p->label(),
            $name . $adjustment->get('note')->value,
            $this->amount($amount),
            $month,
          ];
        }
      }
    }
    elseif ($kind === 'zoho-attendance') {
      $lines[] = ['Employee ID', 'Employee Name', 'Days Present', 'Approved Leave Days', 'Month'];
      foreach ($sheet as $row) {
        $p = $row['profile'];
        $lines[] = [$p->get('employee_id')->value, $p->label(), $row['present'] ?? '', $row['leave'] ?? '', $month];
      }
    }
    else {
      $lines[] = [
        'Employee ID', 'Name', 'Job title', 'Fixed salary', 'Days present', 'Approved leave days',
        'Fees from visits', 'Share above target', 'One-off amounts', 'Total for the month',
      ];
      foreach ($sheet as $row) {
        $p = $row['profile'];
        $lines[] = [
          $p->get('employee_id')->value,
          $p->label(),
          $p->get('job_title')->value,
          $this->amount($row['fixed']),
          $row['present'] ?? '',
          $row['leave'] ?? '',
          $row['fees'] === NULL ? '' : $this->amount($row['fees']),
          $this->amount($row['share']),
          $this->amount($row['adjustments']),
          $this->amount($row['total']),
        ];
      }
    }
    $out = fopen('php://temp', 'r+');
    foreach ($lines as $line) {
      // A leading =, +, - or @ could run as a formula in a spreadsheet.
      fputcsv($out, array_map(fn($v) => preg_match('/^[=+@]/', (string) $v) ? "'" . $v : (string) $v, $line), ',', '"', '');
    }
    rewind($out);
    $csv = (string) stream_get_contents($out);
    fclose($out);
    $this->logger->notice('@user exported @kind for @month.', [
      '@user' => $this->currentUser->getAccountName(),
      '@kind' => $kind,
      '@month' => $month,
    ]);
    return $csv;
  }

  /**
   * Records that someone looked at pay details.
   */
  public function logView(string $what): void {
    $this->logger->notice('@user viewed @what.', ['@user' => $this->currentUser->getAccountName(), '@what' => $what]);
  }

  /**
   * Removes a profile or adjustment; it is kept and can be restored.
   */
  public function remove(string $type, int $id): ?string {
    $entity = $this->storage($type === 'profile' ? 'ruby_pay_profile' : 'ruby_pay_adjustment')->load($id);
    if (!$entity) {
      return NULL;
    }
    $entity->set('removed', $this->time->getRequestTime())->set('removed_by', $this->currentUser->id())->save();
    $this->logger->notice('@user removed pay @type @id.', [
      '@user' => $this->currentUser->getAccountName(),
      '@type' => $type,
      '@id' => $id,
    ]);
    return $entity instanceof PayProfile ? $entity->label() : (string) $entity->get('note')->value;
  }

  /**
   * Restores a removed profile or adjustment.
   */
  public function restore(string $type, int $id): ?string {
    $entity = $this->storage($type === 'profile' ? 'ruby_pay_profile' : 'ruby_pay_adjustment')->load($id);
    if (!$entity) {
      return NULL;
    }
    $entity->set('removed', NULL)->set('removed_by', NULL)->save();
    $this->logger->notice('@user restored pay @type @id.', [
      '@user' => $this->currentUser->getAccountName(),
      '@type' => $type,
      '@id' => $id,
    ]);
    return $entity instanceof PayProfile ? $entity->label() : (string) $entity->get('note')->value;
  }

  /**
   * Days with a check-in in the month.
   */
  public function daysPresent(int $uid, string $first, string $last): int {
    $ids = $this->storage('ruby_staff_attendance')->getQuery()->accessCheck(FALSE)
      ->condition('staff', $uid)
      ->condition('attendance_date', $first, '>=')
      ->condition('attendance_date', $last, '<=')
      ->exists('check_in')
      ->execute();
    $days = [];
    foreach ($this->storage('ruby_staff_attendance')->loadMultiple($ids) as $row) {
      $days[(string) $row->get('attendance_date')->value] = TRUE;
    }
    return count($days);
  }

  /**
   * Approved leave days that fall in the month.
   */
  public function leaveDays(int $uid, string $first, string $last): int {
    $ids = $this->storage('ruby_staff_leave')->getQuery()->accessCheck(FALSE)
      ->condition('staff', $uid)
      ->condition('status', 'approved')
      ->condition('start_date', $last, '<=')
      ->condition('end_date', $first, '>=')
      ->execute();
    $days = 0;
    foreach ($this->storage('ruby_staff_leave')->loadMultiple($ids) as $leave) {
      $start = max($first, (string) $leave->get('start_date')->value);
      $end = min($last, (string) $leave->get('end_date')->value);
      $days += (int) (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days + 1;
    }
    return $days;
  }

  /**
   * Fees collected in the month for a doctor's finished consultations.
   *
   * Free visits count nothing; a visit not yet paid counts nothing.
   */
  public function fees(int $uid, string $first, string $last): float {
    if (!$this->entityTypeManager->hasDefinition('ruby_consultation')) {
      return 0.0;
    }
    $ids = $this->storage('ruby_consultation')->getQuery()->accessCheck(FALSE)
      ->condition('doctor', $uid)
      ->condition('status', 'final')
      ->execute();
    $visits = [];
    foreach ($this->storage('ruby_consultation')->loadMultiple($ids) as $consultation) {
      $visits[] = (int) $consultation->get('visit')->target_id;
    }
    if (!$visits) {
      return 0.0;
    }
    $total = 0.0;
    $visit_ids = $this->storage('ruby_visit')->getQuery()->accessCheck(FALSE)
      ->condition('id', $visits, 'IN')
      ->condition('visit_date', $first, '>=')
      ->condition('visit_date', $last, '<=')
      ->condition('payment_method', ['cash', 'upi', 'card', 'online'], 'IN')
      ->execute();
    foreach ($this->storage('ruby_visit')->loadMultiple($visit_ids) as $visit) {
      $total += (float) $visit->get('fee')->value;
    }
    return $total;
  }

  /**
   * The first and last day of a month, Y-m-d.
   *
   * @return string[]
   *   First and last day.
   */
  public function monthRange(string $month): array {
    $first = new \DateTimeImmutable($month . '-01');
    return [$first->format('Y-m-d'), $first->modify('last day of this month')->format('Y-m-d')];
  }

  /**
   * An amount for export: whole rupees, no separators.
   */
  private function amount(float $value): string {
    return (string) round($value);
  }

  /**
   * Entity storage.
   */
  private function storage(string $type): EntityStorageInterface {
    return $this->entityTypeManager->getStorage($type);
  }

}
