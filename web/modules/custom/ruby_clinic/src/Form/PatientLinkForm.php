<?php

declare(strict_types=1);

namespace Drupal\ruby_clinic\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_clinic\ClinicalRecords;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The patient's own prescription page, opened with the code from the slip.
 *
 * Nothing about the prescription is shown until the right code is entered.
 * Wrong codes are limited per link and address; the page is never cached
 * or indexed, and each opening is recorded in the clinic's audit log.
 */
final class PatientLinkForm extends FormBase {

  /**
   * The clinical records service.
   *
   * @var \Drupal\ruby_clinic\ClinicalRecords
   */
  protected $records;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_clinic\ClinicalRecords $records
   *   The clinical records service.
   */
  public function __construct(ClinicalRecords $records) {
    $this->records = $records;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_clinic.records'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_clinic_patient_link';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $token = ''): array {
    $form['#cache']['max-age'] = 0;
    $form['#attached']['html_head'][] = [
      ['#tag' => 'meta', '#attributes' => ['name' => 'robots', 'content' => 'noindex, nofollow']],
      'ruby_clinic_noindex',
    ];
    $form_state->set('token', $token);
    $consultation = $this->records->findByToken($token);
    if (!$consultation) {
      $form['gone'] = [
        '#markup' => '<p>' . $this->t('This prescription link is not valid or has expired. Please contact Ruby Health Care Center for a copy.') . '</p>',
      ];
      return $form;
    }
    if ($form_state->get('unlocked')) {
      $patient = $consultation->patient();
      $form['who'] = [
        '#markup' => '<p><strong>' . $this->t('Prescription for @name', ['@name' => $patient?->label() ?? '']) . '</strong></p>',
      ];
      $form['rx'] = ['#markup' => $this->records->prescriptionBody($consultation)];
      $form['print'] = [
        '#markup' => '<p><small>' . $this->t("To keep a copy, use your browser's Print or Save as PDF. Show this to the pharmacist with the printed slip.") . '</small></p>',
      ];
      return $form;
    }
    $form['intro'] = [
      '#markup' => '<p>' . $this->t('Enter the 6-digit code printed on your prescription slip.') . '</p>',
    ];
    $form['code'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Code'),
      '#size' => 8,
      '#maxlength' => 7,
      '#required' => TRUE,
      '#attributes' => ['inputmode' => 'numeric', 'autocomplete' => 'one-time-code'],
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Show my prescription'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $consultation = $this->records->findByToken((string) $form_state->get('token'));
    if (!$consultation) {
      return;
    }
    $ip = (string) $this->getRequest()->getClientIp();
    if (!$this->records->linkAttemptAllowed($consultation, $ip)) {
      $form_state->setErrorByName('code', $this->t('Too many wrong codes. Please try again in an hour, or contact the clinic.'));
      return;
    }
    if (!$this->records->checkLinkCode($consultation, (string) $form_state->getValue('code'), $ip)) {
      $form_state->setErrorByName('code', $this->t('That code does not match. Check the 6 digits on your slip.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $consultation = $this->records->findByToken((string) $form_state->get('token'));
    if ($consultation) {
      $this->records->logView($consultation, 'patient opened their link');
      $form_state->set('unlocked', TRUE);
      $form_state->setRebuild();
    }
  }

}
