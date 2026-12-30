<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Adds a clinic-wide holiday.
 */
final class ClinicHolidayForm extends FormBase {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('entity_type.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_queue_clinic_holiday';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['holiday_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Holiday date'),
      '#required' => TRUE,
    ];
    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#maxlength' => 120,
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add holiday'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $ids = $this->entityTypeManager->getStorage('ruby_clinic_holiday')->getQuery()
      ->accessCheck(FALSE)
      ->condition('holiday_date', $form_state->getValue('holiday_date'))
      ->range(0, 1)
      ->execute();
    if ($ids) {
      $form_state->setErrorByName('holiday_date', $this->t('A holiday is already recorded for this date.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $holiday = $this->entityTypeManager->getStorage('ruby_clinic_holiday')->create([
      'holiday_date' => $form_state->getValue('holiday_date'),
      'label' => trim((string) $form_state->getValue('label')),
      'created_by' => $this->currentUser()->id(),
    ]);
    $holiday->save();
    $this->messenger()->addStatus($this->t('Clinic holiday added. All shifts will show as closed on that date.'));
    $form_state->setRedirect('ruby_queue.clinic_holidays');
  }

}
