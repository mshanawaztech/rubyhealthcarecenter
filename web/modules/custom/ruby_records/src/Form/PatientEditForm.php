<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * An administrator corrects a patient's details. Every change is logged.
 */
final class PatientEditForm extends FormBase {

  /**
   * The fields this form may change, with their labels for the log.
   */
  private const FIELDS = [
    'first_name' => 'first name',
    'last_name' => 'surname',
    'mobile' => 'mobile',
    'email' => 'email',
    'birth_year' => 'year of birth',
    'sex' => 'sex',
  ];

  /**
   * The records manager.
   *
   * @var \Drupal\ruby_records\RecordsManager
   */
  protected $records;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_records\RecordsManager $records
   *   The records manager.
   */
  public function __construct(RecordsManager $records) {
    $this->records = $records;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_records.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_records_patient_edit';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Patient $ruby_patient = NULL): array {
    $form_state->set('patient_id', $ruby_patient?->id());
    $value = fn(string $field) => $ruby_patient?->get($field)->value;
    $form['first_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('First name'),
      '#required' => TRUE,
      '#maxlength' => 60,
      '#default_value' => $value('first_name'),
    ];
    $form['last_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Surname'),
      '#maxlength' => 60,
      '#default_value' => $value('last_name'),
    ];
    $form['mobile'] = [
      '#type' => 'tel',
      '#title' => $this->t('Mobile number'),
      '#required' => TRUE,
      '#maxlength' => 15,
      '#default_value' => $value('mobile'),
    ];
    $form['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email (optional)'),
      '#default_value' => $value('email'),
    ];
    $form['birth_year'] = [
      '#type' => 'number',
      '#title' => $this->t('Year of birth'),
      '#min' => 1900,
      '#max' => (int) date('Y'),
      '#default_value' => $value('birth_year'),
    ];
    $form['sex'] = [
      '#type' => 'select',
      '#title' => $this->t('Sex'),
      '#options' => ['f' => $this->t('Female'), 'm' => $this->t('Male'), 'o' => $this->t('Other')],
      '#empty_option' => $this->t('- Not given -'),
      '#default_value' => $value('sex'),
    ];
    $form['note'] = [
      '#markup' => '<p>' . $this->t('Change only what the patient asked to correct. Every change is recorded in the records access log with your name.') . '</p>',
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save changes')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $mobile = Patient::normaliseMobile((string) $form_state->getValue('mobile'));
    if (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
      $form_state->setErrorByName('mobile', $this->t('Enter a valid 10-digit Indian mobile number.'));
    }
    $form_state->setValue('mobile', $mobile);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $patient = $this->records->storage('ruby_patient')->load($form_state->get('patient_id'));
    if (!$patient instanceof Patient) {
      return;
    }
    $changed = [];
    foreach (self::FIELDS as $field => $label) {
      $new = trim((string) $form_state->getValue($field));
      $old = trim((string) $patient->get($field)->value);
      if ($new !== $old) {
        $patient->set($field, $new === '' ? NULL : $new);
        $changed[] = $label;
      }
    }
    if (!$changed) {
      $this->messenger()->addStatus($this->t('Nothing was changed.'));
    }
    else {
      $patient->save();
      // Which fields changed, not the values: the log is read by auditors.
      $this->records->log($patient, 'patient details edited', 'Changed: ' . implode(', ', $changed));
      $this->messenger()->addStatus($this->t('Saved. Changed: @fields.', ['@fields' => implode(', ', $changed)]));
    }
    $form_state->setRedirect('ruby_records.patient', ['ruby_patient' => $patient->id()]);
  }

}
