<?php

namespace Drupal\ruby_site\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Lets clinic staff edit the contact details shown across the website.
 */
class ClinicDetailsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'ruby_site_clinic_details';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['ruby_site.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('ruby_site.settings');
    $form['intro'] = [
      '#markup' => '<p>' . $this->t('These details appear in the website footer, on the home and contact pages, and in the information Google reads about the clinic.') . '</p>',
    ];
    $form['phone'] = [
      '#type' => 'tel',
      '#title' => $this->t('Clinic phone'),
      '#description' => $this->t('As people should dial it, for example +91 40 1234 5678.'),
      '#default_value' => $config->get('phone'),
    ];
    $form['whatsapp'] = [
      '#type' => 'tel',
      '#title' => $this->t('WhatsApp number'),
      '#description' => $this->t('Include the country code, for example +91 98765 43210. Leave empty to hide the WhatsApp button.'),
      '#default_value' => $config->get('whatsapp'),
    ];
    $form['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email'),
      '#default_value' => $config->get('email'),
    ];
    $form['address'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Address'),
      '#rows' => 2,
      '#required' => TRUE,
      '#default_value' => $config->get('address'),
    ];
    $form['opening_hours'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Opening hours'),
      '#description' => $this->t('One line per shift, for example "Morning OPD: 9:00 AM – 1:00 PM". Leave empty until the hours are final.'),
      '#rows' => 3,
      '#default_value' => $config->get('opening_hours'),
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    foreach (['phone', 'whatsapp'] as $key) {
      $value = trim((string) $form_state->getValue($key));
      if ($value !== '' && !preg_match('/^\+?[0-9][0-9 \-]{7,18}$/', $value)) {
        $form_state->setErrorByName($key, $this->t('Enter a phone number using digits, spaces and an optional leading +.'));
      }
    }
    parent::validateForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $config = $this->config('ruby_site.settings');
    foreach (['phone', 'whatsapp', 'email', 'address', 'opening_hours'] as $key) {
      $config->set($key, trim((string) $form_state->getValue($key)));
    }
    $config->save();
    parent::submitForm($form, $form_state);
  }

}
