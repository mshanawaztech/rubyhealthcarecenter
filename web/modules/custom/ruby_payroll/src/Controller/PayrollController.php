<?php

declare(strict_types=1);

namespace Drupal\ruby_payroll\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_payroll\PayrollManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * The monthly pay sheet, exports, and remove/restore.
 */
final class PayrollController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(
    private readonly PayrollManager $payroll,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_payroll.manager'), $container->get('request_stack'));
  }

  /**
   * The pay sheet for a month, with staff profiles and one-off amounts.
   */
  public function sheet(): array {
    $month = (string) $this->requestStack->getCurrentRequest()?->query->get('month', '');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
      $month = $this->payroll->thisMonth();
    }
    $this->payroll->logView('the pay sheet for ' . $month);
    $label = (new \DateTimeImmutable($month . '-01'))->format('F Y');
    $prev = (new \DateTimeImmutable($month . '-01'))->modify('-1 month')->format('Y-m');
    $next = (new \DateTimeImmutable($month . '-01'))->modify('+1 month')->format('Y-m');

    $build['#cache']['max-age'] = 0;
    $prev_url = $this->url('ruby_payroll.sheet', ['month' => $prev]);
    $next_url = $this->url('ruby_payroll.sheet', ['month' => $next]);
    $build['nav'] = [
      '#markup' => '<p>' . $this->t('<a href=":prev">← Previous month</a> · <strong>@month</strong> · <a href=":next">Next month →</a>', [
        ':prev' => $prev_url,
        ':next' => $next_url,
        '@month' => $label,
      ]) . '</p>',
    ];
    $build['help'] = [
      '#markup' => '<p>' . $this->t('Fixed salaries are paid in Zoho Payroll as usual. Import the two files below each month: the share above the target and one-off amounts as earnings, and days present and approved leave for attendance. Only people with the Manage payroll permission see this page, and every view is logged.') . '</p>',
    ];
    $rows = [];
    $totals = ['fixed' => 0, 'share' => 0, 'adjustments' => 0, 'total' => 0];
    foreach ($this->payroll->sheet($month) as $row) {
      $p = $row['profile'];
      foreach ($totals as $key => $sum) {
        $totals[$key] = $sum + $row[$key];
      }
      $rows[] = [
        [
          'data' => [
            '#type' => 'link',
            '#title' => $p->label(),
            '#url' => Url::fromRoute('ruby_payroll.profile_edit', ['ruby_pay_profile' => $p->id()]),
          ],
        ],
        $p->get('job_title')->value,
        $p->get('employee_id')->value ?: $this->t('missing'),
        $this->rupees($row['fixed']),
        $row['present'] ?? '—',
        $row['leave'] ?? '—',
        $row['fees'] === NULL ? '—' : $this->rupees($row['fees']),
        $this->rupees($row['share']),
        $this->rupees($row['adjustments']),
        ['data' => ['#markup' => '<strong>' . $this->rupees($row['total']) . '</strong>']],
      ];
    }
    $rows[] = [
      ['data' => ['#markup' => '<strong>' . $this->t('Total') . '</strong>']],
      '', '',
      $this->rupees($totals['fixed']),
      '', '', '',
      $this->rupees($totals['share']),
      $this->rupees($totals['adjustments']),
      ['data' => ['#markup' => '<strong>' . $this->rupees($totals['total']) . '</strong>']],
    ];
    $build['sheet'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Staff'), $this->t('Job'), $this->t('Zoho ID'), $this->t('Fixed'), $this->t('Days present'),
        $this->t('Leave days'), $this->t('Fees from visits'), $this->t('Share'), $this->t('One-off'), $this->t('Total'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No staff pay profiles yet.'),
    ];
    $links = [];
    $exports = [
      'zoho-earnings' => $this->t('Zoho earnings (CSV)'),
      'zoho-attendance' => $this->t('Zoho attendance (CSV)'),
      'pay-sheet' => $this->t('Full pay sheet (CSV)'),
    ];
    foreach ($exports as $kind => $title) {
      $href = $this->url('ruby_payroll.export', ['month' => $month, 'kind' => $kind]);
      $class = $kind === 'zoho-earnings' ? 'button button--primary' : 'button';
      $links[] = '<a class="' . $class . '" href="' . $href . '">' . $title . '</a>';
    }
    $build['export'] = [
      '#markup' => '<p>' . $this->t('Download for @month:', ['@month' => $label]) . ' ' . implode(' ', $links) . '</p>',
    ];
    $add_profile = $this->url('ruby_payroll.profile_add');
    $add_amount = $this->url('ruby_payroll.adjustment_add', ['month' => $month]);
    $build['actions'] = [
      '#markup' => '<p><a class="button" href="' . $add_profile . '">' . $this->t('Add a staff pay profile') . '</a> '
        . '<a class="button" href="' . $add_amount . '">' . $this->t('Add a one-off amount') . '</a></p>',
    ];

    $build['adjust_title'] = ['#markup' => '<h2>' . $this->t('One-off amounts in @month', ['@month' => $label]) . '</h2>'];
    $build['adjust'] = $this->adjustmentTable($month);
    $removed_profiles = $this->payroll->profiles(TRUE);
    $removed_adjust = $this->payroll->adjustments($month, TRUE);
    if ($removed_profiles || $removed_adjust) {
      $build['removed_title'] = ['#markup' => '<h2>' . $this->t('Removed (can be restored)') . '</h2>'];
      $items = [];
      foreach ($removed_profiles as $p) {
        $items[] = ['#markup' => $p->label() . ' · ' . $this->actionLink($this->t('Restore'), 'ruby_payroll.restore', 'profile', (int) $p->id())];
      }
      foreach ($removed_adjust as $a) {
        $items[] = ['#markup' => $a->get('profile')->entity?->label() . ': ' . $a->get('note')->value . ' · ' . $this->actionLink($this->t('Restore'), 'ruby_payroll.restore', 'adjustment', (int) $a->id())];
      }
      $build['removed'] = ['#theme' => 'item_list', '#items' => $items];
    }
    return $build;
  }

  /**
   * A CSV download.
   */
  public function export(string $month, string $kind): Response {
    $response = new Response($this->payroll->csv($month, $kind));
    $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
    $response->headers->set('Content-Disposition', 'attachment; filename="ruby-' . $kind . '-' . $month . '.csv"');
    $response->headers->set('Cache-Control', 'no-store');
    return $response;
  }

  /**
   * Removes a profile or one-off amount (kept, can be restored).
   */
  public function remove(string $type, int $id): RedirectResponse {
    $name = $this->payroll->remove($type, $id);
    if ($name !== NULL) {
      $this->messenger()->addStatus($this->t('@name removed. You can restore it at the bottom of this page.', ['@name' => $name]));
    }
    return $this->redirect('ruby_payroll.sheet');
  }

  /**
   * Restores a removed profile or one-off amount.
   */
  public function restore(string $type, int $id): RedirectResponse {
    $name = $this->payroll->restore($type, $id);
    if ($name !== NULL) {
      $this->messenger()->addStatus($this->t('@name restored.', ['@name' => $name]));
    }
    return $this->redirect('ruby_payroll.sheet');
  }

  /**
   * The month's one-off amounts.
   */
  private function adjustmentTable(string $month): array {
    $rows = [];
    foreach ($this->payroll->adjustments($month) as $a) {
      $rows[] = [
        $a->get('profile')->entity?->label() ?? '',
        $a->get('note')->value,
        $this->rupees((float) $a->get('amount')->value),
        $a->get('created_by')->entity?->getDisplayName() ?? '',
        ['data' => ['#markup' => $this->actionLink($this->t('Remove'), 'ruby_payroll.remove', 'adjustment', (int) $a->id())]],
      ];
    }
    return [
      '#type' => 'table',
      '#header' => [$this->t('Staff'), $this->t('What for'), $this->t('Amount'), $this->t('Added by'), ''],
      '#rows' => $rows,
      '#empty' => $this->t('None this month.'),
    ];
  }

  /**
   * A link with its protection token.
   */
  private function actionLink($title, string $route, string $type, int $id): string {
    $url = Url::fromRoute($route, ['type' => $type, 'id' => $id])->toString();
    return '<a href="' . $url . '">' . $title . '</a>';
  }

  /**
   * A route's address.
   */
  private function url(string $route, array $query = []): string {
    $params = array_intersect_key($query, ['month' => 1, 'kind' => 1]);
    $path_params = $route === 'ruby_payroll.export' ? $params : [];
    $options = $route === 'ruby_payroll.export' ? [] : ['query' => $query];
    return Url::fromRoute($route, $path_params, $options)->toString();
  }

  /**
   * Whole rupees.
   */
  private function rupees(float $amount): string {
    return ($amount < 0 ? '−₹' : '₹') . number_format(abs($amount));
  }

}
