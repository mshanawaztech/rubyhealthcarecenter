<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Submits a missed-punch correction request for manager review.
 */
final class AttendanceCorrectionForm extends FormBase {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('date.formatter'),
      $container->get('datetime.time'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_queue_attendance_correction';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['attendance_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Clinic date'),
      '#required' => TRUE,
    ];
    $form['check_in'] = [
      '#type' => 'time',
      '#title' => $this->t('Missed check-in time'),
    ];
    $form['check_out'] = [
      '#type' => 'time',
      '#title' => $this->t('Missed check-out time'),
    ];
    $form['reason'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Reason for correction'),
      '#required' => TRUE,
      '#maxlength' => 1000,
      '#description' => $this->t('Do not include patient details. A manager will review this request.'),
    ];
    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Submit correction request'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $date = (string) $form_state->getValue('attendance_date');
    $today = $this->dateFormatter->format($this->time->getRequestTime(), 'custom', 'Y-m-d', QueueManager::TIMEZONE);
    if ($date >= $today) {
      $form_state->setErrorByName('attendance_date', $this->t('Missed-punch corrections must be for a previous clinic date.'));
    }
    $check_in = (string) $form_state->getValue('check_in');
    $check_out = (string) $form_state->getValue('check_out');
    if (trim((string) $form_state->getValue('reason')) === '') {
      $form_state->setErrorByName('reason', $this->t('Enter a reason for the correction request.'));
    }
    if ($check_in === '' && $check_out === '') {
      $form_state->setErrorByName('check_in', $this->t('Enter at least one missed punch time.'));
    }
    if ($check_in !== '' && $check_out !== '' && $check_out <= $check_in) {
      $form_state->setErrorByName('check_out', $this->t('Check-out must be later than check-in.'));
    }
    if ($check_in === '' && $check_out !== '') {
      $attendance_ids = $this->entityTypeManager->getStorage('ruby_staff_attendance')->getQuery()
        ->accessCheck(FALSE)
        ->condition('staff', $this->currentUser()->id())
        ->condition('attendance_date', $date)
        ->range(0, 1)
        ->execute();
      $attendance = $attendance_ids
        ? $this->entityTypeManager->getStorage('ruby_staff_attendance')->load(reset($attendance_ids))
        : NULL;
      if (!$attendance || !$attendance->get('check_in')->value) {
        $form_state->setErrorByName('check_out', $this->t('A check-in must exist before requesting a check-out correction.'));
      }
    }
    $existing = $this->entityTypeManager->getStorage('ruby_attendance_correction')->getQuery()
      ->accessCheck(FALSE)
      ->condition('staff', $this->currentUser()->id())
      ->condition('attendance_date', $date)
      ->condition('status', 'pending')
      ->range(0, 1)
      ->execute();
    if ($existing) {
      $form_state->setErrorByName('attendance_date', $this->t('A correction for this date is already awaiting review.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->entityTypeManager->getStorage('ruby_attendance_correction')->create([
      'staff' => $this->currentUser()->id(),
      'attendance_date' => $form_state->getValue('attendance_date'),
      'requested_check_in' => $form_state->getValue('check_in') ?: NULL,
      'requested_check_out' => $form_state->getValue('check_out') ?: NULL,
      'reason' => trim((string) $form_state->getValue('reason')),
      'status' => 'pending',
    ])->save();
    $this->messenger()->addStatus($this->t('Your correction request was submitted for manager review.'));
    $form_state->setRedirect('<front>');
  }

}
