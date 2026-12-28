<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Saves private consultation notes and a printable prescription.
 */
final class ConsultationForm extends FormBase {

  public function __construct(
    private readonly QueueManager $queue,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_queue.manager'),
      $container->get('entity_type.manager'),
    );
  }

  public function getFormId(): string {
    return 'ruby_queue_consultation';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?Visit $ruby_visit = NULL): array {
    if (!$ruby_visit instanceof Visit) {
      $form['#markup'] = $this->t('Visit not found.');
      return $form;
    }
    if (!$ruby_visit->access('update')) {
      throw new AccessDeniedHttpException();
    }
    $form_state->set('ruby_visit', $ruby_visit->id());
    $patient = $ruby_visit->patient();
    $form['patient'] = ['#markup' => '<h2>' . $this->t('@name — @token', [
      '@name' => $patient?->label() ?? '',
      '@token' => $ruby_visit->get('token')->value,
    ]) . '</h2>'];
    if ($ruby_visit->status() === 'called') {
      $form['start'] = [
        '#type' => 'submit',
        '#value' => $this->t('Start consultation'),
        '#button_type' => 'primary',
        '#submit' => ['::startConsultation'],
        '#limit_validation_errors' => [],
      ];
      return $form;
    }
    if ($ruby_visit->status() !== 'with_doctor') {
      $form['unavailable'] = [
        '#markup' => '<p>' . $this->t('This visit is not currently with the doctor. Return to the doctor desk and select an active visit.') . '</p>',
      ];
      return $form;
    }
    $form['doctor_notes'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Private consultation notes'),
      '#default_value' => (string) $ruby_visit->get('doctor_notes')->value,
      '#rows' => 6,
    ];
    $form['prescription'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Prescription'),
      '#description' => $this->t('Use generic medicine names and include dosage and duration.'),
      '#default_value' => (string) $ruby_visit->get('prescription')->value,
      '#rows' => 8,
      '#required' => TRUE,
    ];
    $form['follow_up_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Follow-up date'),
      '#default_value' => (string) $ruby_visit->get('follow_up_date')->value,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Complete consultation'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * Starts the consultation after an explicit staff action.
   */
  public function startConsultation(array &$form, FormStateInterface $form_state): void {
    $visit = $this->entityTypeManager->getStorage('ruby_visit')->load((int) $form_state->get('ruby_visit'));
    if (!$visit instanceof Visit || !$visit->access('update') || $visit->status() !== 'called') {
      $this->messenger()->addError($this->t('This visit is no longer ready to start.'));
      $form_state->setRedirect('ruby_queue.doctor');
      return;
    }
    $visit->set('consultation_started', \Drupal::time()->getRequestTime())
      ->set('treated_by', $this->currentUser()->id());
    if (!$this->queue->moveTo($visit, 'with_doctor')) {
      $this->messenger()->addError($this->t('The consultation could not be started. Refresh the doctor desk and try again.'));
      $form_state->setRedirect('ruby_queue.doctor');
      return;
    }
    $form_state->setRedirect('ruby_queue.doctor_complete', ['ruby_visit' => $visit->id()]);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $visit = $this->entityTypeManager->getStorage('ruby_visit')->load((int) $form_state->get('ruby_visit'));
    if (!$visit instanceof Visit || !$visit->access('update') || $visit->status() !== 'with_doctor') {
      $this->messenger()->addError($this->t('This visit is no longer in an active consultation.'));
      return;
    }
    $visit
      ->set('doctor_notes', $form_state->getValue('doctor_notes'))
      ->set('prescription', $form_state->getValue('prescription'))
      ->set('follow_up_date', $form_state->getValue('follow_up_date') ?: NULL)
      ->set('consultation_completed', \Drupal::time()->getRequestTime())
      ->set('treated_by', $this->currentUser()->id())
      ->save();
    if (!$this->queue->moveTo($visit, 'completed')) {
      $this->messenger()->addError($this->t('The notes were saved, but the visit status could not be completed. Refresh the doctor desk and reconcile this visit.'));
      return;
    }
    $this->messenger()->addStatus($this->t('@token consultation completed.', ['@token' => $visit->get('token')->value]));
    $form_state->setRedirect('ruby_queue.doctor');
  }
}
