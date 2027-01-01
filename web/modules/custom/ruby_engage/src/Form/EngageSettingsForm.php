<?php

declare(strict_types=1);

namespace Drupal\ruby_engage\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Reminders, feedback emails and the Google review link.
 */
final class EngageSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_engage_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_engage.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('ruby_engage.settings');
    $form['reminders'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Email reminders'),
      '#description' => $this->t('The evening before a booking, and two days before a follow-up the doctor set (if the patient has not booked). Only to patients who gave an email; no medical details.'),
      '#default_value' => $config->get('reminders'),
    ];
    $form['reminder_after'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Send reminders after (clinic time)'),
      '#size' => 6,
      '#maxlength' => 5,
      '#default_value' => $config->get('reminder_after') ?: '18:00',
    ];
    $form['feedback'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('After-visit email'),
      '#description' => $this->t('One email per visit that evening: a private rating for the clinic, and the Google review link below if set. Everyone gets the same email.'),
      '#default_value' => $config->get('feedback'),
    ];
    $form['feedback_after'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Send after-visit emails after (clinic time)'),
      '#size' => 6,
      '#maxlength' => 5,
      '#default_value' => $config->get('feedback_after') ?: '21:45',
    ];
    $form['google_review_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Google review link'),
      '#description' => $this->t('From the Google Business Profile: "Ask for reviews" gives a link such as https://g.page/r/.../review. Leave empty until the profile is live.'),
      '#default_value' => $config->get('google_review_url'),
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach (['reminder_after', 'feedback_after'] as $key) {
      if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $form_state->getValue($key))) {
        $form_state->setErrorByName($key, $this->t('Use a 24-hour time such as 18:00.'));
      }
    }
    $url = trim((string) $form_state->getValue('google_review_url'));
    if ($url !== '' && !str_starts_with($url, 'https://')) {
      $form_state->setErrorByName('google_review_url', $this->t('The link must start with https://'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('ruby_engage.settings')
      ->set('reminders', (bool) $form_state->getValue('reminders'))
      ->set('reminder_after', (string) $form_state->getValue('reminder_after'))
      ->set('feedback', (bool) $form_state->getValue('feedback'))
      ->set('feedback_after', (string) $form_state->getValue('feedback_after'))
      ->set('google_review_url', trim((string) $form_state->getValue('google_review_url')))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
