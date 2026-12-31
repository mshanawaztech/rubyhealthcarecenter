<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_records\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_clinic\Entity\Consultation;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_records\Entity\DataRequest;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Patient data requests, erasure and family links.
 */
#[Group('ruby_records')]
#[RunTestsInSeparateProcesses]
final class DataRequestsTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'text',
    'filter',
    'node',
    'options',
    'datetime',
    'ruby_queue',
    'ruby_clinic',
    'ruby_booking',
    'ruby_records',
  ];

  /**
   * The records manager.
   *
   * @var \Drupal\ruby_records\RecordsManager
   */
  private $records;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $types = [
      'user', 'node', 'file', 'ruby_patient', 'ruby_visit', 'ruby_visit_log', 'ruby_consultation',
      'ruby_clinic_holiday', 'ruby_staff_leave', 'ruby_booking', 'ruby_partner', 'ruby_lab_order',
      'ruby_report', 'ruby_records_log', 'ruby_data_request', 'ruby_family_link',
    ];
    foreach ($types as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['ruby_queue', 'ruby_clinic', 'ruby_booking', 'ruby_records']);
    $this->container->get('router.builder')->rebuild();
    $this->createUser();
    $this->setCurrentUser($this->createUser(['record data requests', 'handle data requests', 'access reception desk']));
    $this->records = $this->container->get('ruby_records.manager');
  }

  /**
   * A request gets a reply-by date and closes as done or refused.
   */
  public function testRequestLifecycle(): void {
    $patient = $this->patient('Asha', 'Rao', '9876543210');
    $request = $this->records->recordRequest($patient, 'access', 'Wants a copy of her records');
    $this->assertSame('open', $request->get('status')->value);
    $due = (int) $request->get('due')->value - (int) $this->container->get('datetime.time')->getRequestTime();
    $this->assertSame(30 * 86400, $due);
    $this->assertSame([(int) $request->id()], array_keys($this->records->openRequests()));

    $this->records->closeRequest($request, 'done', 'Data summary handed over');
    $request = DataRequest::load($request->id());
    $this->assertSame('done', $request->get('status')->value);
    $this->assertSame([], $this->records->openRequests());
    $this->expectException(\RuntimeException::class);
    $this->records->closeRequest($request, 'refused', 'Twice');
  }

  /**
   * Erasing removes personal details everywhere but keeps medical records.
   */
  public function testErase(): void {
    $patient = $this->patient('Asha', 'Rao', '9876543210');
    $patient->set('email', 'asha@example.com')->set('birth_year', 1990)->set('sex', 'f')->save();
    $child = $this->patient('Ravi', 'Rao', '9876543210');
    $this->records->linkFamily($patient, $child, 'child');
    $visit = $this->container->get('ruby_queue.manager')->addToQueue($patient, []);
    $consultation = Consultation::create([
      'visit' => $visit->id(),
      'patient' => $patient->id(),
      'diagnosis' => 'Viral fever',
    ]);
    $consultation->save();
    $booking = Booking::create([
      'ref' => 'RBTEST01',
      'token' => 'test-token-test-token-test-token-test-to',
      'first_name' => 'Asha',
      'last_name' => 'Rao',
      'mobile' => '9876543210',
      'email' => 'asha@example.com',
      'visit_type' => 'general',
      'booking_date' => '2027-01-05',
      'shift' => 'morning',
      'status' => 'booked',
    ]);
    $booking->save();
    $other = Booking::create([
      'ref' => 'RBTEST02',
      'token' => 'other-token-other-token-other-token-oth',
      'first_name' => 'Kiran',
      'last_name' => 'Das',
      'mobile' => '9123456789',
      'visit_type' => 'general',
      'booking_date' => '2027-01-05',
      'shift' => 'morning',
      'status' => 'booked',
    ]);
    $other->save();
    $child_booking = Booking::create([
      'ref' => 'RBTEST03',
      'token' => 'child-token-child-token-child-token-chi',
      'first_name' => 'Ravi',
      'last_name' => 'Rao',
      'mobile' => '9876543210',
      'visit_type' => 'general',
      'booking_date' => '2027-01-06',
      'shift' => 'morning',
      'status' => 'booked',
    ]);
    $child_booking->save();

    $access = $this->records->recordRequest($patient, 'access', 'Copy');
    try {
      $this->records->erasePatient($access);
      $this->fail('Only a deletion request may erase.');
    }
    catch (\RuntimeException) {
      $this->assertSame('Asha', Patient::load($patient->id())->get('first_name')->value);
    }

    $request = $this->records->recordRequest($patient, 'deletion', 'Delete everything');
    $counts = $this->records->erasePatient($request);
    $this->assertSame(['bookings' => 1, 'payments' => 0, 'family' => 1], $counts);

    $patient = Patient::load($patient->id());
    $this->assertSame('Erased', $patient->get('first_name')->value);
    $this->assertSame('patient #' . $patient->id(), $patient->get('last_name')->value);
    $this->assertSame('', (string) $patient->get('mobile')->value);
    $this->assertNull($patient->get('email')->value);
    $this->assertNull($patient->get('birth_year')->value);
    $this->assertSame('Viral fever', Consultation::load($consultation->id())->get('diagnosis')->value, 'Medical records stay.');
    $this->assertSame('Erased', Booking::load($booking->id())->get('first_name')->value);
    $this->assertNull(Booking::load($booking->id())->get('email')->value);
    $this->assertSame('Kiran', Booking::load($other->id())->get('first_name')->value, 'Other patients are untouched.');
    $this->assertSame('Ravi', Booking::load($child_booking->id())->get('first_name')->value, 'A child sharing the mobile keeps their booking.');
    $this->assertSame([], $this->records->familyFor(Patient::load($child->id())));

    $request = DataRequest::load($request->id());
    $this->assertSame('done', $request->get('status')->value);
    $this->assertNotEmpty($request->get('erased')->value);
    $this->assertTrue($this->records->canUndoErasure($request));
    $this->assertStringNotContainsString('Asha', (string) $request->get('erase_backup')->value, 'The saved copy is encrypted.');

    // Undo puts everything back.
    $this->records->undoErasure($request, 'Wrong patient chosen');
    $patient = Patient::load($patient->id());
    $this->assertSame('Asha', $patient->get('first_name')->value);
    $this->assertSame('9876543210', $patient->get('mobile')->value);
    $this->assertSame('asha@example.com', $patient->get('email')->value);
    $this->assertSame('1990', (string) $patient->get('birth_year')->value);
    $this->assertSame('Asha', Booking::load($booking->id())->get('first_name')->value);
    $this->assertCount(1, $this->records->familyFor($patient));
    $request = DataRequest::load($request->id());
    $this->assertFalse($this->records->canUndoErasure($request));
    $this->assertNotEmpty($request->get('restored')->value);
    $this->assertStringContainsString('Wrong patient chosen', (string) $request->get('outcome')->value);
  }

  /**
   * After the undo window the copy is destroyed and the erasure is final.
   */
  public function testErasureBecomesFinal(): void {
    $patient = $this->patient('Meena', 'Iyer', '9000000001');
    $request = $this->records->recordRequest($patient, 'deletion', 'Delete');
    $this->records->erasePatient($request);
    $this->assertSame(0, $this->records->finaliseErasures(), 'Nothing is final inside the window.');

    $request = DataRequest::load($request->id());
    $request->set('final_after', $this->container->get('datetime.time')->getRequestTime() - 1)->save();
    $this->assertSame(1, $this->records->finaliseErasures());
    $request = DataRequest::load($request->id());
    $this->assertTrue($request->get('erase_backup')->isEmpty());
    $this->assertFalse($this->records->canUndoErasure($request));
    $this->assertSame('Erased', Patient::load($patient->id())->get('first_name')->value);
    $this->expectException(\RuntimeException::class);
    $this->records->undoErasure($request, 'Too late');
  }

  /**
   * A family link reads the right way round from both sides.
   */
  public function testFamily(): void {
    $mother = $this->patient('Asha', 'Rao', '9876543210');
    $son = $this->patient('Ravi', 'Rao', '9876543210');
    $this->records->linkFamily($mother, $son, 'child');
    $from_mother = array_values($this->records->familyFor($mother));
    $from_son = array_values($this->records->familyFor($son));
    $this->assertSame('child', $from_mother[0]['relation']);
    $this->assertSame((int) $son->id(), (int) $from_mother[0]['patient']->id());
    $this->assertSame('parent', $from_son[0]['relation']);

    try {
      $this->records->linkFamily($son, $mother, 'parent');
      $this->fail('A second link between the same two patients is refused.');
    }
    catch (\RuntimeException) {
      $this->assertCount(1, $this->records->familyFor($mother));
    }
    $this->records->unlinkFamily($from_mother[0]['link']);
    $this->assertSame([], $this->records->familyFor($son));
    $removed = $this->records->removedFamilyLinks($mother);
    $this->assertCount(1, $removed, 'A removed link is kept so it can be restored.');
    $this->records->restoreFamily(reset($removed));
    $this->assertCount(1, $this->records->familyFor($son));
    $this->assertSame([], $this->records->removedFamilyLinks($mother));
  }

  /**
   * A patient.
   */
  private function patient(string $first, string $last, string $mobile): Patient {
    $patient = Patient::create(['first_name' => $first, 'last_name' => $last, 'mobile' => $mobile]);
    $patient->save();
    return $patient;
  }

}
