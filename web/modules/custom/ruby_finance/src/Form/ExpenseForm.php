<?php

declare(strict_types=1);

namespace Drupal\ruby_finance\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_finance\Entity\Expense;
use Drupal\ruby_finance\Finance;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Adds an expense.
 */
final class ExpenseForm extends FormBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The finance service.
   *
   * @var \Drupal\ruby_finance\Finance
   */
  protected $finance;

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\ruby_finance\Finance $finance
   *   The finance service.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, Finance $finance) {
    $this->entityTypeManager = $entity_type_manager;
    $this->finance = $finance;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('entity_type.manager'), $container->get('ruby_finance.finance'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_finance_expense';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['spent_on'] = [
      '#type' => 'date',
      '#title' => $this->t('Date'),
      '#required' => TRUE,
      '#default_value' => (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kolkata')))->format('Y-m-d'),
    ];
    $form['category'] = [
      '#type' => 'select',
      '#title' => $this->t('Category'),
      '#options' => Expense::CATEGORIES,
      '#required' => TRUE,
    ];
    $form['amount'] = [
      '#type' => 'number',
      '#title' => $this->t('Amount (₹)'),
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
    ];
    $form['note'] = [
      '#type' => 'textfield',
      '#title' => $this->t('What for'),
      '#description' => $this->t('For example "January rent" or "Gloves and syringes". No patient details.'),
      '#maxlength' => 160,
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
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $date = (string) $form_state->getValue('spent_on');
    $this->entityTypeManager->getStorage('ruby_expense')->create([
      'spent_on' => $date,
      'category' => $form_state->getValue('category'),
      'amount' => max(1, (int) $form_state->getValue('amount')),
      'note' => trim((string) $form_state->getValue('note')),
      'created_by' => $this->currentUser()->id(),
    ])->save();
    $this->messenger()->addStatus($this->t('Expense added.'));
    $form_state->setRedirect('ruby_finance.dashboard', [], ['query' => ['month' => substr($date, 0, 7)]]);
  }

}
