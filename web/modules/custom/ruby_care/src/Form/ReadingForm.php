<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_care\Entity\Reading;
use Drupal\ruby_queue\Entity\Patient;

/**
 * Adds a sugar or HbA1c result to a patient's chart.
 */
final class ReadingForm extends CareFormBase {

  /**
   * Sensible limits per kind, to catch typing mistakes.
   */
  private const LIMITS = [
    'fbs' => [20, 700],
    'ppbs' => [20, 900],
    'rbs' => [20, 900],
    'hba1c' => [3, 20],
  ];

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_care_reading';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Patient $patient = NULL): array {
    $form_state->set('patient', $patient?->id());
    $form['#attributes']['class'][] = 'container-inline';
    $form['kind'] = [
      '#type' => 'select',
      '#title' => $this->t('Reading'),
      '#options' => Reading::KINDS,
      '#required' => TRUE,
    ];
    $form['value'] = [
      '#type' => 'number',
      '#title' => $this->t('Value'),
      '#step' => '0.1',
      '#min' => 0,
      '#size' => 6,
      '#required' => TRUE,
    ];
    $form['taken_on'] = [
      '#type' => 'date',
      '#title' => $this->t('Date'),
      '#default_value' => date('Y-m-d'),
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Add reading')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $kind = (string) $form_state->getValue('kind');
    $value = (float) $form_state->getValue('value');
    [$min, $max] = self::LIMITS[$kind] ?? [0, 0];
    if ($value < $min || $value > $max) {
      $form_state->setErrorByName('value', $this->t('That value looks wrong for this reading (expected @min to @max).', [
        '@min' => $min,
        '@max' => $max,
      ]));
    }
    $date = (string) $form_state->getValue('taken_on');
    if (!self::isDate($date) || $date > date('Y-m-d')) {
      $form_state->setErrorByName('taken_on', $this->t('Enter the date the reading was taken, not a future date.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    Reading::create([
      'patient' => $form_state->get('patient'),
      'kind' => $form_state->getValue('kind'),
      'value' => $form_state->getValue('value'),
      'taken_on' => $form_state->getValue('taken_on'),
      'entered_by' => $this->currentUser()->id(),
    ])->save();
    $this->messenger()->addStatus($this->t('Reading added.'));
  }

}
