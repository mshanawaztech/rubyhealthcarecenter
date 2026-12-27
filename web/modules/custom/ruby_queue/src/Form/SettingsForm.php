<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Shift capacity and the staff idle sign-out.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_queue_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_queue.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['idle_logout_minutes'] = [
      '#type' => 'number',
      '#title' => $this->t('Sign staff out after this many minutes without activity'),
      '#description' => $this->t('0 turns it off. 15 is a sensible limit for a shared reception computer.'),
      '#min' => 0,
      '#max' => 240,
      '#config_target' => 'ruby_queue.settings:idle_logout_minutes',
    ];
    $form['patients_per_doctor_hour'] = [
      '#type' => 'number',
      '#title' => $this->t('Patients per doctor per hour'),
      '#min' => 1,
      '#max' => 30,
      '#config_target' => 'ruby_queue.settings:patients_per_doctor_hour',
    ];
    foreach (['morning' => $this->t('Morning OPD'), 'evening' => $this->t('Evening OPD')] as $shift => $title) {
      $form[$shift] = ['#type' => 'fieldset', '#title' => $title];
      $form[$shift][$shift . '_hours'] = [
        '#type' => 'number',
        '#title' => $this->t('Consulting hours'),
        '#min' => 0,
        '#max' => 12,
        '#step' => 0.5,
        '#config_target' => "ruby_queue.settings:shifts.$shift.hours",
      ];
      $form[$shift][$shift . '_doctors'] = [
        '#type' => 'number',
        '#title' => $this->t('Doctors on duty'),
        '#min' => 0,
        '#max' => 10,
        '#config_target' => "ruby_queue.settings:shifts.$shift.doctors",
      ];
    }
    $form['note'] = [
      '#markup' => '<p>' . $this->t('Each shift takes patients per doctor-hour × hours × doctors. After that, new patients are added as squeeze-ins at the end of the queue.') . '</p>',
    ];
    return parent::buildForm($form, $form_state);
  }

}
