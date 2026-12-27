<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Records a payment taken at the desk (cash, UPI, card or waived).
 */
final class PaymentForm extends FormBase {

  /**
   * Default consultation fee in rupees.
   */
  private const DEFAULT_FEE = 300;

  /**
   * The queue service.
   *
   * @var \Drupal\ruby_queue\QueueManager
   */
  protected $queue;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The queue service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(QueueManager $queue, EntityTypeManagerInterface $entityTypeManager) {
    // Plain (not readonly) properties: Drupal serialises forms between
    // requests and restores services into these properties afterwards.
    $this->queue = $queue;
    $this->entityTypeManager = $entityTypeManager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_queue.manager'), $container->get('entity_type.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_queue_payment';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Visit $ruby_visit = NULL): array {
    $form_state->set('visit_id', $ruby_visit->id());
    $form['#attached']['library'][] = 'ruby_queue/reception';
    $form['who'] = [
      '#markup' => '<p class="rq-lead"><strong>' . Html::escape((string) $ruby_visit->get('token')->value) . '</strong> · '
        . Html::escape($ruby_visit->patient()?->label() ?? '') . '</p>',
    ];
    if ($ruby_visit->get('payment_method')->value) {
      $note = $this->t('Already recorded: ₹@a by @m. Saving again replaces it and is logged.', [
        '@a' => $ruby_visit->get('fee')->value,
        '@m' => $ruby_visit->get('payment_method')->value,
      ]);
      $form['already'] = ['#markup' => '<div class="messages messages--warning">' . $note . '</div>'];
    }
    $form['method'] = [
      '#type' => 'radios',
      '#title' => $this->t('Paid by'),
      '#options' => [
        'cash' => $this->t('Cash'),
        'upi' => $this->t('UPI at desk'),
        'card' => $this->t('Card at desk'),
        'free' => $this->t('Free (camp / waived)'),
      ],
      '#default_value' => $ruby_visit->get('payment_method')->value ?: 'cash',
      '#required' => TRUE,
    ];
    $form['amount'] = [
      '#type' => 'number',
      '#title' => $this->t('Amount (₹)'),
      '#min' => 0,
      '#max' => 100000,
      '#step' => 1,
      '#default_value' => $ruby_visit->get('fee')->value ?? self::DEFAULT_FEE,
      '#states' => ['invisible' => [':input[name="method"]' => ['value' => 'free']]],
    ];
    $form['reference'] = [
      '#type' => 'textfield',
      '#title' => $this->t('UPI / card reference (last digits)'),
      '#maxlength' => 64,
      '#states' => [
        'visible' => [
          [':input[name="method"]' => ['value' => 'upi']],
          'or',
          [':input[name="method"]' => ['value' => 'card']],
        ],
      ],
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Record payment'),
      '#button_type' => 'primary',
    ];
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Back to the desk'),
      '#url' => Url::fromRoute('ruby_queue.reception'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->getValue('method') !== 'free' && (float) $form_state->getValue('amount') <= 0) {
      $form_state->setErrorByName('amount', $this->t('Enter the amount received, or choose "Free".'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $visit = $this->entityTypeManager->getStorage('ruby_visit')->load($form_state->get('visit_id'));
    $method = (string) $form_state->getValue('method');
    $amount = $method === 'free' ? 0.0 : (float) $form_state->getValue('amount');
    $this->queue->recordPayment($visit, $method, $amount, trim((string) $form_state->getValue('reference')));
    $this->messenger()->addStatus($this->t('Payment recorded for @token.', ['@token' => $visit->get('token')->value]));
    $form_state->setRedirect('ruby_queue.reception');
  }

}
