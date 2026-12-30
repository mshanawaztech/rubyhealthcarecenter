<?php

declare(strict_types=1);

namespace Drupal\ruby_clinic\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;

/**
 * The clinic medicine list and prescription print settings.
 */
final class ClinicSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_clinic_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_clinic.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['medicines'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Clinic medicine list'),
      '#description' => $this->t('One medicine per line: <code>name | usual dose | when | days</code>. For example <code>Paracetamol 650 mg tablet | 1-1-1 | After food | 3</code>. Doctors pick from this list and can still type any other medicine. Only the name is required.'),
      '#rows' => 15,
      '#config_target' => new ConfigTarget(
        'ruby_clinic.settings',
        'medicines',
        [self::class, 'linesFromConfig'],
        [self::class, 'linesToConfig'],
      ),
    ];
    $form['paper_size'] = [
      '#type' => 'radios',
      '#title' => $this->t('Prescription paper'),
      '#options' => ['A5' => $this->t('A5 (half sheet)'), 'A4' => $this->t('A4')],
      '#config_target' => 'ruby_clinic.settings:paper_size',
    ];
    $form['footer'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Line at the bottom of every prescription'),
      '#maxlength' => 200,
      '#config_target' => 'ruby_clinic.settings:footer',
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * Shows the stored list as lines in the textarea.
   */
  public static function linesFromConfig(?array $lines): string {
    return implode("\n", $lines ?? []);
  }

  /**
   * Stores the textarea's non-empty lines, trimmed and without duplicates.
   */
  public static function linesToConfig(string $text): array {
    $lines = array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), 'strlen');
    return array_values(array_unique($lines));
  }

}
