<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\ruby_careers\Entity\JobPost;
use Drupal\ruby_careers\HiringManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The public application form on a job page.
 */
final class ApplyForm extends FormBase {

  /**
   * The hiring manager.
   *
   * @var \Drupal\ruby_careers\HiringManager
   */
  protected $hiring;

  /**
   * Honeypot, when the module is on.
   *
   * @var object|null
   */
  protected $honeypot;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_careers\HiringManager $hiring
   *   The hiring manager.
   * @param object|null $honeypot
   *   The honeypot service, if available.
   */
  public function __construct(HiringManager $hiring, ?object $honeypot) {
    $this->hiring = $hiring;
    $this->honeypot = $honeypot;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_careers.hiring'),
      $container->has('honeypot') ? $container->get('honeypot') : NULL,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_careers_apply';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?JobPost $job = NULL): array {
    $form_state->set('job_id', $job?->id());
    $form['first_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('First name'),
      '#maxlength' => 60,
      '#required' => TRUE,
    ];
    $form['last_name'] = ['#type' => 'textfield', '#title' => $this->t('Surname'), '#maxlength' => 60];
    $form['mobile'] = [
      '#type' => 'tel',
      '#title' => $this->t('Mobile number'),
      '#maxlength' => 16,
      '#required' => TRUE,
    ];
    $form['email'] = ['#type' => 'email', '#title' => $this->t('Email'), '#required' => TRUE];
    $form['qualifications'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Qualifications'),
      '#description' => $this->t('For example MBBS, MD (General Medicine) or GNM.'),
      '#maxlength' => 200,
      '#required' => TRUE,
    ];
    $clinical = in_array($job?->get('role_type')->value, ['doctor', 'nurse', 'pharmacist', 'lab'], TRUE);
    $form['council'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Registration council'),
      '#description' => $this->t('For example Telangana State Medical Council or Telangana Nursing Council.'),
      '#maxlength' => 120,
      '#required' => $clinical,
    ];
    $form['registration_number'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Registration number'),
      '#maxlength' => 60,
      '#required' => $clinical,
    ];
    $form['experience_years'] = [
      '#type' => 'number',
      '#title' => $this->t('Years of experience'),
      '#min' => 0,
      '#max' => 60,
      '#default_value' => 0,
    ];
    $form['cv'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('CV'),
      '#description' => $this->t('PDF or Word, up to 5 MB.'),
      '#upload_location' => 'private://careers',
      '#upload_validators' => [
        'FileExtension' => ['extensions' => 'pdf doc docx'],
        'FileSizeLimit' => ['fileLimit' => 5 * 1024 * 1024],
      ],
      '#required' => TRUE,
    ];
    $form['cover_note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Anything you would like us to know (optional)'),
      '#rows' => 4,
      '#maxlength' => 2000,
    ];
    $form['consent'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('I agree to Ruby Health Care Center keeping these details and my CV to consider me for this job. My CV is deleted after 6 months. <a href=":url" target="_blank">Privacy notice</a>.', [
        ':url' => Url::fromUserInput('/privacy-policy')->toString(),
      ]),
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Send application'),
      '#button_type' => 'primary',
    ];
    if ($this->honeypot) {
      $this->honeypot->addFormProtection($form, $form_state, ['honeypot']);
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $digits = preg_replace('/\D+/', '', (string) $form_state->getValue('mobile')) ?? '';
    if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
      $digits = substr($digits, -10);
    }
    if (!preg_match('/^[6-9]\d{9}$/', $digits)) {
      $form_state->setErrorByName('mobile', $this->t('Enter a 10-digit Indian mobile number.'));
    }
    $form_state->setValue('mobile', $digits);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $job = $this->hiring->storage('ruby_job')->load($form_state->get('job_id'));
    $fid = (int) ($form_state->getValue(['cv', 0]) ?? 0);
    $cv = $fid ? $this->hiring->storage('file')->load($fid) : NULL;
    if (!$job instanceof JobPost) {
      $this->messenger()->addError($this->t('This job is no longer available.'));
      return;
    }
    try {
      $this->hiring->apply($job, $form_state->getValues(), $cv instanceof FileInterface ? $cv : NULL, (string) $this->getRequest()->getClientIp());
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
      $form_state->setRebuild();
      return;
    }
    $this->messenger()->addStatus($this->t('Thank you. Your application is in, and we have emailed you a receipt.'));
    $form_state->setRedirect('ruby_careers.careers');
  }

}
