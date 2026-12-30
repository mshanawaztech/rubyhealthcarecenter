<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_payments\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_booking\Entity\Booking;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Online payment for a booking: start, confirm, receipt, check-in, refund.
 */
#[Group('ruby_payments')]
#[RunTestsInSeparateProcesses]
final class PaymentManagerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'options', 'datetime', 'ruby_queue', 'ruby_booking', 'ruby_payments'];

  /**
   * The payment manager.
   *
   * @var \Drupal\ruby_payments\PaymentManager
   */
  private $payments;

  /**
   * The stand-in gateway.
   *
   * @var \Drupal\Tests\ruby_payments\Kernel\FakeGateway
   */
  private $gateway;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $types = [
      'user', 'ruby_patient', 'ruby_visit', 'ruby_visit_log',
      'ruby_staff_leave', 'ruby_clinic_holiday', 'ruby_booking', 'ruby_payment',
    ];
    foreach ($types as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['ruby_queue', 'ruby_booking', 'ruby_payments']);
    $this->config('ruby_payments.settings')
      ->set('booking_payments', TRUE)
      ->set('consultation_fee', 300)
      ->set('online_discount', 10)
      ->set('gateways', ['fake'])
      ->save();
    $this->payments = $this->container->get('ruby_payments.manager');
    $this->gateway = new FakeGateway();
    $this->payments->addGateway($this->gateway);
  }

  /**
   * The discount applies and the amount is whole rupees.
   */
  public function testAmount(): void {
    $this->assertSame(270.0, $this->payments->onlineAmount());
    $this->assertTrue($this->payments->bookingPaymentsOn());
  }

  /**
   * A payment is paid only after the gateway confirms it.
   */
  public function testPaidOnlyWhenTheGatewaySaysSo(): void {
    $booking = $this->booking(['email' => 'asha@example.com']);
    $url = $this->payments->startForBooking($booking, 'fake');
    $this->assertStringStartsWith('https://pay.example.com/RHCP-', $url);
    $payment = $this->payments->forBooking($booking)[array_key_first($this->payments->forBooking($booking))];
    $this->assertSame('pending', $payment->status());
    $this->assertSame(270.0, $payment->amount());

    $this->payments->refresh($payment);
    $this->assertNull($this->payments->paidFor($booking));

    $this->gateway->answer = 'paid';
    $payment = $this->payments->refresh($payment);
    $this->assertSame('paid', $payment->status());
    $this->assertMatchesRegularExpression('/^RHC-\d{4}-00001$/', (string) $payment->get('receipt')->value);
    $this->assertSame('pay_123', $payment->get('gateway_payment')->value);
    $this->assertCount(1, $this->mails('payment_receipt'));

    $this->expectException(\RuntimeException::class);
    $this->payments->startForBooking($booking, 'fake');
  }

  /**
   * Only switched-on gateways can be used.
   */
  public function testUnknownGatewayRefused(): void {
    $this->expectException(\RuntimeException::class);
    $this->payments->startForBooking($this->booking(), 'razorpay');
  }

  /**
   * Check-in records the online payment on the visit for the day's report.
   */
  public function testCheckInRecordsPayment(): void {
    $today = $this->container->get('ruby_queue.manager')->today();
    $booking = $this->booking(['booking_date' => $today]);
    $this->pay($booking);
    $visit = $this->container->get('ruby_booking.manager')->checkIn($booking);
    $this->assertSame('online', $visit->get('payment_method')->value);
    $this->assertEquals(270, (float) $visit->get('fee')->value);
    $this->assertSame($visit->id(), $this->payments->paidFor($booking)->get('visit')->target_id);
  }

  /**
   * Refunds go through the gateway, partly or fully, never beyond the amount.
   */
  public function testRefunds(): void {
    $payment = $this->pay($this->booking(['email' => 'asha@example.com']));
    $this->payments->refund($payment, 100, 'Partial');
    $this->assertSame('partially_refunded', $payment->status());
    $this->payments->refund($payment, 170, 'Rest');
    $this->assertSame('refunded', $payment->status());
    $this->assertSame([10000, 17000], $this->gateway->refunds);
    $this->assertCount(2, $this->mails('refund_notice'));
    $this->expectException(\RuntimeException::class);
    $this->payments->refund($payment, 1, 'Too much');
  }

  /**
   * A cancelled paid booking alerts the clinic to decide on a refund.
   */
  public function testCancelPaidBooking(): void {
    $booking = $this->booking();
    $this->pay($booking);
    $this->container->get('ruby_booking.manager')->cancel($booking);
    $this->assertCount(1, $this->mails('refund_needed'));
  }

  /**
   * Webhooks must be genuine; then the payment is re-checked with the gateway.
   */
  public function testWebhook(): void {
    $booking = $this->booking();
    $this->payments->startForBooking($booking, 'fake');
    $payment = current($this->payments->forBooking($booking));
    $this->gateway->answer = 'paid';
    $body = json_encode(['event' => 'paid', 'reference' => $payment->label()]);

    $forged = Request::create('/payments/webhook/fake', 'POST', [], [], [], ['HTTP_X_FAKE_SIGNATURE' => 'bad'], $body);
    $this->assertFalse($this->payments->handleWebhook('fake', $forged));
    $this->assertNull($this->payments->paidFor($booking));

    $genuine = Request::create('/payments/webhook/fake', 'POST', [], [], [], ['HTTP_X_FAKE_SIGNATURE' => 'good'], $body);
    $this->assertTrue($this->payments->handleWebhook('fake', $genuine));
    $this->assertNotNull($this->payments->paidFor($booking));
  }

  /**
   * Starts and confirms a payment for a booking.
   */
  private function pay(Booking $booking) {
    $this->payments->startForBooking($booking, 'fake');
    $this->gateway->answer = 'paid';
    $payment = $this->payments->refresh(current($this->payments->forBooking($booking)));
    $this->gateway->answer = 'pending';
    return $payment;
  }

  /**
   * Saves a booking for tomorrow.
   */
  private function booking(array $values = []): Booking {
    $tomorrow = (new \DateTimeImmutable($this->container->get('ruby_queue.manager')->today()))->modify('+1 day')->format('Y-m-d');
    $booking = Booking::create($values + [
      'ref' => 'RB' . strtoupper(substr(md5((string) random_int(0, PHP_INT_MAX)), 0, 6)),
      'token' => bin2hex(random_bytes(24)),
      'first_name' => 'Asha',
      'last_name' => 'Test',
      'mobile' => '9876543210',
      'visit_type' => 'general',
      'booking_date' => $tomorrow,
      'shift' => 'morning',
      'status' => 'booked',
      'privacy_consent' => 1767000000,
    ]);
    $booking->save();
    return $booking;
  }

  /**
   * Collected emails with a key.
   */
  private function mails(string $key): array {
    $all = $this->container->get('state')->get('system.test_mail_collector', []);
    return array_values(array_filter($all, fn($mail) => ($mail['key'] ?? '') === $key));
  }

}
