<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reception desk, live queue status, collection report and audit log.
 */
final class ReceptionController extends ControllerBase {

  /**
   * Constructs the controller.
   *
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The queue service.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   */
  public function __construct(
    private readonly QueueManager $queue,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_queue.manager'), $container->get('date.formatter'));
  }

  /**
   * Today's queue.
   */
  public function desk(): array {
    $date = $this->queue->today();
    $visits = $this->queue->visitsForDay($date);
    $count = fn(array $s) => count(array_filter($visits, fn(Visit $v) => in_array($v->status(), $s, TRUE)));
    $account = $this->currentUser();

    $build['#attached']['library'][] = 'ruby_queue/reception';
    $build['#attached']['drupalSettings']['rubyQueue'] = [
      'versionUrl' => Url::fromRoute('ruby_queue.queue_json')->toString(),
      'version' => $this->version($visits),
    ];
    $build['top'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rq-top']],
      'date' => [
        '#markup' => '<p class="rq-lead">' . $this->formatDay($date) . '</p>',
      ],
      'add' => [
        '#type' => 'link',
        '#title' => $this->t('+ Add walk-in'),
        '#url' => Url::fromRoute('ruby_queue.walkin'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
    ];
    if ($account->hasPermission('administer ruby queue')) {
      $build['top']['screen'] = [
        '#type' => 'link',
        '#title' => $this->t('Waiting-room screen'),
        '#url' => Url::fromRoute('ruby_queue.settings', [], ['fragment' => 'edit-monitor']),
        '#attributes' => ['class' => ['button']],
      ];
    }
    $build['stats'] = [
      '#theme' => 'item_list',
      '#attributes' => ['class' => ['rq-stats']],
      '#items' => [
        $this->stat($this->t('Waiting'), $count(['arrived', 'waiting'])),
        $this->stat($this->t('Called / with doctor'), $count(['called', 'with_doctor'])),
        $this->stat($this->t('Completed'), $count(['completed'])),
        $this->stat($this->t('No-show / cancelled'), $count(['no_show', 'cancelled'])),
        $this->capacityStat($date, $this->queue->currentShift()),
      ],
    ];

    $action_labels = [
      'arrived' => $this->t('Arrived'),
      'waiting' => $this->t('Waiting'),
      'called' => $this->t('Call'),
      'with_doctor' => $this->t('With doctor'),
      'completed' => $this->t('Done'),
      'no_show' => $this->t('No-show'),
      'cancelled' => $this->t('Cancel'),
    ];
    $rows = [];
    foreach ($visits as $visit) {
      $patient = $visit->patient();
      $age = $patient?->get('birth_year')->value ? ((int) date('Y') - (int) $patient->get('birth_year')->value) . ' y' : '';
      $sex = strtoupper((string) $patient?->get('sex')->value);
      $name = [
        '#markup' => '<strong>' . Html::escape($patient?->label() ?? '?') . '</strong>'
          . ($visit->get('squeeze_in')->value ? ' <span class="rq-tag rq-tag--warn">' . $this->t('Squeeze-in') . '</span>' : '')
          . '<br><small>' . trim($age . ' ' . $sex) . ' · ' . Html::escape((string) $patient?->maskedMobile()) . '</small>',
      ];

      $links = [];
      foreach (Visit::TRANSITIONS[$visit->status()] ?? [] as $to) {
        $links[] = [
          '#type' => 'link',
          '#title' => $action_labels[$to],
          '#url' => Url::fromRoute('ruby_queue.status', ['ruby_visit' => $visit->id(), 'status' => $to]),
          '#attributes' => ['class' => ['button', 'button--small', $to === 'called' ? 'button--primary' : '']],
        ];
      }
      if ($account->hasPermission('record vitals') && in_array($visit->status(), Visit::ACTIVE, TRUE)) {
        $links[] = [
          '#type' => 'link',
          '#title' => $this->t('Vitals'),
          '#url' => Url::fromRoute('ruby_queue.vitals', ['ruby_visit' => $visit->id()]),
          '#attributes' => ['class' => ['button', 'button--small']],
        ];
      }
      // Clinical records live in ruby_clinic; link to them when it is on.
      if ($patient && $account->hasPermission('view clinical records') && $this->moduleHandler()->moduleExists('ruby_clinic')) {
        $links[] = [
          '#type' => 'link',
          '#title' => $this->t('Records'),
          '#url' => Url::fromRoute('ruby_clinic.records', ['ruby_patient' => $patient->id()]),
          '#attributes' => ['class' => ['button', 'button--small']],
        ];
      }
      if ($account->hasPermission('record desk payments') && $visit->status() !== 'cancelled') {
        $links[] = [
          '#type' => 'link',
          '#title' => $this->t('Pay'),
          '#url' => Url::fromRoute('ruby_queue.payment', ['ruby_visit' => $visit->id()]),
          '#attributes' => ['class' => ['button', 'button--small']],
        ];
      }

      // Other modules add buttons, such as the patient's "your turn" link.
      foreach ($this->moduleHandler()->invokeAll('ruby_queue_visit_links', [$visit]) as $extra) {
        $links[] = $extra;
      }

      $vitals = $visit->get('bp_systolic')->value
        ? $visit->get('bp_systolic')->value . '/' . $visit->get('bp_diastolic')->value
        : ($visit->get('vitals_by')->target_id ? '✓' : '—');
      $paid = $visit->get('payment_method')->value
        ? '₹' . number_format((float) $visit->get('fee')->value) . ' · ' . $this->methodLabel($visit)
        : '—';

      $rows[] = [
        'class' => ['rq-row', 'rq-row--' . $visit->status()],
        'data' => [
          ['data' => ['#markup' => '<span class="rq-token">' . $visit->get('token')->value . '</span>']],
          ['data' => $name],
          $visit->get('visit_type')->getSetting('allowed_values')[$visit->get('visit_type')->value] ?? '',
          [
            'data' => [
              '#markup' => $this->statusBadge($visit),
            ],
          ],
          $vitals,
          $paid,
          ['data' => ['#type' => 'container', '#attributes' => ['class' => ['rq-actions']]] + $links],
        ],
      ];
    }
    $build['queue'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Token'),
        $this->t('Patient'),
        $this->t('Visit'),
        $this->t('Status'),
        $this->t('BP'),
        $this->t('Paid'),
        $this->t('Actions'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('Nobody in the queue yet today. Use "Add walk-in".'),
      '#attributes' => ['class' => ['rq-queue']],
    ];
    $build['note'] = [
      '#markup' => '<p class="rq-note">' . $this->t('Updates by itself every 15 seconds when another desk changes the queue.') . '</p>',
    ];
    $build['#cache']['max-age'] = 0;
    return $build;
  }

  /**
   * A small fingerprint of today's queue, polled by the desk to refresh.
   */
  public function queueJson(): JsonResponse {
    $response = new JsonResponse(['version' => $this->version($this->queue->visitsForDay($this->queue->today()))]);
    $response->headers->set('Cache-Control', 'no-store, private');
    return $response;
  }

  /**
   * Moves a visit to another status (CSRF-protected link).
   */
  public function setStatus(Visit $ruby_visit, string $status): RedirectResponse {
    if ($this->queue->moveTo($ruby_visit, $status)) {
      $this->messenger()->addStatus($this->t('@token: @status.', [
        '@token' => $ruby_visit->get('token')->value,
        '@status' => Visit::STATUSES[$status],
      ]));
    }
    else {
      $this->messenger()->addWarning($this->t("@token can't go from @from to @to.", [
        '@token' => $ruby_visit->get('token')->value,
        '@from' => Visit::STATUSES[$ruby_visit->status()] ?? $ruby_visit->status(),
        '@to' => Visit::STATUSES[$status],
      ]));
    }
    return $this->redirect('ruby_queue.reception');
  }

  /**
   * Daily collection by payment method.
   */
  public function collection(Request $request): array {
    $date = (string) $request->query->get('date', $this->queue->today());
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
      $date = $this->queue->today();
    }
    $totals = [];
    $rows = [];
    $sum = 0.0;
    foreach ($this->queue->visitsForDay($date) as $visit) {
      $method = (string) $visit->get('payment_method')->value;
      if ($method === '') {
        continue;
      }
      $amount = (float) $visit->get('fee')->value;
      $totals[$method] = ($totals[$method] ?? 0) + $amount;
      $sum += $amount;
      $rows[] = [
        $visit->get('token')->value,
        $visit->patient()?->label() ?? '',
        $this->methodLabel($visit),
        '₹' . number_format($amount, 2),
        (string) $visit->get('payment_ref')->value,
        $visit->get('paid_at')->value ? $this->dateFormatter->format((int) $visit->get('paid_at')->value, 'custom', 'H:i', QueueManager::TIMEZONE) : '',
        $visit->get('paid_by')->entity?->getDisplayName() ?? '',
      ];
    }
    $summary = [];
    $methods = [
      'cash' => $this->t('Cash'),
      'upi' => $this->t('UPI at desk'),
      'card' => $this->t('Card at desk'),
      'online' => $this->t('Online'),
      'free' => $this->t('Free / waived'),
    ];
    foreach ($methods as $key => $label) {
      $summary[] = [$label, '₹' . number_format($totals[$key] ?? 0, 2)];
    }
    $summary[] = [
      ['data' => ['#markup' => '<strong>' . $this->t('Total') . '</strong>']],
      ['data' => ['#markup' => '<strong>₹' . number_format($sum, 2) . '</strong>']],
    ];

    $build['#attached']['library'][] = 'ruby_queue/reception';
    $build['date'] = [
      '#type' => 'inline_template',
      '#template' => '<form method="get" class="rq-date"><label for="rq-d">{{ label }}</label> <input id="rq-d" type="date" name="date" value="{{ date }}"> <button class="button button--small">{{ show }}</button></form>',
      '#context' => ['label' => $this->t('Day'), 'date' => $date, 'show' => $this->t('Show')],
    ];
    $build['summary'] = [
      '#type' => 'table',
      '#header' => [$this->t('Method'), $this->t('Amount')],
      '#rows' => $summary,
    ];
    $build['detail'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Token'),
        $this->t('Patient'),
        $this->t('Method'),
        $this->t('Amount'),
        $this->t('Reference'),
        $this->t('Time'),
        $this->t('Recorded by'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No payments recorded on this day.'),
    ];
    $build['#cache']['max-age'] = 0;
    return $build;
  }

  /**
   * The latest queue changes: who did what, when.
   */
  public function audit(): array {
    $storage = $this->entityTypeManager()->getStorage('ruby_visit_log');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('id', 'DESC')->range(0, 200)->execute();
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $log) {
      $visit = $log->get('visit')->entity;
      $rows[] = [
        $this->dateFormatter->format((int) $log->get('created')->value, 'custom', 'j M Y, H:i', QueueManager::TIMEZONE),
        $log->get('uid')->entity?->getDisplayName() ?? '',
        $visit ? $visit->get('visit_date')->value . ' ' . $visit->get('token')->value : '',
        $log->get('action')->value,
        $this->changeLabel((string) $log->get('from_status')->value, (string) $log->get('to_status')->value),
        $log->get('details')->value,
      ];
    }
    return [
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('When'),
          $this->t('Staff'),
          $this->t('Visit'),
          $this->t('Action'),
          $this->t('Change'),
          $this->t('Details'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No queue activity yet.'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * The payment method as staff call it, e.g. "UPI at desk".
   */
  private function methodLabel(Visit $visit): string {
    $value = (string) $visit->get('payment_method')->value;
    return (string) ($visit->get('payment_method')->getSetting('allowed_values')[$value] ?? $value);
  }

  /**
   * Shows a change as "Waiting → Called", or a dash when nothing changed.
   */
  private function changeLabel(string $from, string $to): string {
    if ($from === $to) {
      return '—';
    }
    $label = fn(string $s) => Visit::STATUSES[$s] ?? $s;
    return $from === '' ? $label($to) : $label($from) . ' → ' . $label($to);
  }

  /**
   * One counter tile on the desk.
   */
  private function stat($label, int $value): array {
    return ['#markup' => '<small>' . $label . '</small><strong>' . $value . '</strong>'];
  }

  /**
   * Shows how full the current shift is, for example "Morning booked 12 / 40".
   */
  private function capacityStat(string $date, string $shift): array {
    $label = $shift === 'morning' ? $this->t('Morning booked') : $this->t('Evening booked');
    $used = $this->queue->shiftCount($date, $shift);
    $cap = $this->queue->capacity($shift, $date);
    $class = $used >= $cap ? ' class="rq-full"' : '';
    return ['#markup' => '<small>' . $label . '</small><strong' . $class . '>' . $used . ' / ' . $cap . '</strong>'];
  }

  /**
   * A coloured status label.
   */
  private function statusBadge(Visit $visit): string {
    $status = $visit->status();
    return '<span class="rq-status rq-status--' . $status . '">' . (Visit::STATUSES[$status] ?? '') . '</span>';
  }

  /**
   * A clinic day (Y-m-d) as "Friday, 25 December 2026".
   */
  private function formatDay(string $date): string {
    return $this->dateFormatter->format(strtotime($date . ' 12:00'), 'custom', 'l, j F Y', QueueManager::TIMEZONE);
  }

  /**
   * Changes whenever any of the day's visits is added or changed.
   *
   * @param \Drupal\ruby_queue\Entity\Visit[] $visits
   *   The visits.
   */
  private function version(array $visits): string {
    $parts = array_map(fn(Visit $v) => $v->id() . ':' . $v->get('changed')->value, $visits);
    return substr(hash('sha256', implode(',', $parts)), 0, 16);
  }

}
