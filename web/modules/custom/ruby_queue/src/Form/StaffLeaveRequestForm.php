<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_queue\Entity\StaffLeaveRequest;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Allows staff to submit a private leave request for review.
 */
final class StaffLeaveRequestForm extends FormBase {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TimeInterface $time,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('datetime.time'),
      $container->get('date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_queue_staff_leave_request';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['start_date'] = [
      '#type' => 'date',
      '#title' => $this->t('First day of leave'),
      '#required' => TRUE,
    ];
    $form['end_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Last day of leave'),
      '#required' => TRUE,
    ];
    $form['reason'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Reason for the request'),
      '#required' => TRUE,
      '#maxlength' => 1000,
      '#rows' => 4,
      '#description' => $this->t('Visible only to staff who manage leave. Do not include patient details.'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Submit leave request'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $start = (string) $form_state->getValue('start_date');
    $end = (string) $form_state->getValue('end_date');
    $today = $this->dateFormatter->format($this->time->getRequestTime(), 'custom', 'Y-m-d', QueueManager::TIMEZONE);
    if ($start < $today) {
      $form_state->setErrorByName('start_date', $this->t('Leave requests cannot start in the past.'));
    }
    if ($end < $start) {
      $form_state->setErrorByName('end_date', $this->t('The last day must be on or after the first day.'));
    }

    $matches = $this->entityTypeManager->getStorage('ruby_staff_leave')->getQuery()
      ->accessCheck(FALSE)
      ->condition('staff', $this->currentUser()->id())
      ->condition('status', ['pending', 'approved'], 'IN')
      ->condition('start_date', $end, '<=')
      ->condition('end_date', $start, '>=')
      ->range(0, 1)
      ->execute();
    if ($matches) {
      $form_state->setErrorByName('start_date', $this->t('You already have a pending or approved leave request that overlaps these dates.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $request = $this->entityTypeManager->getStorage('ruby_staff_leave')->create([
      'staff' => $this->currentUser()->id(),
      'start_date' => $form_state->getValue('start_date'),
      'end_date' => $form_state->getValue('end_date'),
      'reason' => trim((string) $form_state->getValue('reason')),
      'status' => 'pending',
    ]);
    if (!$request instanceof StaffLeaveRequest) {
      throw new \LogicException('The staff leave request entity could not be created.');
    }
    $request->save();
    $this->messenger()->addStatus($this->t('Your leave request was submitted for review.'));
    $form_state->setRedirect('<front>');
  }

}
