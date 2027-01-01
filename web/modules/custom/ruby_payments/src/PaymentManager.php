<?php

declare(strict_types=1);

namespace Drupal\ruby_payments;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_payments\Entity\Payment;
use Drupal\ruby_payments\Gateway\Cashfree;
use Drupal\ruby_payments\Gateway\GatewayInterface;
use Drupal\ruby_payments\Gateway\PhonePe;
use Drupal\ruby_payments\Gateway\Razorpay;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Online payments: starting, confirming, receipts, refunds and check-in.
 *
 * A payment counts as paid only when the gateway says so server to server;
 * what comes back through the patient's browser is never trusted on its own.
 */
final class PaymentManager {

  /**
   * Gateways this site supports.
   */
  public const GATEWAYS = ['razorpay' => 'Razorpay', 'cashfree' => 'Cashfree', 'phonepe' => 'PhonePe'];

  /**
   * Gateways added by tests.
   *
   * @var \Drupal\ruby_payments\Gateway\GatewayInterface[]
   */
  private array $extra = [];

  /**
   * Constructs the manager.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\ruby_payments\SecretStore $secrets
   *   The encrypted gateway keys.
   * @param \GuzzleHttp\ClientInterface $http
   *   The HTTP client.
   * @param \Drupal\Core\Mail\MailManagerInterface $mailManager
   *   The mail manager.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Lock\LockBackendInterface $lock
   *   The lock, so one payment is confirmed once.
   * @param \Drupal\Core\State\StateInterface $state
   *   State, for the receipt counter.
   * @param \Psr\Log\LoggerInterface $logger
   *   The ruby_payments log channel.
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The reception queue.
   * @param \Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface $keyValueExpirable
   *   Expiring storage, to slow down repeated status checks.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface|null $moduleHandler
   *   The module handler, so offers can change what a booking costs.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly SecretStore $secrets,
    private readonly ClientInterface $http,
    private readonly MailManagerInterface $mailManager,
    private readonly TimeInterface $time,
    private readonly LockBackendInterface $lock,
    private readonly StateInterface $state,
    private readonly LoggerInterface $logger,
    private readonly QueueManager $queue,
    private readonly KeyValueExpirableFactoryInterface $keyValueExpirable,
    private readonly ?ModuleHandlerInterface $moduleHandler = NULL,
  ) {}

  /**
   * Whether patients are offered online payment after booking.
   */
  public function bookingPaymentsOn(): bool {
    return (bool) $this->settings()->get('booking_payments') && $this->activeGateways();
  }

  /**
   * The consultation fee in rupees.
   */
  public function fee(): float {
    return (float) max(0, (int) $this->settings()->get('consultation_fee'));
  }

  /**
   * The online discount in percent.
   */
  public function discount(): int {
    return max(0, min(50, (int) $this->settings()->get('online_discount')));
  }

  /**
   * What a patient pays online for a consultation, in whole rupees.
   */
  public function onlineAmount(): float {
    return (float) round($this->fee() * (100 - $this->discount()) / 100);
  }

  /**
   * What a patient pays online for one booking, in whole rupees.
   *
   * Starts from the online price; modules such as offers may lower it
   * with hook_ruby_payments_booking_amount_alter().
   */
  public function amountForBooking(Booking $booking): float {
    $amount = $this->onlineAmount();
    $this->moduleHandler?->alter('ruby_payments_booking_amount', $amount, $booking);
    return (float) max(0, round($amount));
  }

  /**
   * A gateway by id, in the mode chosen in settings.
   */
  public function gateway(string $id): ?GatewayInterface {
    if (isset($this->extra[$id])) {
      return $this->extra[$id];
    }
    $live = ($this->settings()->get('modes.' . $id) ?? 'test') === 'live';
    return match ($id) {
      'razorpay' => new Razorpay($this->http, $this->secrets, $live),
      'cashfree' => new Cashfree($this->http, $this->secrets, $live),
      'phonepe' => new PhonePe($this->http, $this->secrets, $live),
      default => NULL,
    };
  }

  /**
   * Adds a gateway (used by tests).
   */
  public function addGateway(GatewayInterface $gateway): void {
    $this->extra[$gateway->id()] = $gateway;
  }

  /**
   * Gateways switched on and with keys, by id.
   *
   * @return \Drupal\ruby_payments\Gateway\GatewayInterface[]
   *   The gateways.
   */
  public function activeGateways(): array {
    $active = [];
    foreach ((array) $this->settings()->get('gateways') as $id) {
      $gateway = $this->gateway((string) $id);
      if ($gateway && $gateway->isConfigured()) {
        $active[$gateway->id()] = $gateway;
      }
    }
    return $active;
  }

  /**
   * The booking's successful payment, if any.
   */
  public function paidFor(Booking $booking): ?Payment {
    foreach ($this->forBooking($booking) as $payment) {
      if ($payment->wasPaid()) {
        return $payment;
      }
    }
    return NULL;
  }

  /**
   * Every payment attempt for a booking, newest first.
   *
   * @return \Drupal\ruby_payments\Entity\Payment[]
   *   The payments.
   */
  public function forBooking(Booking $booking): array {
    $ids = $this->storage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('booking', $booking->id())
      ->sort('id', 'DESC')
      ->execute();
    return $this->storage()->loadMultiple($ids);
  }

  /**
   * Starts paying for a booking and returns the gateway's page address.
   *
   * @throws \RuntimeException
   *   With a message safe to show the patient.
   */
  public function startForBooking(Booking $booking, string $gateway_id): string {
    $gateway = $this->activeGateways()[$gateway_id] ?? NULL;
    if (!$gateway) {
      throw new \RuntimeException('That way of paying is not available.');
    }
    if (!$booking->isOpen()) {
      throw new \RuntimeException('This booking can no longer be paid online.');
    }
    if ($this->paidFor($booking)) {
      throw new \RuntimeException('This booking is already paid.');
    }
    /** @var \Drupal\ruby_payments\Entity\Payment $payment */
    $payment = $this->storage()->create([
      'ref' => 'RHCP-' . $booking->label() . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4)),
      'token' => Crypt::randomBytesBase64(32),
      'booking' => $booking->id(),
      'purpose' => sprintf('Consultation, Ruby Health Care Center, booking %s', $booking->label()),
      'payer_name' => $booking->fullName(),
      'payer_mobile' => (string) $booking->get('mobile')->value,
      'payer_email' => (string) $booking->get('email')->value,
      'amount' => $this->amountForBooking($booking),
      'gateway' => $gateway->id(),
      'mode' => ($this->settings()->get('modes.' . $gateway->id()) ?? 'test') === 'live' ? 'live' : 'test',
      'status' => 'created',
    ]);
    $payment->save();
    try {
      $url = $gateway->start(
        $payment,
        Url::fromRoute('ruby_payments.return', ['token' => $payment->get('token')->value], ['absolute' => TRUE])->toString(),
        Url::fromRoute('ruby_payments.webhook', ['gateway' => $gateway->id()], ['absolute' => TRUE])->toString(),
      );
    }
    catch (\RuntimeException $e) {
      $this->note($payment, 'Could not start: ' . $e->getMessage());
      $payment->set('status', 'failed')->save();
      $this->logger->error('Payment @ref could not start: @message', [
        '@ref' => $payment->label(),
        '@message' => $e->getMessage(),
      ]);
      throw new \RuntimeException('The payment page could not be opened just now. Please try again, choose another way, or pay at the clinic.');
    }
    $payment->set('status', 'pending');
    $this->note($payment, sprintf('Started with %s (%s mode), ₹%s.', $gateway->label(), $payment->get('mode')->value, number_format($payment->amount(), 2)));
    $payment->save();
    return $url;
  }

  /**
   * Asks the gateway how a payment stands and records the answer.
   */
  public function refresh(Payment $payment): Payment {
    if (!in_array($payment->status(), ['created', 'pending'], TRUE)) {
      return $payment;
    }
    $gateway = $this->gateway((string) $payment->get('gateway')->value);
    if (!$gateway) {
      return $payment;
    }
    $lock = 'ruby_payments:' . $payment->id();
    if (!$this->lock->acquire($lock, 30.0)) {
      return $payment;
    }
    try {
      $payment = $this->storage()->loadUnchanged($payment->id());
      if (!in_array($payment->status(), ['created', 'pending'], TRUE)) {
        return $payment;
      }
      $answer = $gateway->check($payment);
      if ($answer['status'] === 'paid') {
        $this->markPaid($payment, (string) $answer['payment_id']);
      }
      elseif ($answer['status'] === 'failed') {
        $payment->set('status', 'failed');
        $this->note($payment, 'The gateway reports it failed or expired.');
        $payment->save();
      }
    }
    catch (\RuntimeException $e) {
      $this->logger->warning('Status check for @ref failed: @message', [
        '@ref' => $payment->label(),
        '@message' => $e->getMessage(),
      ]);
    }
    finally {
      $this->lock->release($lock);
    }
    return $payment;
  }

  /**
   * Records a confirmed payment, gives it a receipt number and emails it.
   */
  public function markPaid(Payment $payment, string $gateway_payment): void {
    $payment->set('status', 'paid')
      ->set('gateway_payment', $gateway_payment)
      ->set('paid_at', $this->time->getRequestTime())
      ->set('receipt', $this->nextReceipt());
    $this->note($payment, 'Paid. Confirmed with the gateway' . ($gateway_payment !== '' ? ' (' . $gateway_payment . ')' : '') . '.');
    $payment->save();
    $this->logger->notice('Payment @ref paid, receipt @receipt.', [
      '@ref' => $payment->label(),
      '@receipt' => $payment->get('receipt')->value,
    ]);
    $email = (string) $payment->get('payer_email')->value;
    if ($email !== '') {
      $this->send('payment_receipt', $email, [
        'name' => (string) $payment->get('payer_name')->value,
        'amount' => number_format($payment->amount(), 2),
        'receipt' => (string) $payment->get('receipt')->value,
        'url' => $this->receiptUrl($payment)->toString(),
      ]);
    }
  }

  /**
   * At check-in, records the online payment on the visit for the day's report.
   */
  public function onCheckIn(Booking $booking, Visit $visit): void {
    $payment = $this->paidFor($booking);
    if (!$payment || $payment->status() !== 'paid') {
      return;
    }
    $this->queue->recordPayment($visit, 'online', $payment->amount(), (string) $payment->get('receipt')->value);
    $payment->set('visit', $visit->id());
    $this->note($payment, 'Recorded on visit ' . $visit->get('token')->value . ' at check-in.');
    $payment->save();
  }

  /**
   * Tells the clinic that a paid booking was cancelled, for a refund decision.
   */
  public function onCancel(Booking $booking): void {
    $payment = $this->paidFor($booking);
    if (!$payment || $payment->status() !== 'paid') {
      return;
    }
    $this->note($payment, 'The patient cancelled the booking. Refund to be decided.');
    $payment->save();
    $this->send('refund_needed', (string) ($this->settings()->get('mail_from') ?: 'accounts@rubyhealthcarecenter.com'), [
      'ref' => $booking->label(),
      'amount' => number_format($payment->amount(), 2),
      'url' => Url::fromRoute('ruby_payments.payment', ['ruby_payment' => $payment->id()], ['absolute' => TRUE])->toString(),
    ]);
  }

  /**
   * Refunds part or all of a paid payment through its gateway.
   *
   * @throws \RuntimeException
   *   With a message for the administrator.
   */
  public function refund(Payment $payment, float $amount, string $reason): void {
    if (!in_array($payment->status(), ['paid', 'partially_refunded'], TRUE)) {
      throw new \RuntimeException('Only a paid payment can be refunded.');
    }
    $already = (float) $payment->get('refunded')->value;
    $amount = round($amount, 2);
    if ($amount <= 0 || $amount > round($payment->amount() - $already, 2)) {
      throw new \RuntimeException(sprintf('Refund between ₹1 and ₹%s.', number_format($payment->amount() - $already, 2)));
    }
    $gateway = $this->gateway((string) $payment->get('gateway')->value);
    if (!$gateway || !$gateway->isConfigured()) {
      throw new \RuntimeException('The gateway keys are not set, so the refund must be made in the gateway dashboard.');
    }
    $refund_ref = $payment->label() . '-R' . (substr_count((string) $payment->get('history')->value, 'Refunded ₹') + 1);
    $id = $gateway->refund($payment, (int) round($amount * 100), $refund_ref);
    $total = round($already + $amount, 2);
    $payment->set('refunded', $total)
      ->set('status', $total >= $payment->amount() ? 'refunded' : 'partially_refunded');
    $this->note($payment, sprintf('Refunded ₹%s (%s)%s.', number_format($amount, 2), $id ?: $refund_ref, $reason !== '' ? ': ' . $reason : ''));
    $payment->save();
    $email = (string) $payment->get('payer_email')->value;
    if ($email !== '') {
      $this->send('refund_notice', $email, [
        'name' => (string) $payment->get('payer_name')->value,
        'amount' => number_format($amount, 2),
        'receipt' => (string) $payment->get('receipt')->value,
      ]);
    }
  }

  /**
   * Handles a webhook: checks it is genuine, then re-asks the gateway.
   *
   * @return bool
   *   FALSE when the request did not come from the gateway.
   */
  public function handleWebhook(string $gateway_id, Request $request): bool {
    $gateway = $this->gateway($gateway_id);
    if (!$gateway || !$gateway->verifyWebhook($request)) {
      $this->logger->warning('A webhook for @gateway failed verification.', ['@gateway' => $gateway_id]);
      return FALSE;
    }
    preg_match_all('/RHCP-[A-Z0-9]+-[A-Z0-9]{4}/', $request->getContent(), $matches);
    foreach (array_unique($matches[0]) as $ref) {
      foreach ($this->storage()->loadByProperties(['ref' => $ref, 'gateway' => $gateway_id]) as $payment) {
        $this->refresh($payment);
      }
    }
    return TRUE;
  }

  /**
   * A payment by its patient link key.
   */
  public function byToken(string $token): ?Payment {
    if ($token === '') {
      return NULL;
    }
    $found = $this->storage()->loadByProperties(['token' => $token]);
    $payment = reset($found);
    return $payment instanceof Payment && hash_equals((string) $payment->get('token')->value, $token) ? $payment : NULL;
  }

  /**
   * The patient's receipt page.
   */
  public function receiptUrl(Payment $payment): Url {
    return Url::fromRoute('ruby_payments.receipt', ['token' => $payment->get('token')->value], ['absolute' => TRUE]);
  }

  /**
   * Whether a status re-check is allowed now (at most every 10 seconds).
   */
  public function mayRecheck(Payment $payment): bool {
    $store = $this->keyValueExpirable->get('ruby_payments_recheck');
    if ($store->get((string) $payment->id())) {
      return FALSE;
    }
    $store->setWithExpire((string) $payment->id(), 1, 10);
    return TRUE;
  }

  /**
   * Payment storage.
   */
  public function storage(): EntityStorageInterface {
    return $this->entityTypeManager->getStorage('ruby_payment');
  }

  /**
   * The next receipt number, such as RHC-2026-00042.
   */
  private function nextReceipt(): string {
    $year = (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone(new \DateTimeZone(QueueManager::TIMEZONE))->format('Y');
    $name = 'ruby_payments:receipt';
    if (!$this->lock->acquire($name, 10.0)) {
      $this->lock->wait($name, 5);
      if (!$this->lock->acquire($name, 10.0)) {
        throw new \RuntimeException('Receipt numbering is busy; please try again.');
      }
    }
    try {
      $counter = (array) $this->state->get('ruby_payments.receipt_counter', []);
      $next = (int) ($counter[$year] ?? 0) + 1;
      $counter[$year] = $next;
      $this->state->set('ruby_payments.receipt_counter', $counter);
    }
    finally {
      $this->lock->release($name);
    }
    return sprintf('RHC-%s-%05d', $year, $next);
  }

  /**
   * Adds a dated line to the payment's history (not saved).
   */
  private function note(Payment $payment, string $line): void {
    $stamp = (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone(new \DateTimeZone(QueueManager::TIMEZONE))->format('j M Y, H:i');
    $existing = trim((string) $payment->get('history')->value);
    $payment->set('history', ($existing !== '' ? $existing . "\n" : '') . '[' . $stamp . '] ' . $line);
  }

  /**
   * Sends one payment email.
   */
  private function send(string $key, string $to, array $params): void {
    $params['from'] = (string) ($this->settings()->get('mail_from') ?: 'accounts@rubyhealthcarecenter.com');
    $result = $this->mailManager->mail('ruby_payments', $key, $to, 'en', $params);
    if (empty($result['result'])) {
      $this->logger->warning('Payment email @key could not be sent.', ['@key' => $key]);
    }
  }

  /**
   * Payment settings.
   */
  private function settings(): ImmutableConfig {
    return $this->configFactory->get('ruby_payments.settings');
  }

}
