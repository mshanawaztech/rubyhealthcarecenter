<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_care\Kernel;

use Drupal\Core\Test\AssertMailTrait;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_care\Entity\CarePlan;
use Drupal\ruby_care\Entity\Package;
use Drupal\ruby_care\Entity\Reading;
use Drupal\ruby_care\Entity\VaccineCard;
use Drupal\ruby_care\Entity\Vaccination;
use Drupal\ruby_care\VaccineSchedule;
use Drupal\ruby_queue\Entity\Patient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Check-up recalls, the vaccination schedule and check-up packages.
 */
#[Group('ruby_care')]
#[RunTestsInSeparateProcesses]
final class CareTest extends KernelTestBase {

  use AssertMailTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'options', 'datetime', 'ruby_queue', 'ruby_booking', 'ruby_care'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $types = [
      'user', 'ruby_patient', 'ruby_visit', 'ruby_visit_log', 'ruby_staff_leave', 'ruby_clinic_holiday',
      'ruby_booking', 'ruby_care_reading', 'ruby_care_plan', 'ruby_vaccination', 'ruby_vaccine_card',
      'ruby_package', 'ruby_package_booking',
    ];
    foreach ($types as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['ruby_queue', 'ruby_booking']);
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Status per dose follows the date of birth and the doses given.
   */
  public function testSchedule(): void {
    $rows = VaccineSchedule::forChild('2026-01-01', '2026-03-10', ['bcg' => '2026-01-01', 'opv_0' => '2026-01-01']);
    $status = array_column($rows, 'status', 'key');
    $this->assertSame('given', $status['bcg']);
    $this->assertSame('overdue', $status['hepb_1'], 'Birth dose of Hepatitis B not given.');
    $this->assertSame('due', $status['dtp_1'], 'Due from 6 weeks, not yet late.');
    $this->assertSame('due', $status['dtp_2'], 'Due from 10 weeks: within 14 days.');
    $this->assertSame('upcoming', $status['mmr_1']);
    $this->assertSame('2026-10-02', array_column($rows, 'due', 'key')['mmr_1'], 'MMR 1 from 9 months (274 days).');
    $this->assertCount(count(VaccineSchedule::DOSES), $rows);
  }

  /**
   * Seeing a patient on a plan moves the next check-up; HbA1c recall.
   */
  public function testPlanAndHba1c(): void {
    $queue = $this->container->get('ruby_queue.manager');
    $care = $this->container->get('ruby_care.care');
    $today = $queue->today();
    $patient = Patient::create(['first_name' => 'Asha', 'mobile' => '9876500011']);
    $patient->save();
    CarePlan::create(['patient' => $patient->id(), 'diabetes' => TRUE, 'every_months' => 3, 'next_check' => $today])->save();
    $this->assertTrue($care->hba1cDue($patient), 'No HbA1c yet.');
    Reading::create([
      'patient' => $patient->id(),
      'kind' => 'hba1c',
      'value' => 7.2,
      'taken_on' => (new \DateTimeImmutable($today))->modify('-1 month')->format('Y-m-d'),
    ])->save();
    $this->assertFalse($care->hba1cDue($patient), 'Taken a month ago.');

    $visit = $queue->addToQueue($patient, []);
    foreach (['called', 'with_doctor', 'completed'] as $status) {
      $queue->moveTo($visit, $status);
    }
    $expected = (new \DateTimeImmutable($today))->modify('+3 month')->format('Y-m-d');
    $this->assertSame($expected, $care->plan($patient)->get('next_check')->value);
  }

  /**
   * Reminders go 3 days ahead, name nothing medical, skip booked patients.
   */
  public function testReminders(): void {
    $care = $this->container->get('ruby_care.care');
    $today = $this->container->get('ruby_queue.manager')->today();
    $in3 = (new \DateTimeImmutable($today))->modify('+3 day')->format('Y-m-d');

    $plan_patient = Patient::create(['first_name' => 'Ravi', 'mobile' => '9876500012', 'email' => 'ravi@example.com']);
    $plan_patient->save();
    CarePlan::create(['patient' => $plan_patient->id(), 'bp' => TRUE, 'next_check' => $in3])->save();
    $booked = Patient::create(['first_name' => 'Sara', 'mobile' => '9876500013', 'email' => 'sara@example.com']);
    $booked->save();
    CarePlan::create(['patient' => $booked->id(), 'bp' => TRUE, 'next_check' => $in3])->save();
    Booking::create([
      'ref' => 'RBCARE01',
      'token' => bin2hex(random_bytes(24)),
      'first_name' => 'Sara',
      'mobile' => '9876500013',
      'visit_type' => 'general',
      'booking_date' => $in3,
      'shift' => 'morning',
      'status' => 'booked',
    ])->save();
    $this->assertSame(1, $care->sendCheckUpReminders($today), 'Only the patient without a booking.');

    // A child whose MMR 1 is due in 3 days, and the same child's card off.
    $child = Patient::create(['first_name' => 'Zoya', 'mobile' => '9876500014', 'email' => 'parent@example.com']);
    $child->save();
    $birth = (new \DateTimeImmutable($in3))->modify('-274 day')->format('Y-m-d');
    VaccineCard::create(['patient' => $child->id(), 'birth_date' => $birth])->save();
    $this->assertSame(1, $care->sendVaccinationReminders($today));
    $mail = $this->getMails(['key' => 'vaccination'])[0];
    $this->assertStringNotContainsString('MMR', (string) $mail['body'], 'No vaccine named in the email.');
    $this->assertStringNotContainsString('MMR', (string) $mail['subject']);

    Vaccination::create(['patient' => $child->id(), 'dose' => 'mmr_1', 'given_on' => $today])->save();
    $due_in3 = array_filter($care->schedule($child), fn($r) => $r['due'] === $in3 && $r['status'] !== 'given');
    $this->assertSame([], array_values($due_in3), 'Given early: nothing left for that day.');
  }

  /**
   * A package is kept with its booking price; removed packages are hidden.
   */
  public function testPackages(): void {
    $care = $this->container->get('ruby_care.care');
    $package = Package::create(['label' => 'Diabetes check', 'includes' => "Consultation\nHbA1c", 'price' => 999]);
    $package->save();
    $booking = Booking::create([
      'ref' => 'RBPKG001',
      'token' => bin2hex(random_bytes(24)),
      'first_name' => 'Imran',
      'mobile' => '9876500015',
      'visit_type' => 'general',
      'booking_date' => $this->container->get('ruby_queue.manager')->today(),
      'shift' => 'morning',
      'status' => 'booked',
    ]);
    $booking->save();
    $care->setPackage($booking, $package);
    $package->set('price', 1299)->save();
    $this->assertSame(999.0, (float) $care->packageFor($booking)->get('price')->value, 'The price on the day is kept.');
    $this->assertCount(1, $care->upcomingPackageBookings());

    $amount = 500.0;
    ruby_care_ruby_payments_booking_amount_alter($amount, $booking);
    $this->assertSame(999.0, $amount, 'Online payment is the package price.');

    $this->assertCount(1, $care->packages(FALSE, TRUE));
    $care->toggle('package', (int) $package->id(), TRUE);
    $this->assertCount(0, $care->packages(FALSE, TRUE));
    $this->assertCount(1, $care->packages(TRUE), 'Removed, can be restored.');
    $care->toggle('package', (int) $package->id(), FALSE);
    $this->assertCount(1, $care->packages());
  }

}
