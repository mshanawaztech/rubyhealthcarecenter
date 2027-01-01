<?php

declare(strict_types=1);

namespace Drupal\ruby_payroll\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_payroll\Entity\PayProfile;
use Drupal\ruby_payroll\PayrollManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Add or change how a staff member is paid.
 */
final class PayProfileForm extends FormBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The payroll service.
   *
   * @var \Drupal\ruby_payroll\PayrollManager
   */
  protected $payroll;

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\ruby_payroll\PayrollManager $payroll
   *   The payroll service.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, PayrollManager $payroll) {
    $this->entityTypeManager = $entity_type_manager;
    $this->payroll = $payroll;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('entity_type.manager'), $container->get('ruby_payroll.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_payroll_profile';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?PayProfile $ruby_pay_profile = NULL): array {
    $p = $ruby_pay_profile;
    $form_state->set('profile_id', $p?->id());
    if ($p) {
      $this->payroll->logView('the pay profile of ' . $p->label());
    }
    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#required' => TRUE,
      '#maxlength' => 100,
      '#default_value' => $p?->label(),
    ];
    $form['job_title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Job title'),
      '#description' => $this->t('For example Doctor, Senior doctor, Nurse, Receptionist, Ward boy.'),
      '#maxlength' => 60,
      '#default_value' => $p?->get('job_title')->value,
    ];
    $form['account'] = [
      '#type' => 'entity_autocomplete',
      '#target_type' => 'user',
      '#title' => $this->t('Portal login'),
      '#description' => $this->t('Their staff login, for days present, approved leave and (for doctors) fees from their visits. Leave empty for staff without a login.'),
      '#default_value' => $p && $p->get('account')->target_id ? $this->entityTypeManager->getStorage('user')->load($p->get('account')->target_id) : NULL,
    ];
    $form['employee_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Zoho Payroll employee ID'),
      '#description' => $this->t('As in Zoho Payroll, so the import matches the right person.'),
      '#maxlength' => 40,
      '#default_value' => $p?->get('employee_id')->value,
    ];
    $form['monthly_salary'] = [
      '#type' => 'number',
      '#title' => $this->t('Fixed monthly salary (₹)'),
      '#min' => 0,
      '#step' => 1,
      '#default_value' => $p ? (int) $p->get('monthly_salary')->value : 0,
    ];
    $form['share'] = [
      '#type' => 'details',
      '#title' => $this->t('Share above a target (senior doctors)'),
      '#open' => $p && (float) $p->get('share_percent')->value > 0,
      'share_target' => [
        '#type' => 'number',
        '#title' => $this->t('Monthly fee target (₹)'),
        '#description' => $this->t('Fees collected for their finished consultations in the month, above this amount, earn the share.'),
        '#min' => 0,
        '#step' => 1,
        '#default_value' => $p ? (int) $p->get('share_target')->value : 0,
      ],
      'share_percent' => [
        '#type' => 'number',
        '#title' => $this->t('Share above the target (%)'),
        '#description' => $this->t('0 for no share. Special cases for one month go in "Add a one-off amount".'),
        '#min' => 0,
        '#max' => 100,
        '#step' => 0.5,
        '#default_value' => $p ? (float) $p->get('share_percent')->value : 0,
      ],
    ];
    $form['active'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('On the pay sheet'),
      '#description' => $this->t('Untick for someone on a break; tick again when they are back.'),
      '#default_value' => $p ? (bool) $p->get('active')->value : TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
      '#button_type' => 'primary',
    ];
    if ($p) {
      $form['actions']['remove'] = [
        '#type' => 'link',
        '#title' => $this->t('Remove this profile'),
        '#url' => Url::fromRoute('ruby_payroll.remove', ['type' => 'profile', 'id' => $p->id()]),
        '#attributes' => ['class' => ['button', 'button--danger']],
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $uid = (int) $form_state->getValue('account');
    if ($uid) {
      $same = $this->entityTypeManager->getStorage('ruby_pay_profile')->getQuery()->accessCheck(FALSE)
        ->condition('account', $uid)
        ->notExists('removed')
        ->execute();
      unset($same[$form_state->get('profile_id')]);
      if ($same) {
        $form_state->setErrorByName('account', $this->t('This login already has a pay profile.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $storage = $this->entityTypeManager->getStorage('ruby_pay_profile');
    $id = $form_state->get('profile_id');
    $profile = $id ? $storage->load($id) : $storage->create();
    foreach (['name', 'job_title', 'employee_id'] as $key) {
      $profile->set($key, trim((string) $form_state->getValue($key)));
    }
    $profile
      ->set('account', $form_state->getValue('account') ?: NULL)
      ->set('monthly_salary', max(0, (int) $form_state->getValue('monthly_salary')))
      ->set('share_target', max(0, (int) $form_state->getValue('share_target')))
      ->set('share_percent', max(0, min(100, (float) $form_state->getValue('share_percent'))))
      ->set('active', (bool) $form_state->getValue('active'))
      ->save();
    $this->messenger()->addStatus($this->t('Pay profile for @name saved.', ['@name' => $profile->label()]));
    $form_state->setRedirect('ruby_payroll.sheet');
  }

}
