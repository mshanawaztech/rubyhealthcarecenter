<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_care\Entity\CarePlan;
use Drupal\ruby_queue\Entity\Patient;

/**
 * Sets a patient's regular check-up plan and its recall interval.
 */
final class CarePlanForm extends CareFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_care_plan';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Patient $patient = NULL): array {
    $plan = $patient ? $this->care->plan($patient) : NULL;
    $form_state->set('patient', $patient?->id());
    $form['diabetes'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Diabetes follow-up (HbA1c recall)'),
      '#default_value' => (bool) $plan?->get('diabetes')->value,
    ];
    $form['bp'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Blood pressure follow-up'),
      '#default_value' => (bool) $plan?->get('bp')->value,
    ];
    $form['every_months'] = [
      '#type' => 'select',
      '#title' => $this->t('Check-up every'),
      '#options' => [
        1 => $this->t('1 month'),
        2 => $this->t('2 months'),
        3 => $this->t('3 months'),
        4 => $this->t('4 months'),
        6 => $this->t('6 months'),
        12 => $this->t('12 months'),
      ],
      '#default_value' => (int) ($plan?->get('every_months')->value ?? 3),
    ];
    $form['next_check'] = [
      '#type' => 'date',
      '#title' => $this->t('Next check-up'),
      '#default_value' => $plan?->get('next_check')->value ?? (new \DateTimeImmutable())->modify('+3 month')->format('Y-m-d'),
      '#description' => $this->t('Moves on by itself each time the patient is seen. The patient gets a reminder email 3 days before, if they gave an email.'),
    ];
    $form['active'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Plan on (untick to stop reminders)'),
      '#default_value' => $plan ? (bool) $plan->get('active')->value : TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save plan')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!self::isDate((string) $form_state->getValue('next_check'))) {
      $form_state->setErrorByName('next_check', $this->t('Enter the next check-up date.'));
    }
    if (!$form_state->getValue('diabetes') && !$form_state->getValue('bp') && $form_state->getValue('active')) {
      $form_state->setErrorByName('diabetes', $this->t('Tick diabetes, blood pressure or both, or untick "Plan on".'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $patient = $this->entityTypeManager->getStorage('ruby_patient')->load($form_state->get('patient'));
    $plan = $patient instanceof Patient ? $this->care->plan($patient) : NULL;
    $plan ??= CarePlan::create(['patient' => $form_state->get('patient')]);
    foreach (['diabetes', 'bp', 'every_months', 'next_check', 'active'] as $key) {
      $plan->set($key, $form_state->getValue($key));
    }
    $plan->set('changed_by', $this->currentUser()->id())->save();
    $this->messenger()->addStatus($this->t('Check-up plan saved.'));
  }

}
