<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Finds a returning patient (or registers a new one) and adds them to today.
 */
final class WalkInForm extends FormBase {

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
    return 'ruby_queue_walkin';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attached']['library'][] = 'ruby_queue/reception';
    $form['find'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('1. Returning patient?'),
    ];
    $form['find']['search'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Mobile number or name'),
      '#description' => $this->t('Search first, so a returning patient keeps one record.'),
      '#maxlength' => 60,
      '#attributes' => ['autocomplete' => 'off'],
    ];
    $form['find']['find_button'] = [
      '#type' => 'submit',
      '#value' => $this->t('Find'),
      '#submit' => ['::find'],
      '#limit_validation_errors' => [['search']],
    ];

    $options = ['new' => $this->t('New patient (fill in below)')];
    foreach ($form_state->get('matches') ?? [] as $id => $label) {
      $options[$id] = $label;
    }
    $form['patient_choice'] = [
      '#type' => 'radios',
      '#title' => $this->t('2. Patient'),
      '#options' => $options,
      '#default_value' => count($options) > 1 ? array_key_last($options) : 'new',
      '#access' => count($options) > 1,
    ];

    $new_visible = ['visible' => [':input[name="patient_choice"]' => ['value' => 'new']]];
    $form['new'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('New patient'),
      '#states' => count($options) > 1 ? $new_visible : [],
    ];
    $form['new']['first_name'] = ['#type' => 'textfield', '#title' => $this->t('First name'), '#maxlength' => 60];
    $form['new']['last_name'] = ['#type' => 'textfield', '#title' => $this->t('Surname'), '#maxlength' => 60];
    $form['new']['mobile'] = [
      '#type' => 'tel',
      '#title' => $this->t('Mobile number'),
      '#description' => $this->t('10 digits, for example 98765 43210.'),
      '#default_value' => $form_state->get('search_mobile') ?? '',
    ];
    $form['new']['age'] = [
      '#type' => 'number',
      '#title' => $this->t('Age (years)'),
      '#min' => 0,
      '#max' => 120,
    ];
    $form['new']['sex'] = [
      '#type' => 'radios',
      '#title' => $this->t('Sex'),
      '#options' => ['f' => $this->t('Female'), 'm' => $this->t('Male'), 'o' => $this->t('Other')],
    ];

    $form['visit'] = ['#type' => 'fieldset', '#title' => $this->t('3. Visit')];
    $form['visit']['shift'] = [
      '#type' => 'select',
      '#title' => $this->t('Shift'),
      '#options' => ['morning' => $this->t('Morning OPD'), 'evening' => $this->t('Evening OPD')],
      '#default_value' => $this->queue->currentShift(),
    ];
    $form['visit']['visit_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Visit type'),
      '#options' => [
        'general' => $this->t('General medicine'),
        'pediatric' => $this->t('Pediatric consultation'),
        'chronic' => $this->t('Diabetes or BP follow-up'),
        'checkup' => $this->t('Health check-up'),
        'procedure' => $this->t('Minor procedure'),
        'follow_up' => $this->t('Follow-up'),
      ],
    ];
    $form['visit']['source'] = [
      '#type' => 'radios',
      '#title' => $this->t('Came through'),
      '#options' => ['walk_in' => $this->t('Walk-in'), 'phone' => $this->t('Phone booking')],
      '#default_value' => 'walk_in',
    ];
    $form['visit']['squeeze_in'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Squeeze-in: the hour is already full'),
      '#description' => $this->t('The patient goes to the end of the queue. Recorded under your name.'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add to queue'),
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
   * Submit handler for "Find": lists matching patients.
   */
  public function find(array &$form, FormStateInterface $form_state): void {
    $search = (string) $form_state->getValue('search');
    $matches = [];
    foreach ($this->queue->findPatients($search) as $patient) {
      $age = $patient->get('birth_year')->value ? ' · ' . ((int) date('Y') - (int) $patient->get('birth_year')->value) . ' y' : '';
      $matches[$patient->id()] = $patient->label() . ' · ' . $patient->maskedMobile() . $age;
    }
    $form_state->set('matches', $matches);
    if (!$matches) {
      $this->messenger()->addStatus($this->t('No patient found. Register them below.'));
      $digits = Patient::normaliseMobile($search);
      if (strlen($digits) === 10) {
        $form_state->set('search_mobile', $digits);
      }
    }
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (($form_state->getTriggeringElement()['#submit'] ?? NULL) === ['::find']) {
      return;
    }
    if ((string) ($form_state->getValue('patient_choice') ?? 'new') !== 'new') {
      return;
    }
    if (trim((string) $form_state->getValue('first_name')) === '') {
      $form_state->setErrorByName('first_name', $this->t("Enter the patient's first name."));
    }
    $mobile = Patient::normaliseMobile((string) $form_state->getValue('mobile'));
    if (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
      $form_state->setErrorByName('mobile', $this->t('Enter a valid 10-digit Indian mobile number.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $choice = (string) ($form_state->getValue('patient_choice') ?? 'new');
    $storage = $this->entityTypeManager->getStorage('ruby_patient');
    if ($choice !== 'new' && ($patient = $storage->load($choice)) instanceof Patient) {
      // Returning patient: nothing to change on their record.
    }
    else {
      $age = $form_state->getValue('age');
      $patient = $storage->create([
        'first_name' => trim((string) $form_state->getValue('first_name')),
        'last_name' => trim((string) $form_state->getValue('last_name')),
        'mobile' => Patient::normaliseMobile((string) $form_state->getValue('mobile')),
        'birth_year' => $age === '' || $age === NULL ? NULL : (int) date('Y') - (int) $age,
        'sex' => $form_state->getValue('sex') ?: NULL,
      ]);
    }
    try {
      $visit = $this->queue->addToQueue($patient, [
        'shift' => $form_state->getValue('shift'),
        'visit_type' => $form_state->getValue('visit_type'),
        'source' => $form_state->getValue('source'),
        'squeeze_in' => (bool) $form_state->getValue('squeeze_in'),
      ]);
      $this->messenger()->addStatus($this->t('@name added to the queue with token <strong>@token</strong>.', [
        '@name' => $patient->label(),
        '@token' => $visit->get('token')->value,
      ]));
      $form_state->setRedirect('ruby_queue.reception');
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
      $form_state->setRebuild();
    }
  }

}
