<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_care\Entity\VaccineCard;
use Drupal\ruby_care\VaccineSchedule;
use Drupal\ruby_queue\Entity\Patient;

/**
 * Starts or changes a child's vaccination card.
 */
final class VaccineCardForm extends CareFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_care_vaccine_card';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Patient $patient = NULL): array {
    $card = $patient ? $this->care->card($patient) : NULL;
    $form_state->set('patient', $patient?->id());
    $form['birth_date'] = [
      '#type' => 'date',
      '#title' => $this->t("Child's date of birth"),
      '#default_value' => $card?->get('birth_date')->value,
      '#required' => TRUE,
    ];
    $form['reminders'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Email the parent 3 days before each dose is due'),
      '#description' => $patient && !$patient->get('email')->value
        ? $this->t('No email on file for this patient: add one at reception to send reminders.')
        : $this->t('The email names no vaccine, only the date.'),
      '#default_value' => $card ? (bool) $card->get('reminders')->value : TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $card ? $this->t('Save') : $this->t('Start the vaccination card'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $date = (string) $form_state->getValue('birth_date');
    $oldest = (new \DateTimeImmutable())->modify('-' . VaccineSchedule::UP_TO_DAYS . ' day')->format('Y-m-d');
    if (!self::isDate($date) || $date > date('Y-m-d') || $date < $oldest) {
      $form_state->setErrorByName('birth_date', $this->t('Enter the date of birth of a child under 19.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $patient = $this->entityTypeManager->getStorage('ruby_patient')->load($form_state->get('patient'));
    $card = $patient instanceof Patient ? $this->care->card($patient) : NULL;
    $card ??= VaccineCard::create(['patient' => $form_state->get('patient')]);
    $card->set('birth_date', $form_state->getValue('birth_date'))
      ->set('reminders', $form_state->getValue('reminders'))
      ->set('changed_by', $this->currentUser()->id())
      ->save();
    $this->messenger()->addStatus($this->t('Vaccination card saved.'));
  }

}
