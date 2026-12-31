<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_queue\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\QueueManager;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tokens, status rules, capacity, patient search and the audit trail.
 */
#[Group('ruby_queue')]
#[RunTestsInSeparateProcesses]
final class QueueManagerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'options', 'datetime', 'ruby_queue'];

  /**
   * The queue service.
   *
   * @var \Drupal\ruby_queue\QueueManager
   */
  private $queue;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('ruby_patient');
    $this->installEntitySchema('ruby_visit');
    $this->installEntitySchema('ruby_visit_log');
    $this->installEntitySchema('ruby_staff_leave');
    $this->installEntitySchema('ruby_clinic_holiday');
    $this->installConfig(['ruby_queue']);
    $this->queue = $this->container->get('ruby_queue.manager');
  }

  /**
   * A full shift turns new patients into squeeze-ins and says so in the log.
   */
  public function testFullShiftAddsSqueezeIns(): void {
    $this->config('ruby_queue.settings')
      ->set('patients_per_doctor_hour', 2)
      ->set('shifts.morning.start', '09:00')
      ->set('shifts.morning.end', '10:00')
      ->set('shifts.morning.doctors', 1)
      ->save();
    $this->assertSame(2, $this->queue->capacity('morning'));
    $first = $this->queue->addToQueue($this->patient('Asha', '9876543210'), ['shift' => 'morning']);
    $second = $this->queue->addToQueue($this->patient('Ravi', '9876500000'), ['shift' => 'morning']);
    $third = $this->queue->addToQueue($this->patient('Sita', '9876511111'), ['shift' => 'morning']);
    $this->assertFalse((bool) $first->get('squeeze_in')->value);
    $this->assertFalse((bool) $second->get('squeeze_in')->value);
    $this->assertTrue((bool) $third->get('squeeze_in')->value);
    $this->assertSame(3, $this->queue->shiftCount($this->queue->today(), 'morning'));

    // A cancellation frees a place again.
    $this->queue->moveTo($first, 'cancelled');
    $fourth = $this->queue->addToQueue($this->patient('Gita', '9876522222'), ['shift' => 'morning']);
    $this->assertTrue((bool) $fourth->get('squeeze_in')->value, 'Still full: two places, two visits that are not cancelled.');

    $logs = $this->container->get('entity_type.manager')->getStorage('ruby_visit_log')
      ->loadByProperties(['visit' => $third->id(), 'action' => 'added']);
    $this->assertSame('squeeze-in (shift full)', reset($logs)->get('details')->value);
  }

  /**
   * Capacity follows the shift's times and doctors.
   */
  public function testCapacityFromShiftTimes(): void {
    // Defaults: 09:00 to 13:00, one doctor, 10 per doctor-hour.
    $this->assertSame(40, $this->queue->capacity('morning'));
    $this->config('ruby_queue.settings')
      ->set('shifts.evening.start', '17:30')
      ->set('shifts.evening.end', '20:00')
      ->set('shifts.evening.doctors', 2)
      ->save();
    $this->assertSame(50, $this->queue->capacity('evening'));
  }

  /**
   * Approved leave removes the doctor from a configured weekly shift.
   */
  public function testApprovedLeaveClosesDoctorShift(): void {
    Role::create(['id' => 'doctor', 'label' => 'Doctor'])->save();
    $doctor = User::create([
      'name' => 'Doctor User',
      'status' => 1,
      'roles' => ['doctor'],
    ]);
    $doctor->save();
    $weekday = (int) (new \DateTimeImmutable($this->queue->today(), new \DateTimeZone(QueueManager::TIMEZONE)))->format('N');
    $this->config('ruby_queue.settings')
      ->set('use_weekly_roster', TRUE)
      ->set("weekly_roster.$weekday.morning", [$doctor->id()])
      ->save();
    $this->container->get('entity_type.manager')->getStorage('ruby_staff_leave')->create([
      'staff' => $doctor->id(),
      'start_date' => $this->queue->today(),
      'end_date' => $this->queue->today(),
      'reason' => 'Test leave',
      'status' => 'approved',
    ])->save();

    $this->assertSame(0, $this->queue->capacity('morning', $this->queue->today()));
  }

  /**
   * A clinic holiday closes capacity and prevents manual queue registration.
   */
  public function testHolidayClosesShiftCapacity(): void {
    $this->container->get('entity_type.manager')->getStorage('ruby_clinic_holiday')->create([
      'holiday_date' => $this->queue->today(),
      'label' => 'Clinic holiday',
    ])->save();
    $this->assertSame(0, $this->queue->capacity('morning', $this->queue->today()));
    $this->expectException(\RuntimeException::class);
    $this->queue->addToQueue($this->patient('Asha', '9876543210'), ['shift' => 'morning']);
  }

  /**
   * The wait grows with the queue and shrinks with more doctors.
   */
  public function testWaitEstimate(): void {
    $this->assertSame(8, $this->queue->averageConsultMinutes(), 'Uses the setting until 20 consultations are timed.');
    foreach (['9876500011', '9876500012', '9876500013'] as $i => $mobile) {
      $this->queue->addToQueue($this->patient('P' . $i, $mobile), ['shift' => 'morning']);
    }
    $today = $this->queue->today();
    $this->assertSame(3, $this->queue->waitingCount($today, 'morning'));
    $this->assertSame(24, $this->queue->waitMinutes($today, 'morning'));
    $this->config('ruby_queue.settings')->set('shifts.morning.doctors', 2)->save();
    $this->assertSame(16, $this->queue->waitMinutes($today, 'morning'));
  }

  /**
   * The waiting-room screen gets token numbers only.
   */
  public function testMonitorShowsNoPersonalData(): void {
    $patient = $this->patient('Lakshmi', '9876543210');
    $visit = $this->queue->addToQueue($patient, []);
    $json = json_encode($this->queue->monitorState());
    $this->assertStringContainsString($visit->get('token')->value, $json);
    $this->assertStringNotContainsString('Lakshmi', $json);
    $this->assertStringNotContainsString('Rao', $json);
    $this->assertStringNotContainsString('3210', $json);
  }

  /**
   * The website line is off by default and shows only during a shift.
   */
  public function testPublicStatus(): void {
    $this->assertFalse($this->queue->publicStatus()['show']);

    $this->config('ruby_queue.settings')->set('show_public_wait', TRUE)->save();
    $this->queue->addToQueue($this->patient('Asha', '9876543210'), ['shift' => 'morning']);
    $at = fn(string $time) => (new \DateTimeImmutable($this->queue->today() . ' ' . $time, new \DateTimeZone('Asia/Kolkata')))->getTimestamp();

    $during = $this->queue->publicStatus($at('10:00'));
    $this->assertTrue($during['show']);
    $this->assertSame('morning', $during['shift']);
    $this->assertSame(1, $during['waiting']);
    $this->assertSame(8, $during['wait_minutes']);
    $this->assertStringNotContainsString('Asha', json_encode($during));

    $this->assertFalse($this->queue->publicStatus($at('14:00'))['show'], 'Hidden between shifts.');
    $this->assertFalse($this->queue->publicStatus($at('07:00'))['show'], 'Hidden before opening.');
  }

  /**
   * Creates an unsaved patient.
   */
  private function patient(string $first, string $mobile): Patient {
    return Patient::create(['first_name' => $first, 'last_name' => 'Rao', 'mobile' => $mobile]);
  }

  /**
   * Tokens count up from RHC001 within a day.
   */
  public function testTokensCountUp(): void {
    $a = $this->queue->addToQueue($this->patient('Asha', '9876543210'), []);
    $b = $this->queue->addToQueue($this->patient('Ravi', '9876500000'), ['squeeze_in' => TRUE]);
    $this->assertSame('RHC001', $a->get('token')->value);
    $this->assertSame('RHC002', $b->get('token')->value);
    $this->assertTrue((bool) $b->get('squeeze_in')->value);
    $this->assertSame($this->queue->today(), $a->get('visit_date')->value);
  }

  /**
   * A patient can't hold two places in today's queue.
   */
  public function testNoDuplicateActiveVisit(): void {
    $patient = $this->patient('Asha', '9876543210');
    $this->queue->addToQueue($patient, []);
    $this->expectException(\RuntimeException::class);
    $this->queue->addToQueue($patient, []);
  }

  /**
   * Only allowed status changes go through, and each is logged.
   */
  public function testStatusRules(): void {
    $visit = $this->queue->addToQueue($this->patient('Asha', '9876543210'), []);
    $this->assertFalse($this->queue->moveTo($visit, 'completed'), 'Arrived cannot jump to completed.');
    $this->assertTrue($this->queue->moveTo($visit, 'called'));
    $this->assertTrue($this->queue->moveTo($visit, 'with_doctor'));
    $this->assertTrue($this->queue->moveTo($visit, 'completed'));
    $this->assertFalse($this->queue->moveTo($visit, 'waiting'), 'Completed is final.');

    $logs = \Drupal::entityTypeManager()->getStorage('ruby_visit_log')->loadByProperties(['visit' => $visit->id()]);
    // "added" plus three status changes; refused changes are not logged.
    $this->assertCount(4, $logs);
  }

  /**
   * Calling a patient sends the previously called one back to waiting.
   */
  public function testOneCalledPerShift(): void {
    $a = $this->queue->addToQueue($this->patient('Asha', '9876543210'), ['shift' => 'morning']);
    $b = $this->queue->addToQueue($this->patient('Ravi', '9876500000'), ['shift' => 'morning']);
    $this->queue->moveTo($a, 'called');
    $this->queue->moveTo($b, 'called');
    $a = \Drupal::entityTypeManager()->getStorage('ruby_visit')->loadUnchanged($a->id());
    $this->assertSame('waiting', $a->status());
    $this->assertSame('called', $b->status());
  }

  /**
   * Search finds patients by full or partial mobile number and by name.
   */
  public function testFindPatients(): void {
    $this->queue->addToQueue($this->patient('Asha', '9876543210'), []);
    $this->assertCount(1, $this->queue->findPatients('+91 98765 43210'));
    $this->assertCount(1, $this->queue->findPatients('43210'));
    $this->assertCount(1, $this->queue->findPatients('ash'));
    $this->assertCount(0, $this->queue->findPatients('Kiran'));
    $this->assertCount(1, $this->queue->findPatients('Asha Rao'), 'First name and surname together.');
    $this->assertCount(1, $this->queue->findPatients('rao  asha'), 'Either order, extra spaces.');
    $this->assertCount(0, $this->queue->findPatients('Asha Reddy'), 'Every word must match.');
    $this->assertSame('9876543210', Patient::normaliseMobile('+91-98765 43210'));
  }

}
