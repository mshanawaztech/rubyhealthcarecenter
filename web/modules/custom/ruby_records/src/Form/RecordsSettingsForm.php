<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * The clinic's common tests and how long partner links work.
 */
final class RecordsSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_records_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_records.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('ruby_records.settings');
    $form['lab_tests'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Common lab tests'),
      '#description' => $this->t('One per line. Doctors tick these when ordering.'),
      '#rows' => 10,
      '#default_value' => implode("\n", (array) $config->get('lab_tests')),
    ];
    $form['xray_tests'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Common X-ray and imaging tests'),
      '#rows' => 6,
      '#default_value' => implode("\n", (array) $config->get('xray_tests')),
    ];
    $form['link_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Days a partner link works'),
      '#min' => 1,
      '#max' => 60,
      '#default_value' => $config->get('link_days') ?: 14,
      '#required' => TRUE,
    ];
    $form['request_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Days to reply to a patient data request'),
      '#min' => 1,
      '#max' => 90,
      '#default_value' => $config->get('request_days') ?: 30,
      '#required' => TRUE,
    ];
    $form['erase_grace_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Days an erasure can still be undone'),
      '#description' => $this->t('After this, the encrypted copy is destroyed and the erasure is final.'),
      '#min' => 1,
      '#max' => 90,
      '#default_value' => $config->get('erase_grace_days') ?: 30,
      '#required' => TRUE,
    ];
    $form['mail_from'] = [
      '#type' => 'email',
      '#title' => $this->t('Send order links from'),
      '#default_value' => $config->get('mail_from'),
      '#required' => TRUE,
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $lines = fn(string $key) => array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', (string) $form_state->getValue($key)) ?: []))));
    $this->config('ruby_records.settings')
      ->set('lab_tests', $lines('lab_tests'))
      ->set('xray_tests', $lines('xray_tests'))
      ->set('link_days', (int) $form_state->getValue('link_days'))
      ->set('request_days', (int) $form_state->getValue('request_days'))
      ->set('erase_grace_days', (int) $form_state->getValue('erase_grace_days'))
      ->set('mail_from', (string) $form_state->getValue('mail_from'))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
