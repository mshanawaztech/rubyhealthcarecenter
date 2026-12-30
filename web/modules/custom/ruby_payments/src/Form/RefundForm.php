<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_payments\Entity\Payment;
use Drupal\ruby_payments\PaymentManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * One payment: details, history, re-check, and refund for administrators.
 */
final class RefundForm extends FormBase {

  /**
   * The payment manager.
   *
   * @var \Drupal\ruby_payments\PaymentManager
   */
  protected $payments;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_payments\PaymentManager $payments
   *   The payment manager.
   */
  public function __construct(PaymentManager $payments) {
    $this->payments = $payments;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_payments.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_payments_refund';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Payment $ruby_payment = NULL): array {
    $payment = $ruby_payment;
    $form_state->set('payment_id', $payment->id());
    $form['#title'] = $this->t('Payment @ref', ['@ref' => $payment->label()]);
    $booking = $payment->get('booking')->entity;
    $details = [
      [$this->t('Status'), Payment::STATUSES[$payment->status()] ?? $payment->status()],
      [$this->t('Amount'), '₹' . number_format($payment->amount(), 2)],
      [$this->t('Refunded'), '₹' . number_format((float) $payment->get('refunded')->value, 2)],
      [
        $this->t('Gateway'),
        (PaymentManager::GATEWAYS[$payment->get('gateway')->value] ?? '') . ' (' . $payment->get('mode')->value . ')',
      ],
      [
        $this->t('Gateway reference'),
        trim($payment->get('gateway_ref')->value . ' ' . $payment->get('gateway_payment')->value),
      ],
      [$this->t('Receipt'), (string) $payment->get('receipt')->value],
      [$this->t('Payer'), trim($payment->get('payer_name')->value . ' ' . $payment->get('payer_mobile')->value)],
      [$this->t('Booking'), $booking ? $booking->label() . ' (' . $booking->get('booking_date')->value . ')' : '—'],
    ];
    $items = [];
    foreach ($details as [$label, $value]) {
      $items[] = ['#markup' => '<strong>' . $label . ':</strong> ' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8')];
    }
    $form['details'] = ['#theme' => 'item_list', '#items' => $items];
    $form['history'] = [
      '#type' => 'details',
      '#title' => $this->t('History'),
      '#open' => TRUE,
      'text' => ['#markup' => '<pre style="white-space:pre-wrap">' . htmlspecialchars((string) $payment->get('history')->value, ENT_QUOTES, 'UTF-8') . '</pre>'],
    ];
    if (in_array($payment->status(), ['created', 'pending'], TRUE)) {
      $form['recheck'] = [
        '#type' => 'submit',
        '#value' => $this->t('Check with the gateway now'),
        '#submit' => ['::recheck'],
        '#limit_validation_errors' => [],
      ];
    }
    $left = round($payment->amount() - (float) $payment->get('refunded')->value, 2);
    if (in_array($payment->status(), ['paid', 'partially_refunded'], TRUE) && $this->currentUser()->hasPermission('administer payments')) {
      $form['refund'] = ['#type' => 'details', '#title' => $this->t('Refund'), '#open' => FALSE];
      $form['refund']['amount'] = [
        '#type' => 'number',
        '#title' => $this->t('Amount to refund (₹)'),
        '#default_value' => $left,
        '#min' => 1,
        '#max' => $left,
        '#step' => 1,
        '#required' => TRUE,
      ];
      $form['refund']['reason'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Reason'),
        '#maxlength' => 200,
        '#required' => TRUE,
      ];
      $form['refund']['confirm'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('I understand the money goes back to the patient through @gateway and this cannot be undone here.', [
          '@gateway' => PaymentManager::GATEWAYS[$payment->get('gateway')->value] ?? '',
        ]),
        '#required' => TRUE,
      ];
      $form['refund']['submit'] = ['#type' => 'submit', '#value' => $this->t('Refund'), '#button_type' => 'danger'];
    }
    $form['#cache']['max-age'] = 0;
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $payment = $this->payments->storage()->load($form_state->get('payment_id'));
    if (!$payment instanceof Payment) {
      return;
    }
    try {
      $this->payments->refund($payment, (float) $form_state->getValue('amount'), trim((string) $form_state->getValue('reason')));
      $this->messenger()->addStatus($this->t('Refund sent to the gateway.'));
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
    }
  }

  /**
   * Re-checks a pending payment with the gateway.
   */
  public function recheck(array &$form, FormStateInterface $form_state): void {
    $payment = $this->payments->storage()->load($form_state->get('payment_id'));
    if ($payment instanceof Payment) {
      $payment = $this->payments->refresh($payment);
      $this->messenger()->addStatus($this->t('Status: @status.', ['@status' => Payment::STATUSES[$payment->status()] ?? $payment->status()]));
    }
  }

}
