<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Url;
use Drupal\ruby_booking\BookingManager;
use Drupal\ruby_booking\Controller\BookingController;
use Drupal\ruby_payments\PaymentManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The patient chooses how to pay, then goes to the gateway's own page.
 */
final class PayForm extends FormBase {

  /**
   * The payment manager.
   *
   * @var \Drupal\ruby_payments\PaymentManager
   */
  protected $payments;

  /**
   * The booking manager.
   *
   * @var \Drupal\ruby_booking\BookingManager
   */
  protected $bookings;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_payments\PaymentManager $payments
   *   The payment manager.
   * @param \Drupal\ruby_booking\BookingManager $bookings
   *   The booking manager.
   */
  public function __construct(PaymentManager $payments, BookingManager $bookings) {
    $this->payments = $payments;
    $this->bookings = $bookings;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_payments.manager'), $container->get('ruby_booking.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_payments_pay';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $token = ''): array {
    $booking = $this->bookings->loadByToken($token);
    if (!$booking) {
      throw new NotFoundHttpException();
    }
    $form_state->set('token', $token);
    $back = Url::fromRoute('ruby_booking.manage', ['token' => $token]);
    $gateways = $this->payments->activeGateways();
    if (!$booking->isOpen() || !$this->payments->bookingPaymentsOn() || !$gateways || $this->payments->paidFor($booking)) {
      $text = $this->t('Online payment is not available for this booking. You can pay at the clinic. <a href=":url">Back to your booking</a>.', [
        ':url' => $back->toString(),
      ]);
      $form['none'] = ['#markup' => '<p>' . $text . '</p>'];
      return BookingController::page($form);
    }
    $when = $this->bookings->slotLabel((string) $booking->get('booking_date')->value, (string) $booking->get('shift')->value);
    $form['what'] = [
      '#markup' => '<p>' . $this->t('Consultation for @name, @when. Booking @ref.', [
        '@name' => $booking->fullName(),
        '@when' => $when,
        '@ref' => $booking->label(),
      ]) . '</p><p class="rb-amount"><strong>' . $this->t('Amount: ₹@amount', ['@amount' => number_format($this->payments->onlineAmount(), 2)]) . '</strong>'
        . ($this->payments->discount() > 0 ? ' ' . $this->t('(@d% off the ₹@fee fee for paying online)', [
          '@d' => $this->payments->discount(),
          '@fee' => number_format($this->payments->fee()),
        ]) : '') . '</p>',
    ];
    $form['how'] = [
      '#markup' => '<p>' . $this->t("Choose how to pay. You will go to the payment company's secure page; the clinic never sees your card or bank details.") . '</p>',
    ];
    $form['actions'] = ['#type' => 'actions'];
    foreach ($gateways as $id => $gateway) {
      $form['actions'][$id] = [
        '#type' => 'submit',
        '#value' => $this->t('Pay with @name', ['@name' => $gateway->label()]),
        '#name' => 'gateway_' . $id,
        '#gateway' => $id,
        '#button_type' => 'primary',
      ];
    }
    $form['back'] = [
      '#markup' => '<p class="rb-small"><a href="' . $back->toString() . '">' . $this->t('Not now: back to my booking') . '</a></p>',
    ];
    return BookingController::page($form);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $booking = $this->bookings->loadByToken((string) $form_state->get('token'));
    $gateway = (string) ($form_state->getTriggeringElement()['#gateway'] ?? '');
    if (!$booking) {
      return;
    }
    try {
      $url = $this->payments->startForBooking($booking, $gateway);
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
      return;
    }
    $form_state->setResponse(new TrustedRedirectResponse($url));
  }

}
