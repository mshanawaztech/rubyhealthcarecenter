<?php

declare(strict_types=1);

namespace Drupal\ruby_payroll\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_payroll\PayrollManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Adds a one-off amount for a month: bonus, allowance, special case, deduction.
 */
final class AdjustmentForm extends FormBase {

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
    return 'ruby_payroll_adjustment';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $options = [];
    foreach ($this->payroll->profiles() as $id => $profile) {
      $options[$id] = $profile->label() . ($profile->get('job_title')->value ? ' (' . $profile->get('job_title')->value . ')' : '');
    }
    $month = (string) $this->getRequest()->query->get('month', '');
    $form['profile'] = [
      '#type' => 'select',
      '#title' => $this->t('Staff'),
      '#options' => $options,
      '#required' => TRUE,
      '#empty_option' => $this->t('- Choose -'),
    ];
    $form['month'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Month'),
      '#description' => $this->t('YYYY-MM, for example 2027-01.'),
      '#size' => 8,
      '#maxlength' => 7,
      '#required' => TRUE,
      '#default_value' => preg_match('/^\d{4}-\d{2}$/', $month) ? $month : $this->payroll->thisMonth(),
    ];
    $form['amount'] = [
      '#type' => 'number',
      '#title' => $this->t('Amount (₹)'),
      '#description' => $this->t('A minus sign for a deduction, for example -500.'),
      '#step' => 1,
      '#required' => TRUE,
    ];
    $form['note'] = [
      '#type' => 'textfield',
      '#title' => $this->t('What for'),
      '#description' => $this->t('Shown in the Zoho export, for example "Festival bonus" or "Special case: extra Sunday OPD".'),
      '#maxlength' => 120,
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $form_state->getValue('month'))) {
      $form_state->setErrorByName('month', $this->t('Use YYYY-MM, for example 2027-01.'));
    }
    if ((float) $form_state->getValue('amount') == 0) {
      $form_state->setErrorByName('amount', $this->t('Enter an amount other than 0.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $month = (string) $form_state->getValue('month');
    $this->entityTypeManager->getStorage('ruby_pay_adjustment')->create([
      'profile' => (int) $form_state->getValue('profile'),
      'month' => $month,
      'amount' => (int) $form_state->getValue('amount'),
      'note' => trim((string) $form_state->getValue('note')),
      'created_by' => $this->currentUser()->id(),
    ])->save();
    $this->messenger()->addStatus($this->t('One-off amount added.'));
    $form_state->setRedirect('ruby_payroll.sheet', [], ['query' => ['month' => $month]]);
  }

}
