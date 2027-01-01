<?php

declare(strict_types=1);

namespace Drupal\ruby_finance;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\ruby_payroll\PayrollManager;
use Drupal\ruby_queue\QueueManager;

/**
 * Collections, salaries and expenses for a month, and what break-even takes.
 */
final class Finance {

  /**
   * Days a month is assumed open when there are no visits yet.
   */
  public const DEFAULT_OPEN_DAYS = 26;

  /**
   * Constructs the service.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly QueueManager $queue,
    private readonly AccountInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly ?PayrollManager $payroll = NULL,
  ) {}

  /**
   * The current month as YYYY-MM.
   */
  public function thisMonth(): string {
    return substr($this->queue->today(), 0, 7);
  }

  /**
   * One month's figures.
   *
   * @return array<string, mixed>
   *   Amounts in rupees and counts.
   */
  public function month(string $month): array {
    $first = $month . '-01';
    $last = (new \DateTimeImmutable($first))->modify('last day of this month')->format('Y-m-d');
    $visits = $this->storage('ruby_visit');
    $ids = $visits->getQuery()->accessCheck(FALSE)
      ->condition('visit_date', $first, '>=')
      ->condition('visit_date', $last, '<=')
      ->execute();
    $collected = 0.0;
    $paid = 0;
    $seen = 0;
    $days = [];
    foreach ($visits->loadMultiple($ids) as $visit) {
      if ($visit->get('status')->value === 'completed') {
        $seen++;
        $days[(string) $visit->get('visit_date')->value] = TRUE;
      }
      if (in_array($visit->get('payment_method')->value, ['cash', 'upi', 'card', 'online'], TRUE)) {
        $collected += (float) $visit->get('fee')->value;
        $paid++;
      }
    }
    $expenses = [];
    $expense_total = 0.0;
    foreach ($this->expenses($month) as $expense) {
      $category = (string) $expense->get('category')->value;
      $expenses[$category] = ($expenses[$category] ?? 0) + (float) $expense->get('amount')->value;
      $expense_total += (float) $expense->get('amount')->value;
    }
    $salaries = 0.0;
    if ($this->payroll) {
      foreach ($this->payroll->sheet($month) as $row) {
        $salaries += (float) $row['total'];
      }
    }
    $costs = $salaries + $expense_total;
    $open_days = count($days) ?: self::DEFAULT_OPEN_DAYS;
    $average_fee = $paid ? $collected / $paid : 0.0;
    return [
      'month' => $month,
      'collected' => $collected,
      'paid_visits' => $paid,
      'seen' => $seen,
      'open_days' => count($days),
      'per_day' => count($days) ? $seen / count($days) : 0.0,
      'average_fee' => $average_fee,
      'salaries' => $salaries,
      'expenses' => $expenses,
      'expense_total' => $expense_total,
      'costs' => $costs,
      'profit' => $collected - $costs,
      'break_even_per_day' => $average_fee > 0 ? (int) ceil($costs / $average_fee / $open_days) : NULL,
    ];
  }

  /**
   * Expenses in a month, newest first.
   *
   * @return \Drupal\ruby_finance\Entity\Expense[]
   *   The expenses.
   */
  public function expenses(string $month, bool $removed = FALSE): array {
    $query = $this->storage('ruby_expense')->getQuery()->accessCheck(FALSE)
      ->condition('spent_on', $month . '-01', '>=')
      ->condition('spent_on', $month . '-31', '<=')
      ->sort('spent_on', 'DESC')
      ->sort('id', 'DESC');
    $removed ? $query->exists('removed') : $query->notExists('removed');
    return $this->storage('ruby_expense')->loadMultiple($query->execute());
  }

  /**
   * Removes or restores an expense; removed ones are kept.
   */
  public function toggle(int $id, bool $remove): ?string {
    $expense = $this->storage('ruby_expense')->load($id);
    if (!$expense) {
      return NULL;
    }
    $expense->set('removed', $remove ? $this->time->getRequestTime() : NULL)
      ->set('removed_by', $remove ? $this->currentUser->id() : NULL)
      ->save();
    return (string) ($expense->get('note')->value ?: $expense->get('category')->value);
  }

  /**
   * Entity storage.
   */
  private function storage(string $type): EntityStorageInterface {
    return $this->entityTypeManager->getStorage($type);
  }

}
