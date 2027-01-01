<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_summary\Kernel;

use Drupal\Core\Test\AssertMailTrait;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_summary\DailySummary;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The nightly summary: counts only, sent once, never without recipients.
 */
#[Group('ruby_summary')]
#[RunTestsInSeparateProcesses]
final class DailySummaryTest extends KernelTestBase {

  use AssertMailTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'options', 'datetime', 'ruby_queue', 'ruby_booking', 'ruby_summary'];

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
    $this->installConfig(['ruby_queue', 'ruby_booking', 'ruby_summary']);
  }

  /**
   * Counts visits, collections and bookings, with no names in the email.
   */
  public function testFiguresAndNoNames(): void {
    $queue = $this->container->get('ruby_queue.manager');
    $today = $queue->today();
    $visit = $queue->addToQueue(Patient::create(['first_name' => 'Secretname', 'mobile' => '9876543210']), []);
    $queue->recordPayment($visit, 'cash', 500);
    $queue->addToQueue(Patient::create(['first_name' => 'Other', 'mobile' => '9876500000']), ['source' => 'phone']);
    $tomorrow = (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
    Booking::create([
      'ref' => 'RBAAAAAA',
      'token' => bin2hex(random_bytes(24)),
      'first_name' => 'Secretname',
      'mobile' => '9876543210',
      'visit_type' => 'general',
      'booking_date' => $tomorrow,
      'shift' => 'evening',
      'status' => 'booked',
      'channel' => 'phone',
    ])->save();

    $summary = $this->container->get('ruby_summary.summary');
    $f = $summary->figures($today);
    $this->assertSame(2, $f['visits']);
    $this->assertSame(1, $f['source']['phone']);
    $this->assertSame(500.0, $f['collected']);
    $this->assertSame(1, $f['made_phone']);
    $this->assertSame(1, $f['tomorrow']['evening']);

    $text = implode("\n", $summary->message($today)['lines']);
    $this->assertStringContainsString('Collected: ₹500 (cash ₹500).', $text);
    $this->assertStringNotContainsString('Secretname', $text);
    $this->assertStringNotContainsString('9876543210', $text);
  }

  /**
   * Nothing goes out without recipients; with them, once a day after the time.
   */
  public function testSentOnceAfterTheTime(): void {
    $summary = $this->container->get('ruby_summary.summary');
    $this->config('ruby_summary.settings')->set('send_after', '00:00')->save();
    $this->assertFalse($summary->sendIfDue(), 'No recipients, no email.');
    $this->assertCount(0, $this->getMails());

    $this->config('ruby_summary.settings')->set('recipients', 'owner@example.com, not-an-address')->save();
    $this->assertSame(['owner@example.com'], $summary->recipients());
    $summary->sendIfDue();
    $this->assertCount(1, $this->getMails(['key' => 'daily']));
    $this->assertFalse($summary->sendIfDue(), 'Only once a day.');
    $this->assertCount(1, $this->getMails(['key' => 'daily']));
    $this->assertSame($this->container->get('ruby_queue.manager')->today(), $this->container->get('state')->get(DailySummary::LAST_SENT));
  }

}
