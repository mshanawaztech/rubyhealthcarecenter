<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_booking\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_booking\BookingManager;
use Drupal\ruby_booking\ContactCheck;
use Drupal\ruby_booking\Entity\Booking;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Online places, booking rules, changes, email codes and check-in.
 */
#[Group('ruby_booking')]
#[RunTestsInSeparateProcesses]
final class BookingManagerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'options', 'datetime', 'ruby_queue', 'ruby_booking'];

  /**
   * The booking manager.
   *
   * @var \Drupal\ruby_booking\BookingManager
   */
  private $bookings;

  /**
   * Tomorrow, clinic time.
   *
   * @var string
   */
  private $tomorrow;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $types = [
      'user', 'ruby_patient', 'ruby_visit', 'ruby_visit_log',
      'ruby_staff_leave', 'ruby_clinic_holiday', 'ruby_booking',
    ];
    foreach ($types as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['ruby_queue', 'ruby_booking']);
    // Morning: 2 hours x 2 patients x 1 doctor = 4 places; half online = 2.
    $this->config('ruby_queue.settings')
      ->set('patients_per_doctor_hour', 2)
      ->set('shifts.morning.start', '09:00')
      ->set('shifts.morning.end', '11:00')
      ->set('shifts.morning.doctors', 1)
      ->save();
    $this->config('ruby_booking.settings')->set('enabled', TRUE)->set('online_share', 50)->save();
    $this->bookings = $this->container->get('ruby_booking.manager');
    $today = $this->container->get('ruby_queue.manager')->today();
    $this->tomorrow = (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
  }

  /**
   * Only the online share can be booked; a cancellation frees a place.
   */
  public function testOnlineShareFillsAndFrees(): void {
    $this->assertSame(2, $this->bookings->remaining($this->tomorrow, 'morning'));
    $first = $this->book('Asha', '9876543210');
    $this->book('Ravi', '9876500000');
    $this->assertSame(0, $this->bookings->remaining($this->tomorrow, 'morning'));
    $this->assertArrayNotHasKey($this->tomorrow . '|morning', $this->bookings->slotOptions());
    try {
      $this->book('Sita', '9876511111');
      $this->fail('A full shift took another booking.');
    }
    catch (\RuntimeException $e) {
      $this->assertStringContainsString('filled up', $e->getMessage());
    }
    $this->bookings->cancel($first);
    $this->assertSame('cancelled', $first->status());
    $this->assertSame(1, $this->bookings->remaining($this->tomorrow, 'morning'));
  }

  /**
   * Reception's phone bookings use the same places, without the flood limit.
   */
  public function testPhoneBooking(): void {
    $values = [
      'first_name' => 'Caller',
      'mobile' => '',
      'visit_type' => 'general',
      'date' => $this->tomorrow,
      'shift' => 'morning',
    ];
    $booking = $this->bookings->book(['mobile' => '9800000001'] + $values, '', 'phone');
    $this->assertTrue($booking->isPhone());
    $this->assertSame(1, $this->bookings->remaining($this->tomorrow, 'morning'), 'Phone bookings take the same places.');
    // Online bookings are limited per address; phone bookings are not.
    for ($i = 2; $i <= BookingManager::BOOKINGS_PER_HOUR + 1; $i++) {
      $day = (new \DateTimeImmutable($this->tomorrow))->modify('+' . ($i - 1) . ' day')->format('Y-m-d');
      $mobile = '98000000' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
      $this->bookings->book(['mobile' => $mobile, 'date' => $day] + $values, '', 'phone');
    }
    $this->assertFalse($this->book('Asha', '9876543210')->isPhone());

    $today = $this->container->get('ruby_queue.manager')->today();
    $call = $this->booking(['booking_date' => $today, 'channel' => 'phone']);
    $this->assertSame('phone', $this->bookings->checkIn($call)->get('source')->value);
  }

  /**
   * One booking per mobile per day, a random link and a readable reference.
   */
  public function testOneBookingPerMobilePerDay(): void {
    $booking = $this->book('Asha', '+91 98765 43210');
    $this->assertSame('9876543210', $booking->get('mobile')->value);
    $this->assertMatchesRegularExpression('/^RB[A-HJ-NP-Z2-9]{6}$/', $booking->label());
    $this->assertGreaterThanOrEqual(40, strlen((string) $booking->get('token')->value));
    $this->assertSame($booking->id(), $this->bookings->loadByToken((string) $booking->get('token')->value)?->id());
    $this->assertNull($this->bookings->loadByToken('not-a-real-token-value-at-all-xxxxxxxx'));
    $this->expectException(\RuntimeException::class);
    $this->book('Asha', '9876543210');
  }

  /**
   * Moving a booking respects the places left.
   */
  public function testChange(): void {
    $this->config('ruby_queue.settings')
      ->set('shifts.evening.start', '17:00')
      ->set('shifts.evening.end', '18:00')
      ->set('shifts.evening.doctors', 1)
      ->save();
    // Evening: 1 hour x 2 x 1 = 2 places; half online = 1.
    $booking = $this->book('Asha', '9876543210');
    $this->bookings->change($booking, $this->tomorrow, 'evening');
    $this->assertSame('evening', $booking->get('shift')->value);
    $this->assertSame(0, $this->bookings->remaining($this->tomorrow, 'evening'));
    $other = $this->book('Ravi', '9876500000');
    $this->expectException(\RuntimeException::class);
    $this->bookings->change($other, $this->tomorrow, 'evening');
  }

  /**
   * Check-in registers the patient once and adds an online visit to the queue.
   */
  public function testCheckIn(): void {
    $today = $this->container->get('ruby_queue.manager')->today();
    $booking = $this->booking(['booking_date' => $today, 'email' => 'asha@example.com']);
    $visit = $this->bookings->checkIn($booking);
    $this->assertSame('online', $visit->get('source')->value);
    $this->assertSame('morning', $visit->get('shift')->value);
    $this->assertSame('checked_in', $booking->status());
    $this->assertSame($visit->id(), $booking->get('visit')->target_id);
    $patient = $visit->patient();
    $this->assertSame('9876543210', $patient->get('mobile')->value);
    $this->assertSame('asha@example.com', $patient->get('email')->value);
    $this->assertNotEmpty($patient->get('privacy_consent')->value);

    $this->expectException(\RuntimeException::class);
    $this->bookings->checkIn($booking);
  }

  /**
   * A booking for another day can't be checked in today.
   */
  public function testCheckInOnlyOnTheDay(): void {
    $booking = $this->booking(['booking_date' => $this->tomorrow]);
    $this->expectException(\RuntimeException::class);
    $this->bookings->checkIn($booking);
  }

  /**
   * Email codes work once; addresses without bookings get no email.
   */
  public function testEmailCode(): void {
    $this->booking(['email' => 'asha@example.com']);
    $this->bookings->sendCode('nobody@example.com', '10.0.0.1');
    $this->assertCount(0, $this->mails('booking_code'));

    $this->bookings->sendCode('Asha@Example.com', '10.0.0.1');
    $mails = $this->mails('booking_code');
    $this->assertCount(1, $mails);
    preg_match('/(\d{6})/', (string) $mails[0]['subject'], $match);
    $code = $match[1];
    $wrong = $code === '000000' ? '111111' : '000000';
    $this->assertFalse($this->bookings->verifyCode('asha@example.com', $wrong, '10.0.0.1'));
    $this->assertTrue($this->bookings->verifyCode('asha@example.com', $code, '10.0.0.1'));
    $this->assertFalse($this->bookings->verifyCode('asha@example.com', $code, '10.0.0.1'), 'A code works once.');
    $this->assertCount(1, $this->bookings->forEmail('ASHA@example.com'));
  }

  /**
   * A new booking's email code works once and is separate from sign-in codes.
   */
  public function testBookingCode(): void {
    $this->bookings->sendBookingCode('New@Example.com', '10.0.0.2');
    $mails = $this->mails('booking_verify');
    $this->assertCount(1, $mails, 'Sent even though the address has no bookings yet.');
    $this->assertStringNotContainsString('see your bookings', implode(' ', (array) $mails[0]['body']));
    preg_match('/(\d{6})/', (string) $mails[0]['subject'], $match);
    $code = $match[1];
    $this->assertFalse($this->bookings->verifyCode('new@example.com', $code, '10.0.0.2'), 'Not a sign-in code.');
    $this->assertTrue($this->bookings->verifyBookingCode('new@example.com', $code, '10.0.0.2'));
    $this->assertFalse($this->bookings->verifyBookingCode('new@example.com', $code, '10.0.0.2'), 'Works once.');
  }

  /**
   * Names, mobiles and emails that are made up are refused.
   */
  public function testContactCheck(): void {
    foreach (['Asha', 'K. Srinivas', "D'Souza", 'శ్రీనివాస్', 'अमित', 'محمد'] as $name) {
      $this->assertTrue(ContactCheck::nameOk($name), $name);
    }
    foreach (['A', 'Asha123', 'http://spam.example', 'a@b.com', 'www.cheap.example', 'Buy now!!'] as $name) {
      $this->assertFalse(ContactCheck::nameOk($name), $name);
    }
    $this->assertTrue(ContactCheck::mobileOk('9849012345'));
    foreach (['9999999999', '9898989898', '9876543210', '5123456789'] as $mobile) {
      $this->assertFalse(ContactCheck::mobileOk($mobile), $mobile);
    }
    $check = new ContactCheck($this->container->get('email.validator'), fn(string $domain) => $domain === 'gmail.com');
    $this->assertNull($check->emailProblem('Asha@Gmail.com'));
    $this->assertSame('disposable', $check->emailProblem('asha@mailinator.com'));
    $this->assertSame('domain', $check->emailProblem('asha@not-a-real-provider.example'));
    $this->assertSame('format', $check->emailProblem('not-an-email'));
  }

  /**
   * Confirmation emails carry the reference and link, no visit reason.
   */
  public function testConfirmationEmail(): void {
    $booking = $this->book('Asha', '9876543210', 'asha@example.com');
    $mails = $this->mails('booking_confirmed');
    $this->assertCount(1, $mails);
    $this->assertSame('asha@example.com', $mails[0]['to']);
    $body = (string) $mails[0]['body'];
    $this->assertStringContainsString($booking->label(), $body);
    $this->assertStringContainsString('/booking/' . $booking->get('token')->value, $body);
  }

  /**
   * Past bookings that never came are marked by cron.
   */
  public function testNoShows(): void {
    $yesterday = (new \DateTimeImmutable($this->container->get('ruby_queue.manager')->today()))->modify('-1 day')->format('Y-m-d');
    $old = $this->booking(['booking_date' => $yesterday]);
    $future = $this->booking(['booking_date' => $this->tomorrow, 'mobile' => '9876500000']);
    $this->assertSame(1, $this->bookings->markNoShows());
    $this->assertSame('no_show', $this->reload($old)->status());
    $this->assertSame('booked', $this->reload($future)->status());
  }

  /**
   * Past days and days beyond the window can't be booked.
   */
  public function testWindow(): void {
    $today = new \DateTimeImmutable($this->container->get('ruby_queue.manager')->today());
    $this->assertFalse($this->bookings->isBookable($today->modify('-1 day')->format('Y-m-d'), 'morning'));
    $this->assertFalse($this->bookings->isBookable($today->modify('+7 day')->format('Y-m-d'), 'morning'));
    $this->assertTrue($this->bookings->isBookable($today->modify('+6 day')->format('Y-m-d'), 'morning'));
    $this->assertFalse($this->bookings->isBookable($this->tomorrow, 'night'));
  }

  /**
   * Books tomorrow morning through the manager.
   */
  private function book(string $name, string $mobile, string $email = ''): Booking {
    return $this->bookings->book([
      'first_name' => $name,
      'last_name' => 'Test',
      'mobile' => $mobile,
      'email' => $email,
      'visit_type' => 'general',
      'date' => $this->tomorrow,
      'shift' => 'morning',
    ], '10.0.0.' . random_int(2, 250));
  }

  /**
   * Saves a booking directly, skipping the time checks.
   */
  private function booking(array $values): Booking {
    $booking = Booking::create($values + [
      'ref' => 'RB' . strtoupper(substr(md5((string) random_int(0, PHP_INT_MAX)), 0, 6)),
      'token' => bin2hex(random_bytes(24)),
      'first_name' => 'Asha',
      'last_name' => 'Test',
      'mobile' => '9876543210',
      'visit_type' => 'general',
      'booking_date' => $this->tomorrow,
      'shift' => 'morning',
      'status' => 'booked',
      'privacy_consent' => 1767000000,
    ]);
    $booking->save();
    return $booking;
  }

  /**
   * Reloads a booking from storage.
   */
  private function reload(Booking $booking): Booking {
    return $this->container->get('entity_type.manager')->getStorage('ruby_booking')->loadUnchanged($booking->id());
  }

  /**
   * Collected emails with a key.
   */
  private function mails(string $key): array {
    $all = $this->container->get('state')->get('system.test_mail_collector', []);
    return array_values(array_filter($all, fn($mail) => ($mail['key'] ?? '') === $key));
  }

  /**
   * Labels shown to patients match the stored keys; slot labels read well.
   */
  public function testLabels(): void {
    $this->assertSame(array_keys(Booking::VISIT_TYPES), array_keys(Booking::visitTypeLabels()));
    $this->assertSame(array_keys(Booking::STATUSES), array_keys(Booking::statusLabels()));
    foreach (Booking::VISIT_TYPES as $key => $label) {
      $this->assertSame($label, (string) Booking::visitTypeLabels()[$key], 'English text is unchanged.');
    }
    $bookings = $this->container->get('ruby_booking.manager');
    $today = $this->container->get('ruby_queue.manager')->today();
    $label = $bookings->slotLabel($today, 'morning');
    $this->assertStringStartsWith('Today, ', $label);
    $this->assertMatchesRegularExpression('/^Today, (Mon|Tue|Wed|Thu|Fri|Sat|Sun) \\d{1,2} [A-Z][a-z]{2}, Morning OPD \\(\\d{1,2}:\\d{2} (AM|PM) to \\d{1,2}:\\d{2} (AM|PM)\\)$/', $label);
  }

}
