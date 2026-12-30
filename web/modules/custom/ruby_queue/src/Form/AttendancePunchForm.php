<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_queue\QueueManager;
use Drupal\ruby_queue\StaffAttendanceManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Records a staff check-in or check-out from the clinic QR code.
 */
final class AttendancePunchForm extends FormBase {

  public function __construct(
    private readonly StaffAttendanceManager $attendance,
    private readonly QueueManager $queue,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_queue.attendance_manager'),
      $container->get('ruby_queue.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_queue_attendance_punch';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $token = ''): array {
    if (!$this->attendance->isValidToken($token)) {
      throw new AccessDeniedHttpException('The clinic attendance QR code has expired.');
    }
    $form_state->set('attendance_token', $token);
    $record = $this->attendance->attendanceFor((int) $this->currentUser()->id(), $this->queue->today());
    if ($record && $record->get('check_out')->value) {
      $form['complete'] = ['#markup' => '<p>' . $this->t('Your attendance for today is complete.') . '</p>'];
      return $form;
    }
    $is_check_in = !$record || !$record->get('check_in')->value;
    $form['instruction'] = [
      '#markup' => '<p>' . ($is_check_in ? $this->t('You are about to check in.') : $this->t('You are about to check out.')) . '</p>',
    ];
    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $is_check_in ? $this->t('Check in') : $this->t('Check out'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    try {
      $action = $this->attendance->punch((string) $form_state->get('attendance_token'));
    }
    catch (\RuntimeException $exception) {
      $this->messenger()->addError($exception->getMessage());
      return;
    }
    $this->messenger()->addStatus($action === 'check_in'
      ? $this->t('You are checked in.')
      : $this->t('You are checked out.'));
    $form_state->setRedirect('<front>');
  }

}
