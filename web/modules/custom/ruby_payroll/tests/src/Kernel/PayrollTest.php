<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_payroll\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_clinic\Entity\Consultation;
use Drupal\ruby_payroll\Entity\PayAdjustment;
use Drupal\ruby_payroll\Entity\PayProfile;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\StaffAttendance;
use Drupal\ruby_queue\Entity\StaffLeaveRequest;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The pay sheet: fixed pay, share above target, attendance, one-off amounts.
 */
#[Group('ruby_payroll')]
#[RunTestsInSeparateProcesses]
final class PayrollTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'text', 'filter', 'node', 'options', 'datetime',
    'ruby_queue', 'ruby_clinic', 'ruby_payroll',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $types = [
      'ruby_patient', 'ruby_visit', 'ruby_visit_log', 'ruby_consultation', 'ruby_clinic_holiday',
      'ruby_staff_leave', 'ruby_staff_attendance', 'ruby_pay_profile', 'ruby_pay_adjustment',
    ];
    foreach ($types as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['ruby_queue', 'ruby_clinic']);
    $this->createUser();
  }

  /**
   * A senior doctor: fixed pay plus a share of fees above the target.
   */
  public function testSheetAndExports(): void {
    $payroll = $this->container->get('ruby_payroll.manager');
    $queue = $this->container->get('ruby_queue.manager');
    $today = $queue->today();
    $month = substr($today, 0, 7);
    $doctor = $this->createUser();

    // Two paid visits of ₹500 and one free visit for this doctor.
    foreach (['cash', 'upi', 'free'] as $i => $method) {
      $visit = $queue->addToQueue(Patient::create(['first_name' => 'P' . $i, 'mobile' => '98765432' . $i . $i]), []);
      $queue->recordPayment($visit, $method, $method === 'free' ? 0 : 500);
      Consultation::create([
        'visit' => $visit->id(),
        'patient' => $visit->get('patient')->target_id,
        'doctor' => $doctor->id(),
        'status' => 'final',
      ])->save();
    }
    StaffAttendance::create(['staff' => $doctor->id(), 'attendance_date' => $today, 'check_in' => 1767000000])->save();
    StaffLeaveRequest::create([
      'staff' => $doctor->id(),
      'start_date' => $month . '-01',
      'end_date' => $month . '-02',
      'status' => 'approved',
    ])->save();

    $profile = PayProfile::create([
      'name' => 'Dr Senior',
      'job_title' => 'Senior doctor',
      'account' => $doctor->id(),
      'employee_id' => 'EMP001',
      'monthly_salary' => 80000,
      'share_target' => 600,
      'share_percent' => 50,
    ]);
    $profile->save();
    PayProfile::create([
      'name' => 'Ward Boy',
      'job_title' => 'Ward boy',
      'employee_id' => 'EMP009',
      'monthly_salary' => 12000,
    ])->save();
    foreach ([1000 => 'Festival bonus', 300 => 'Removed one'] as $amount => $note) {
      PayAdjustment::create(['profile' => $profile->id(), 'month' => $month, 'amount' => $amount, 'note' => $note])->save();
    }
    $removed = PayAdjustment::loadMultiple();
    $payroll->remove('adjustment', (int) array_key_last($removed));

    $row = $payroll->sheet($month)[(int) $profile->id()];
    $this->assertSame(1000.0, $row['fees'], 'Free visits count nothing.');
    $this->assertSame(200.0, $row['share'], '50% of the ₹400 above the ₹600 target.');
    $this->assertSame(1000.0, $row['adjustments'], 'Removed amounts are left out.');
    $this->assertSame(81200.0, $row['total']);
    $this->assertSame(1, $row['present']);
    $this->assertSame(2, $row['leave']);

    $earnings = $payroll->csv($month, 'zoho-earnings');
    $this->assertStringContainsString('EMP001,"Dr Senior","Incentive (share above target)",200,' . $month, $earnings);
    $this->assertStringContainsString('"Festival bonus",1000', $earnings);
    $this->assertStringNotContainsString('EMP009', $earnings, 'No earnings line without a share or one-off amount.');
    $this->assertStringContainsString('EMP009', $payroll->csv($month, 'pay-sheet'));

    $payroll->restore('adjustment', (int) array_key_last($removed));
    $this->assertSame(1300.0, $payroll->sheet($month)[(int) $profile->id()]['adjustments'], 'Restored.');
  }

}
