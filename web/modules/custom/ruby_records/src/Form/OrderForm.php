<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\QueueManager;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * A doctor orders lab tests or an X-ray for a patient.
 */
final class OrderForm extends FormBase {

  /**
   * The records manager.
   *
   * @var \Drupal\ruby_records\RecordsManager
   */
  protected $records;

  /**
   * The queue manager.
   *
   * @var \Drupal\ruby_queue\QueueManager
   */
  protected $queue;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_records\RecordsManager $records
   *   The records manager.
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The queue manager.
   */
  public function __construct(RecordsManager $records, QueueManager $queue) {
    $this->records = $records;
    $this->queue = $queue;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_records.manager'), $container->get('ruby_queue.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_records_order';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Patient $ruby_patient = NULL): array {
    $form_state->set('patient_id', $ruby_patient?->id());
    $form['#attached']['library'][] = 'ruby_records/records';
    $form['who'] = [
      '#markup' => '<p class="rr-who">' . $this->t('Order for <strong>@name</strong>', ['@name' => $ruby_patient?->label()]) . '</p>',
    ];
    $form['kind'] = [
      '#type' => 'radios',
      '#title' => $this->t('Kind'),
      '#options' => ['lab' => $this->t('Lab tests'), 'xray' => $this->t('X-ray or imaging')],
      '#default_value' => 'lab',
      '#required' => TRUE,
    ];
    foreach (['lab', 'xray'] as $kind) {
      $tests = $this->records->commonTests($kind);
      $form['common_' . $kind] = [
        '#type' => 'checkboxes',
        '#title' => $kind === 'lab' ? $this->t('Common lab tests') : $this->t('Common X-ray and imaging tests'),
        '#options' => array_combine($tests, $tests),
        '#states' => ['visible' => [':input[name="kind"]' => ['value' => $kind]]],
      ];
    }
    $form['other'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Other tests'),
      '#description' => $this->t('One per line.'),
      '#rows' => 3,
    ];
    $form['instructions'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Instructions for the lab and the patient'),
      '#description' => $this->t('For example "Fasting 10 to 12 hours". The lab sees this, so no clinical notes.'),
      '#rows' => 2,
      '#maxlength' => 500,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Create order')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!$this->tests($form_state)) {
      $form_state->setErrorByName('other', $this->t('Choose or type at least one test.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $patient = $this->records->storage('ruby_patient')->load($form_state->get('patient_id'));
    if (!$patient instanceof Patient) {
      return;
    }
    $order = $this->records->createOrder(
      $patient,
      (string) $form_state->getValue('kind'),
      $this->tests($form_state),
      (string) $form_state->getValue('instructions'),
      $this->queue->activeVisitToday($patient),
    );
    $this->messenger()->addStatus($this->t('Order @ref created. Ask the patient where they would like the tests done.', ['@ref' => $order->label()]));
    $form_state->setRedirect('ruby_records.order', ['ruby_lab_order' => $order->id()]);
  }

  /**
   * The chosen and typed tests for the chosen kind.
   *
   * @return string[]
   *   Test names.
   */
  private function tests(FormStateInterface $form_state): array {
    $kind = $form_state->getValue('kind') === 'xray' ? 'xray' : 'lab';
    $chosen = array_values(array_filter((array) $form_state->getValue('common_' . $kind)));
    $typed = preg_split('/\R/', (string) $form_state->getValue('other')) ?: [];
    return array_values(array_unique(array_filter(array_map('trim', array_merge($chosen, $typed)))));
  }

}
