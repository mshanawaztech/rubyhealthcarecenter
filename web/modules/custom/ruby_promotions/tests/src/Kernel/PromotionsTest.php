<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_promotions\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_promotions\Entity\Promotion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Launch offer and promo codes: limits, expiry, once per patient, release.
 */
#[Group('ruby_promotions')]
#[RunTestsInSeparateProcesses]
final class PromotionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'options', 'datetime',
    'ruby_queue', 'ruby_booking', 'ruby_payments', 'ruby_promotions',
  ];

  /**
   * The offers service.
   *
   * @var \Drupal\ruby_promotions\PromotionManager
   */
  private $promotions;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $types = [
      'user', 'ruby_patient', 'ruby_visit', 'ruby_visit_log', 'ruby_staff_leave',
      'ruby_clinic_holiday', 'ruby_booking', 'ruby_payment', 'ruby_promotion', 'ruby_promotion_use',
    ];
    foreach ($types as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['ruby_queue', 'ruby_booking', 'ruby_payments']);
    $this->config('ruby_payments.settings')->set('consultation_fee', 300)->save();
    $this->promotions = $this->container->get('ruby_promotions.manager');
    $this->promotions->seedLaunchOffer();
  }

  /**
   * The launch offer: 10% off, once per mobile, first 100, places released.
   */
  public function testLaunchOffer(): void {
    $offer = $this->promotions->automatic('online');
    $this->assertNotNull($offer);
    $this->assertSame('10% off', $offer->describe());
    $this->assertNull($this->promotions->automatic('desk'), 'The launch offer is for online bookings only.');
    $this->promotions->seedLaunchOffer();
    $this->assertCount(1, Promotion::loadMultiple(), 'Seeding twice makes one offer.');

    $booking = $this->booking('9876543210');
    $this->assertNotNull($this->promotions->redeem($offer, 'online', '9876543210', $booking));
    $this->assertSame(270.0, $this->promotions->dueFor($booking));
    $this->assertSame(99, $this->promotions->remaining($offer));
    $this->assertNull($this->promotions->redeem($offer, 'online', '+91 98765 43210', $this->booking('9876543210')), 'Once per mobile number.');

    $this->promotions->release($booking);
    $this->assertSame(100, $this->promotions->remaining($offer), 'A cancelled booking gives its place back.');
    $this->assertSame(300.0, $this->promotions->dueFor($booking));

    $offer->set('max_uses', 1)->save();
    $this->assertNotNull($this->promotions->redeem($offer, 'online', '9000000001', $this->booking('9000000001')));
    $this->assertSame('This offer has been fully used.', $this->promotions->problem($offer, 'online', '9000000002'));
    $this->assertNull($this->promotions->automatic('online'), 'A full offer is no longer offered.');
  }

  /**
   * Promo codes: case, expiry, where they work, and soft removal.
   */
  public function testPromoCodes(): void {
    $now = $this->container->get('datetime.time')->getRequestTime();
    $code = Promotion::create([
      'label' => 'Health camp offer',
      'code' => 'CAMP50',
      'kind' => 'amount',
      'value' => 50,
      'channel' => 'desk',
      'expires' => $now + 10 * 86400,
    ]);
    $code->save();
    $found = $this->promotions->byCode(' camp50 ');
    $this->assertSame((int) $code->id(), (int) $found->id());
    $this->assertSame(50.0, $found->discountOn(300));
    $this->assertNull($this->promotions->problem($found, 'desk', '9876543210'));
    $this->assertSame('This code can only be used at the clinic.', $this->promotions->problem($found, 'online'), 'A desk-only code is refused online.');

    $found->set('expires', $now - 1)->save();
    $this->assertSame('This code has expired.', $this->promotions->problem($found, 'desk'));

    $this->promotions->remove($found);
    $this->assertNull($this->promotions->byCode('CAMP50'), 'A removed code stops working.');
    $this->assertCount(1, $this->promotions->all(TRUE), 'It is kept to restore.');
    $this->promotions->restore($found);
    $this->assertNotNull($this->promotions->byCode('CAMP50'));
  }

  /**
   * Check-in puts the offer price on the visit; online payment uses it too.
   */
  public function testCheckInAndOnlineAmount(): void {
    $booking = $this->booking('9876543210');
    $booking->set('booking_date', $this->container->get('ruby_queue.manager')->today())->save();
    $this->promotions->redeem($this->promotions->automatic('online'), 'online', '9876543210', $booking);
    $this->assertSame(270.0, $this->container->get('ruby_payments.manager')->amountForBooking($booking));

    $visit = $this->container->get('ruby_booking.manager')->checkIn($booking);
    $this->assertSame(270.0, (float) $visit->get('fee')->value);
    $this->assertSame((int) $visit->id(), (int) $this->promotions->forBooking($booking)->get('visit')->target_id);
  }

  /**
   * Referral codes: friends only, first visit only, and a thank-you code.
   */
  public function testReferral(): void {
    $code = $this->promotions->referralCodeFor('9876543210');
    $this->assertMatchesRegularExpression('/^RUBY[A-Z2-9]{4,}$/', $code->code());
    $this->assertSame((int) $code->id(), (int) $this->promotions->referralCodeFor('+91 98765 43210')->id(), 'One code per patient.');
    $this->assertSame(50.0, $code->discountOn(500));
    $this->assertNotContains((int) $code->id(), array_keys($this->promotions->all()), 'Not listed with the clinic offers.');

    $this->assertSame('You cannot use your own referral code. Share it with a friend.', $this->promotions->problem($code, 'online', '9876543210'));
    $this->assertNull($this->promotions->problem($code, 'online', '9000000009'));
    $this->assertNotNull($this->promotions->redeem($code, 'online', '9000000009', $this->booking('9000000009')));

    $thanks = array_values(array_filter(Promotion::loadMultiple(), fn($p) => $p->get('only_mobile')->value === '9876543210'));
    $this->assertCount(1, $thanks, 'The referrer gets a thank-you code.');
    $this->assertSame('This code is for another patient.', $this->promotions->problem($thanks[0], 'desk', '9000000009'));
    $this->assertNull($this->promotions->problem($thanks[0], 'desk', '9876543210'));
    $this->assertSame(['codes' => 1, 'friends' => 1, 'thanks' => 1], $this->promotions->referralStats());
  }

  /**
   * A booking for tomorrow.
   */
  private function booking(string $mobile): Booking {
    $tomorrow = (new \DateTimeImmutable($this->container->get('ruby_queue.manager')->today()))->modify('+1 day')->format('Y-m-d');
    $booking = Booking::create([
      'ref' => 'RB' . strtoupper(substr(md5((string) random_int(0, PHP_INT_MAX)), 0, 6)),
      'token' => bin2hex(random_bytes(24)),
      'first_name' => 'Asha',
      'mobile' => $mobile,
      'visit_type' => 'general',
      'booking_date' => $tomorrow,
      'shift' => 'morning',
      'status' => 'booked',
      'privacy_consent' => 1767000000,
    ]);
    $booking->save();
    return $booking;
  }

}
