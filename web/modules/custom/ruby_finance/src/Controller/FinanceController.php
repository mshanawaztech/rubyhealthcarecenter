<?php

declare(strict_types=1);

namespace Drupal\ruby_finance\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_finance\Entity\Expense;
use Drupal\ruby_finance\Finance;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The monthly profit and break-even dashboard, and the expense list.
 */
final class FinanceController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(
    private readonly Finance $finance,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_finance.finance'), $container->get('request_stack'));
  }

  /**
   * The dashboard.
   */
  public function dashboard(): array {
    $month = (string) $this->requestStack->getCurrentRequest()?->query->get('month', '');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
      $month = $this->finance->thisMonth();
    }
    $start = new \DateTimeImmutable($month . '-01');
    $f = $this->finance->month($month);
    $build['#cache']['max-age'] = 0;
    $build['nav'] = [
      '#markup' => '<p>' . $this->t('<a href=":prev">← Previous month</a> · <strong>@month</strong> · <a href=":next">Next month →</a>', [
        ':prev' => Url::fromRoute('ruby_finance.dashboard', [], ['query' => ['month' => $start->modify('-1 month')->format('Y-m')]])->toString(),
        ':next' => Url::fromRoute('ruby_finance.dashboard', [], ['query' => ['month' => $start->modify('+1 month')->format('Y-m')]])->toString(),
        '@month' => $start->format('F Y'),
      ]) . '</p>',
    ];
    $rows = [
      [$this->t('Collected (cash, UPI, card, online)'), $this->rupees($f['collected'])],
      [$this->t('Salaries and shares (from Payroll)'), '− ' . $this->rupees($f['salaries'])],
      [$this->t('Expenses'), '− ' . $this->rupees($f['expense_total'])],
      [
        ['data' => ['#markup' => '<strong>' . $this->t('Profit') . '</strong>']],
        ['data' => ['#markup' => '<strong>' . ($f['profit'] < 0 ? '−' : '') . $this->rupees(abs($f['profit'])) . '</strong>']],
      ],
    ];
    $build['money'] = [
      '#type' => 'table',
      '#caption' => $this->t('Money in @month', ['@month' => $start->format('F Y')]),
      '#rows' => $rows,
    ];
    $build['patients'] = [
      '#type' => 'table',
      '#caption' => $this->t('Patients'),
      '#rows' => [
        [$this->t('Patients seen'), $f['seen']],
        [$this->t('Days open'), $f['open_days']],
        [$this->t('Patients a day (average)'), number_format($f['per_day'], 1)],
        [$this->t('Average fee collected'), $this->rupees($f['average_fee'])],
        [
          ['data' => ['#markup' => '<strong>' . $this->t('Patients a day needed to break even') . '</strong>']],
          [
            'data' => [
              '#markup' => '<strong>' . ($f['break_even_per_day'] ?? $this->t('not yet: no paid visits this month')) . '</strong>',
            ],
          ],
        ],
      ],
    ];
    $build['how'] = [
      '#markup' => '<p><small>' . $this->t('Break-even = (salaries + expenses) ÷ average fee ÷ days open (26 days when the month has no visits yet). Free and unpaid visits count nothing.') . '</small></p>',
    ];

    $trend = [];
    for ($i = 5; $i >= 0; $i--) {
      $m = $start->modify("-$i month")->format('Y-m');
      $row = $this->finance->month($m);
      $trend[] = [
        (new \DateTimeImmutable($m . '-01'))->format('M Y'),
        $row['seen'],
        $this->rupees($row['collected']),
        $this->rupees($row['costs']),
        ($row['profit'] < 0 ? '−' : '') . $this->rupees(abs($row['profit'])),
      ];
    }
    $build['trend'] = [
      '#type' => 'table',
      '#caption' => $this->t('Last 6 months'),
      '#header' => [
        $this->t('Month'),
        $this->t('Patients seen'),
        $this->t('Collected'),
        $this->t('Costs'),
        $this->t('Profit'),
      ],
      '#rows' => $trend,
    ];

    $build['add'] = [
      '#type' => 'link',
      '#title' => $this->t('Add an expense'),
      '#url' => Url::fromRoute('ruby_finance.expense_add', [], ['query' => ['month' => $month]]),
      '#attributes' => ['class' => ['button', 'button--primary']],
      '#prefix' => '<h2>' . $this->t('Expenses in @month', ['@month' => $start->format('F Y')]) . '</h2><p>',
      '#suffix' => '</p>',
    ];
    $build['expenses'] = $this->expenseTable($this->finance->expenses($month), 'remove');
    $removed = $this->finance->expenses($month, TRUE);
    if ($removed) {
      $build['removed_title'] = ['#markup' => '<h2>' . $this->t('Removed (can be restored)') . '</h2>'];
      $build['removed'] = $this->expenseTable($removed, 'restore');
    }
    return $build;
  }

  /**
   * Removes or restores an expense.
   */
  public function toggle(int $id, string $action): RedirectResponse {
    $name = $this->finance->toggle($id, $action === 'remove');
    if ($name !== NULL) {
      $this->messenger()->addStatus($action === 'remove'
        ? $this->t('Expense removed. You can restore it below.')
        : $this->t('Expense restored.'));
    }
    return $this->redirect('ruby_finance.dashboard');
  }

  /**
   * A table of expenses.
   *
   * @param \Drupal\ruby_finance\Entity\Expense[] $expenses
   *   The expenses.
   * @param string $action
   *   The link to show: 'remove' or 'restore'.
   */
  private function expenseTable(array $expenses, string $action): array {
    $rows = [];
    foreach ($expenses as $expense) {
      $rows[] = [
        $expense->get('spent_on')->value,
        Expense::CATEGORIES[$expense->get('category')->value] ?? '',
        $expense->get('note')->value,
        $this->rupees((float) $expense->get('amount')->value),
        $expense->get('created_by')->entity?->getDisplayName() ?? '',
        [
          'data' => [
            '#type' => 'link',
            '#title' => $action === 'remove' ? $this->t('Remove') : $this->t('Restore'),
            '#url' => Url::fromRoute('ruby_finance.expense_toggle', ['id' => $expense->id(), 'action' => $action]),
          ],
        ],
      ];
    }
    return [
      '#type' => 'table',
      '#header' => [
        $this->t('Date'),
        $this->t('Category'),
        $this->t('What for'),
        $this->t('Amount'),
        $this->t('Added by'),
        '',
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No expenses yet for this month.'),
    ];
  }

  /**
   * Whole rupees.
   */
  private function rupees(float $amount): string {
    return '₹' . number_format(round($amount));
  }

}
