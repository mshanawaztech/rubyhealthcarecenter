<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Hiring email addresses, CV keep period and the offer letter template.
 */
final class CareersSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_careers_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_careers.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('ruby_careers.settings');
    $form['mail_from'] = [
      '#type' => 'email',
      '#title' => $this->t('Send hiring emails from'),
      '#description' => $this->t('An alias of the clinic mailbox, such as accounts@.'),
      '#default_value' => $config->get('mail_from'),
      '#required' => TRUE,
    ];
    $form['notify_email'] = [
      '#type' => 'email',
      '#title' => $this->t('Tell this address about new applications and offer replies'),
      '#default_value' => $config->get('notify_email'),
    ];
    $form['cv_keep_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Delete CVs this many days after applying'),
      '#description' => $this->t('The application page and privacy notice promise 6 months (180 days).'),
      '#default_value' => $config->get('cv_keep_days'),
      '#min' => 30,
      '#max' => 365,
      '#required' => TRUE,
    ];
    $form['offer_template'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Offer letter template'),
      '#description' => $this->t('Placeholders: [name] [position] [start_date] [pay] [hours] [probation] [notice] [respond_by] [extra_terms] [date]. Have the wording reviewed by your lawyer before the first offer.'),
      '#default_value' => $config->get('offer_template'),
      '#rows' => 22,
      '#required' => TRUE,
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('ruby_careers.settings')
      ->set('mail_from', trim((string) $form_state->getValue('mail_from')))
      ->set('notify_email', trim((string) $form_state->getValue('notify_email')))
      ->set('cv_keep_days', (int) $form_state->getValue('cv_keep_days'))
      ->set('offer_template', (string) $form_state->getValue('offer_template'))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
