<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Vitals at check-in: BP, pulse, temperature, weight and SpO2.
 */
final class VitalsForm extends FormBase {

  /**
   * Field ranges: values outside them are typing mistakes, not readings.
   */
  private const RANGES = [
    'bp_systolic' => ['Systolic BP (mmHg)', 50, 260, 1],
    'bp_diastolic' => ['Diastolic BP (mmHg)', 30, 160, 1],
    'pulse' => ['Pulse (/min)', 30, 220, 1],
    'temperature_c' => ['Temperature (°C)', 32, 43, 0.1],
    'weight_kg' => ['Weight (kg)', 0.5, 250, 0.1],
    'spo2' => ['SpO₂ (%)', 50, 100, 1],
  ];

  /**
   * The queue service.
   *
   * @var \Drupal\ruby_queue\QueueManager
   */
  protected $queue;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The queue service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(QueueManager $queue, EntityTypeManagerInterface $entityTypeManager) {
    // Plain (not readonly) properties: Drupal serialises forms between
    // requests and restores services into these properties afterwards.
    $this->queue = $queue;
    $this->entityTypeManager = $entityTypeManager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_queue.manager'), $container->get('entity_type.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_queue_vitals';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Visit $ruby_visit = NULL): array {
    $form_state->set('visit_id', $ruby_visit->id());
    $form['#attached']['library'][] = 'ruby_queue/reception';
    $form['who'] = [
      '#markup' => '<p class="rq-lead"><strong>' . Html::escape((string) $ruby_visit->get('token')->value) . '</strong> · '
        . Html::escape($ruby_visit->patient()?->label() ?? '') . '</p>',
    ];
    $form['grid'] = ['#type' => 'container', '#attributes' => ['class' => ['rq-vitals']]];
    foreach (self::RANGES as $key => [$label, $min, $max, $step]) {
      $form['grid'][$key] = [
        '#type' => 'number',
        '#title' => $label,
        '#min' => $min,
        '#max' => $max,
        '#step' => $step,
        '#default_value' => $ruby_visit->get($key)->value,
      ];
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save vitals'),
      '#button_type' => 'primary',
    ];
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Back to the desk'),
      '#url' => Url::fromRoute('ruby_queue.reception'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $sys = $form_state->getValue('bp_systolic');
    $dia = $form_state->getValue('bp_diastolic');
    if (($sys === '') !== ($dia === '')) {
      $form_state->setErrorByName($sys === '' ? 'bp_systolic' : 'bp_diastolic', $this->t('Enter both BP numbers, or neither.'));
    }
    elseif ($sys !== '' && (float) $dia >= (float) $sys) {
      $form_state->setErrorByName('bp_diastolic', $this->t('Diastolic must be lower than systolic. Check the reading.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $visit = $this->entityTypeManager->getStorage('ruby_visit')->load($form_state->get('visit_id'));
    $this->queue->recordVitals($visit, array_intersect_key($form_state->getValues(), self::RANGES));
    $this->messenger()->addStatus($this->t('Vitals saved for @token.', ['@token' => $visit->get('token')->value]));
    $form_state->setRedirect('ruby_queue.reception');
  }

}
