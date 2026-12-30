<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_careers\Entity\Application;
use Drupal\ruby_careers\HiringManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Emails an interview invitation and moves the application to Interview.
 */
final class InterviewForm extends FormBase {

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
    return 'ruby_careers_interview';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Application $ruby_job_application = NULL): array {
    $form_state->set('application_id', $ruby_job_application->id());
    $form['#title'] = $this->t('Invite @name to interview', ['@name' => $ruby_job_application->label()]);
    $form['date'] = ['#type' => 'date', '#title' => $this->t('Date'), '#required' => TRUE];
    $form['time'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Time (24-hour, clinic time)'),
      '#placeholder' => '11:30',
      '#size' => 8,
      '#maxlength' => 5,
      '#required' => TRUE,
    ];
    $form['place'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Where'),
      '#default_value' => 'Ruby Health Care Center, 2-76/7/A, C. Anjaiah Nagar, Gachibowli',
      '#description' => $this->t('The clinic, or a video-call link.'),
      '#maxlength' => 255,
      '#required' => TRUE,
    ];
    $form['message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Anything to add (optional)'),
      '#rows' => 3,
    ];
    $form['to'] = ['#markup' => '<p>' . $this->t('The invitation goes to @email.', ['@email' => $ruby_job_application->get('email')->value]) . '</p>'];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Send invitation'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', trim((string) $form_state->getValue('time')))) {
      $form_state->setErrorByName('time', $this->t('Enter the time as HH:MM, for example 11:30.'));
      return;
    }
    $when = $this->timestamp($form_state);
    if ($when < $this->getRequest()->server->get('REQUEST_TIME')) {
      $form_state->setErrorByName('date', $this->t('Choose a time in the future.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $app = $this->hiring->storage('ruby_job_application')->load($form_state->get('application_id'));
    if ($app instanceof Application) {
      $this->hiring->inviteToInterview($app, $this->timestamp($form_state), trim((string) $form_state->getValue('place')), (string) $form_state->getValue('message'));
      $this->messenger()->addStatus($this->t('Invitation sent to @email.', ['@email' => $app->get('email')->value]));
      $form_state->setRedirect('ruby_careers.application', ['ruby_job_application' => $app->id()]);
    }
  }

  /**
   * The chosen date and time as a timestamp, clinic time.
   */
  private function timestamp(FormStateInterface $form_state): int {
    $date = new \DateTimeImmutable(
      $form_state->getValue('date') . ' ' . trim((string) $form_state->getValue('time')),
      new \DateTimeZone(HiringManager::TIMEZONE),
    );
    return $date->getTimestamp();
  }

}
