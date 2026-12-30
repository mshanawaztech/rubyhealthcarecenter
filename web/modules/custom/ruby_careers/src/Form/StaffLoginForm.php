<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_careers\Entity\Application;
use Drupal\ruby_careers\HiringManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Creates a login for a new joiner; they set their own password by email.
 */
final class StaffLoginForm extends FormBase {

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
    return 'ruby_careers_staff_login';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Application $ruby_job_application = NULL): array {
    $app = $ruby_job_application;
    $form_state->set('application_id', $app->id());
    $form['#title'] = $this->t('Create a staff login for @name', ['@name' => $app->label()]);
    $role = $app->job()?->get('role_type')->value;
    $form['role'] = [
      '#type' => 'radios',
      '#title' => $this->t('Role'),
      '#options' => HiringManager::LOGIN_ROLES,
      '#default_value' => isset(HiringManager::LOGIN_ROLES[$role]) ? $role : 'receptionist',
      '#required' => TRUE,
    ];
    $form['how'] = [
      '#markup' => '<p>' . $this->t('The login uses @email. Drupal emails a one-time link so they set their own password. Nobody else sees it.', [
        '@email' => $app->get('email')->value,
      ]) . '</p>',
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Create login and send email'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $app = $this->hiring->storage('ruby_job_application')->load($form_state->get('application_id'));
    if (!$app instanceof Application) {
      return;
    }
    try {
      $account = $this->hiring->createStaffAccount($app, (string) $form_state->getValue('role'));
      $this->messenger()->addStatus($this->t('Login "@name" created. A sign-in email went to @email.', [
        '@name' => $account->getAccountName(),
        '@email' => $account->getEmail(),
      ]));
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
    }
    $form_state->setRedirect('ruby_careers.application', ['ruby_job_application' => $app->id()]);
  }

}
