<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_care\Entity\Vaccination;
use Drupal\ruby_care\VaccineSchedule;
use Drupal\ruby_queue\Entity\Patient;

/**
 * Records a dose given.
 */
final class VaccinationForm extends CareFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_care_vaccination';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Patient $patient = NULL): array {
    $form_state->set('patient', $patient?->id());
    $options = [];
    $first = NULL;
    foreach ($patient ? $this->care->schedule($patient) : [] as $row) {
      if ($row['status'] === 'given') {
        continue;
      }
      $options[$row['key']] = $row['label'];
      if ($first === NULL && $row['status'] !== 'upcoming') {
        $first = $row['key'];
      }
    }
    if (!$options) {
      return [];
    }
    $form['#attributes']['class'][] = 'container-inline';
    $form['dose'] = [
      '#type' => 'select',
      '#title' => $this->t('Dose given'),
      '#options' => $options,
      '#default_value' => $first,
      '#required' => TRUE,
    ];
    $form['given_on'] = [
      '#type' => 'date',
      '#title' => $this->t('On'),
      '#default_value' => date('Y-m-d'),
      '#required' => TRUE,
    ];
    $form['batch'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Brand and batch'),
      '#size' => 20,
      '#maxlength' => 80,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Record dose')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!isset(VaccineSchedule::DOSES[(string) $form_state->getValue('dose')])) {
      $form_state->setErrorByName('dose', $this->t('Choose a dose from the list.'));
    }
    $date = (string) $form_state->getValue('given_on');
    if (!self::isDate($date) || $date > date('Y-m-d')) {
      $form_state->setErrorByName('given_on', $this->t('Enter the date the dose was given, not a future date.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    Vaccination::create([
      'patient' => $form_state->get('patient'),
      'dose' => $form_state->getValue('dose'),
      'given_on' => $form_state->getValue('given_on'),
      'batch' => $form_state->getValue('batch'),
      'given_by' => $this->currentUser()->id(),
    ])->save();
    $this->messenger()->addStatus($this->t('Dose recorded.'));
  }

}
