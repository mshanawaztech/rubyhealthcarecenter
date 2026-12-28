<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Doctor queue and consultation entry point.
 */
final class DoctorController extends ControllerBase {

  public function __construct(
    private readonly QueueManager $queue,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_queue.manager'),
    );
  }

  /**
   * Today's doctor queue.
   */
  public function desk(): array {
    $visits = $this->queue->visitsForDay($this->queue->today());
    $rows = [];
    $next = NULL;
    $shift = $this->queue->currentShift();
    $shiftLabel = $shift === 'morning' ? $this->t('Morning OPD') : $this->t('Evening OPD');
    foreach ($visits as $visit) {
      if ($visit->get('shift')->value !== $shift
        || !in_array($visit->status(), ['arrived', 'waiting', 'called', 'with_doctor'], TRUE)) {
        continue;
      }
      if ($next === NULL && in_array($visit->status(), ['arrived', 'waiting'], TRUE)) {
        $next = $visit;
      }
      $patient = $visit->patient();
      $actions = [];
      if (in_array($visit->status(), ['called', 'with_doctor'], TRUE)) {
        $actions[] = [
          '#type' => 'link',
          '#title' => $this->t('Consultation'),
          '#url' => Url::fromRoute('ruby_queue.doctor_complete', ['ruby_visit' => $visit->id()]),
          '#attributes' => ['class' => ['button', 'button--small']],
        ];
      }
      $rows[] = [
        $visit->get('token')->value,
        $patient?->label() ?? '',
        Visit::STATUSES[$visit->status()] ?? $visit->status(),
        $this->vitals($visit),
        ['data' => ['#type' => 'container', '#attributes' => ['class' => ['rq-actions']]] + $actions],
      ];
    }
    return [
      '#attached' => ['library' => ['ruby_queue/reception']],
      'lead' => [
        '#markup' => '<p>' . $this->t('Private doctor view. Showing the @shift shift.', ['@shift' => $shiftLabel]) . '</p>',
      ],
      'call_next' => $next ? [
        '#type' => 'link',
        '#title' => $this->t('Call next patient (@token)', ['@token' => $next->get('token')->value]),
        '#url' => Url::fromRoute('ruby_queue.doctor_next', ['ruby_visit' => $next->id()]),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ] : [
        '#markup' => '<p>' . $this->t('No patients are waiting in this shift.') . '</p>',
      ],
      'queue' => [
        '#type' => 'table',
        '#header' => [$this->t('Token'), $this->t('Patient'), $this->t('Status'), $this->t('Vitals'), $this->t('Actions')],
        '#rows' => $rows,
        '#empty' => $this->t('No active patients in today\'s queue.'),
        '#attributes' => ['class' => ['rq-queue']],
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Calls a patient and starts a consultation.
   */
  public function callNext(Visit $ruby_visit): RedirectResponse {
    if ($ruby_visit->access('update')
      && $ruby_visit->get('visit_date')->value === $this->queue->today()
      && $ruby_visit->get('shift')->value === $this->queue->currentShift()
      && in_array($ruby_visit->status(), ['arrived', 'waiting'], TRUE)
      && $this->queue->moveTo($ruby_visit, 'called')) {
      $this->messenger()->addStatus($this->t('@token called.', ['@token' => $ruby_visit->get('token')->value]));
    }
    else {
      $this->messenger()->addWarning($this->t('That patient is not waiting to be called.'));
    }
    return $this->redirect('ruby_queue.doctor');
  }

  private function vitals(Visit $visit): string {
    $systolic = $visit->get('bp_systolic')->value;
    $diastolic = $visit->get('bp_diastolic')->value;
    if (!$systolic) {
      return '—';
    }
    $parts = [$systolic . '/' . $diastolic . ' BP'];
    if ($visit->get('pulse')->value) {
      $parts[] = $visit->get('pulse')->value . ' pulse';
    }
    if ($visit->get('spo2')->value) {
      $parts[] = $visit->get('spo2')->value . '% SpO2';
    }
    return implode(' · ', $parts);
  }
}
