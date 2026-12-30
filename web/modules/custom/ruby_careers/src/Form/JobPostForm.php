<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_careers\Entity\JobPost;
use Drupal\ruby_careers\HiringManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Adds or edits a job post.
 */
final class JobPostForm extends FormBase {

  /**
   * The hiring manager.
   *
   * @var \Drupal\ruby_careers\HiringManager
   */
  protected $hiring;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_careers\HiringManager $hiring
   *   The hiring manager.
   */
  public function __construct(HiringManager $hiring) {
    $this->hiring = $hiring;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_careers.hiring'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_careers_job';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?JobPost $ruby_job = NULL): array {
    $form_state->set('job_id', $ruby_job?->id());
    $value = fn(string $field, $default = '') => $ruby_job ? $ruby_job->get($field)->value : $default;
    $form['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Job title'),
      '#default_value' => $value('title'),
      '#placeholder' => $this->t('For example: Day-shift General Physician'),
      '#maxlength' => 120,
      '#required' => TRUE,
    ];
    $form['role_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Kind of role'),
      '#options' => JobPost::ROLES,
      '#default_value' => $value('role_type', 'doctor'),
      '#required' => TRUE,
    ];
    $form['employment_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Employment type'),
      '#options' => JobPost::EMPLOYMENT,
      '#default_value' => $value('employment_type', 'FULL_TIME'),
      '#required' => TRUE,
    ];
    $form['shift'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Shift or hours'),
      '#default_value' => $value('shift'),
      '#placeholder' => $this->t('For example: Mon to Sat, 9:00 AM to 1:00 PM'),
      '#maxlength' => 120,
    ];
    $form['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('About the job'),
      '#default_value' => $value('description'),
      '#rows' => 6,
      '#required' => TRUE,
    ];
    $form['requirements'] = [
      '#type' => 'textarea',
      '#title' => $this->t('What we need'),
      '#default_value' => $value('requirements'),
      '#description' => $this->t('Qualifications, registration, experience and languages.'),
      '#rows' => 5,
    ];
    $form['salary_note'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Pay to show publicly (optional)'),
      '#default_value' => $value('salary_note'),
      '#placeholder' => $this->t('For example: Competitive, based on experience'),
      '#maxlength' => 120,
    ];
    $form['closes'] = [
      '#type' => 'date',
      '#title' => $this->t('Applications close (optional)'),
      '#default_value' => $value('closes'),
    ];
    $form['status'] = [
      '#type' => 'radios',
      '#title' => $this->t('Status'),
      '#options' => JobPost::STATUSES,
      '#default_value' => $value('status', 'draft'),
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save job post'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $storage = $this->hiring->storage('ruby_job');
    $id = $form_state->get('job_id');
    $job = $id ? $storage->load($id) : $storage->create([]);
    foreach ([
      'title',
      'role_type',
      'employment_type',
      'shift',
      'description',
      'requirements',
      'salary_note',
      'closes',
      'status',
    ] as $field) {
      $job->set($field, trim((string) $form_state->getValue($field)));
    }
    $job->save();
    $this->hiring->refreshMenu();
    $this->messenger()->addStatus($this->t('Job post saved.'));
    $form_state->setRedirect('ruby_careers.jobs');
  }

}
