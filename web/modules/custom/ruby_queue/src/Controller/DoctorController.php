<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Datetime\DateFormatterInterface;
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
    private readonly DateFormatterInterface $dateFormatter,
    private readonly CsrfTokenGenerator $csrfToken,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_queue.manager'),
      $container->get('date.formatter'),
      $container->get('csrf_token'),
    );
  }

  /**
   * Today's doctor queue.
   */
  public function desk(): array {
    $visits = $this->queue->visitsForDay($this->queue->today());
    $rows = [];
    foreach ($visits as $visit) {
      if (!in_array($visit->status(), ['arrived', 'waiting', 'called', 'with_doctor'], TRUE)) {
        continue;
      }
      $patient = $visit->patient();
      $actions = [];
      if ($visit->status() === 'waiting') {
        $callUrl = Url::fromRoute('ruby_queue.doctor_next', ['ruby_visit' => $visit->id()]);
        $callUrl->setOption('query', [
          'token' => $this->csrfToken->get('/doctor/visit/' . $visit->id() . '/call-next'),
        ]);
        $actions[] = [
          '#type' => 'link',
          '#title' => $this->t('Call next'),
          '#url' => $callUrl,
          '#attributes' => ['class' => ['button', 'button--primary', 'button--small']],
        ];
      }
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
        '#markup' => '<p>' . $this->t('Private doctor view. Call only patients assigned to your current shift.') . '</p>',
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
    if ($this->queue->moveTo($ruby_visit, 'called')) {
      $ruby_visit->set('consultation_started', $this->queueTime())->set('treated_by', $this->currentUser()->id())->save();
      $this->messenger()->addStatus($this->t('@token called.', ['@token' => $ruby_visit->get('token')->value]));
    }
    else {
      $this->messenger()->addWarning($this->t('That patient is not waiting to be called.'));
    }
    return $this->redirect('ruby_queue.doctor');
  }

  private function queueTime(): int {
    return (int) \Drupal::time()->getRequestTime();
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
