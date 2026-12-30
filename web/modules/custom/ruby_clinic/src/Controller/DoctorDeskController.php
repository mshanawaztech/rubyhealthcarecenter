<?php

declare(strict_types=1);

namespace Drupal\ruby_clinic\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_clinic\ClinicalRecords;
use Drupal\ruby_clinic\Form\ConsultationForm;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * The consulting room's view of the queue, and the clinical records page.
 */
final class DoctorDeskController extends ControllerBase {

  /**
   * The queue service.
   *
   * @var \Drupal\ruby_queue\QueueManager
   */
  protected $queue;

  /**
   * The clinical records service.
   *
   * @var \Drupal\ruby_clinic\ClinicalRecords
   */
  protected $records;

  /**
   * Constructs the controller.
   *
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The queue service.
   * @param \Drupal\ruby_clinic\ClinicalRecords $records
   *   The clinical records service.
   */
  public function __construct(QueueManager $queue, ClinicalRecords $records) {
    $this->queue = $queue;
    $this->records = $records;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_queue.manager'), $container->get('ruby_clinic.records'));
  }

  /**
   * The current shift's patients, in token order.
   */
  public function desk(): array {
    $date = $this->queue->today();
    $shift = $this->queue->currentShift();
    $back = ['destination' => Url::fromRoute('ruby_clinic.desk')->toString()];
    $rows = [];
    $first_waiting = NULL;
    foreach ($this->queue->visitsForDay($date) as $visit) {
      if ($visit->get('shift')->value !== $shift || in_array($visit->status(), ['cancelled', 'booked'], TRUE)) {
        continue;
      }
      $patient = $visit->patient();
      $status = $visit->status();
      $links = [];
      if (in_array($status, QueueManager::WAITING, TRUE)) {
        $first_waiting ??= $visit;
        $links[] = $this->button($this->t('Call'), $this->statusUrl($visit, 'called', $back));
      }
      if (in_array($status, ['called', 'with_doctor'], TRUE)) {
        $label = $status === 'called' ? $this->t('Start consultation') : $this->t('Continue');
        $links[] = $this->button($label, Url::fromRoute('ruby_clinic.consult', ['ruby_visit' => $visit->id()]), TRUE);
      }
      if ($status === 'called') {
        $links[] = $this->button($this->t('Not here'), $this->statusUrl($visit, 'waiting', $back));
      }
      if ($status === 'completed' && ($consultation = $this->records->forVisit($visit)) && $consultation->isFinal()) {
        $links[] = $this->button($this->t('Print'), Url::fromRoute('ruby_clinic.print', ['ruby_consultation' => $consultation->id()]));
        $links[] = $this->button($this->t('View'), Url::fromRoute('ruby_clinic.consult', ['ruby_visit' => $visit->id()]));
      }
      if ($status !== 'completed' && $status !== 'no_show') {
        $links[] = $this->button($this->t('Blank slip'), Url::fromRoute('ruby_clinic.slip', ['ruby_visit' => $visit->id()]));
      }
      $age = $patient?->get('birth_year')->value ? ((int) date('Y') - (int) $patient->get('birth_year')->value) . ' y' : '';
      $rows[] = [
        'class' => ['rc-row', 'rc-row--' . $status],
        'data' => [
          ['data' => ['#markup' => '<strong>' . Html::escape((string) $visit->get('token')->value) . '</strong>']],
          ['data' => ['#markup' => '<strong>' . Html::escape($patient?->label() ?? '?') . '</strong><br><small>' . Html::escape(trim($age . ' ' . strtoupper((string) $patient?->get('sex')->value))) . '</small>' . ($visit->get('squeeze_in')->value ? ' <span class="rc-tag">' . $this->t('Squeeze-in') . '</span>' : '')]],
          // Plain strings: the table template escapes them.
          $this->visitType($visit),
          ClinicalRecords::vitalsLine($visit) ?: '—',
          ['data' => ['#markup' => '<span class="rc-status rc-status--' . $status . '">' . (Visit::STATUSES[$status] ?? $status) . '</span>']],
          ['data' => $links],
        ],
      ];
    }
    $build['#attached']['library'][] = 'ruby_clinic/doctor';
    $build['top'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rc-top']],
      'shift' => [
        '#markup' => '<p class="rc-lead">' . ($shift === 'morning' ? $this->t('Morning OPD') : $this->t('Evening OPD'))
          . ' · ' . $this->t('@n waiting', ['@n' => $this->queue->waitingCount($date, $shift)]) . '</p>',
      ],
    ];
    if ($first_waiting) {
      $next_label = $this->t('Call next: @token', ['@token' => $first_waiting->get('token')->value]);
      $build['top']['next'] = $this->button($next_label, $this->statusUrl($first_waiting, 'called', $back), TRUE);
    }
    $build['table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Token'),
        $this->t('Patient'),
        $this->t('Visit'),
        $this->t('Vitals'),
        $this->t('Status'),
        '',
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No patients in this shift yet.'),
      '#attributes' => ['class' => ['rc-table']],
    ];
    $build['#cache']['max-age'] = 0;
    return $build;
  }

  /**
   * Opens the consultation, moving the patient to "With doctor".
   */
  public function consult(Visit $ruby_visit): array|RedirectResponse {
    $status = $ruby_visit->status();
    $consultation = $this->records->forVisit($ruby_visit);
    if (in_array($status, ['cancelled', 'no_show', 'booked'], TRUE) && !$consultation) {
      $this->messenger()->addWarning($this->t('@token is not in the consulting queue.', ['@token' => $ruby_visit->get('token')->value]));
      return $this->redirect('ruby_clinic.desk');
    }
    if (in_array($status, QueueManager::WAITING, TRUE)) {
      $this->queue->moveTo($ruby_visit, 'called');
      $status = $ruby_visit->status();
    }
    if ($status === 'called') {
      $this->queue->moveTo($ruby_visit, 'with_doctor');
    }
    return $this->formBuilder()->getForm(ConsultationForm::class, $ruby_visit);
  }

  /**
   * All of a patient's finished consultations (doctors and nurses).
   */
  public function records(Patient $ruby_patient): array {
    $build['#attached']['library'][] = 'ruby_clinic/doctor';
    $age = $ruby_patient->get('birth_year')->value ? ((int) date('Y') - (int) $ruby_patient->get('birth_year')->value) . ' y' : '';
    $build['who'] = [
      '#markup' => '<p class="rc-lead"><strong>' . Html::escape($ruby_patient->label()) . '</strong> · '
        . Html::escape(trim($age . ' ' . strtoupper((string) $ruby_patient->get('sex')->value))) . ' · '
        . Html::escape($ruby_patient->maskedMobile()) . '</p>'
        . '<p><small>' . $this->t('Opening this page is recorded in the audit log under your name.') . '</small></p>',
    ];
    $history = $this->records->history($ruby_patient, NULL, 50);
    foreach ($history as $consultation) {
      $build['c' . $consultation->id()] = $this->records->summary($consultation, 'records page');
    }
    if (!$history) {
      $build['none'] = ['#markup' => '<p>' . $this->t('No finished consultations yet.') . '</p>'];
    }
    $build['#cache']['max-age'] = 0;
    return $build;
  }

  /**
   * The visit type's label, e.g. "General medicine" rather than "general".
   */
  private function visitType(Visit $visit): string {
    $value = (string) $visit->get('visit_type')->value;
    $labels = $visit->get('visit_type')->getFieldDefinition()->getSetting('allowed_values') ?? [];
    return (string) ($labels[$value] ?? $value);
  }

  /**
   * A CSRF-protected queue status link that returns to the doctor desk.
   */
  private function statusUrl(Visit $visit, string $status, array $back): Url {
    return Url::fromRoute('ruby_queue.status', ['ruby_visit' => $visit->id(), 'status' => $status], ['query' => $back]);
  }

  /**
   * A small button link.
   */
  private function button($title, Url $url, bool $primary = FALSE): array {
    return [
      '#type' => 'link',
      '#title' => $title,
      '#url' => $url,
      '#attributes' => ['class' => array_filter(['button', 'button--small', $primary ? 'button--primary' : ''])],
    ];
  }

}
