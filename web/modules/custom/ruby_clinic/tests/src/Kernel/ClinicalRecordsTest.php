<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_clinic\Kernel;

use Drupal\Core\Test\AssertMailTrait;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_clinic\Entity\Consultation;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Consultations lock when finished, only gain corrections, and log reads.
 */
#[Group('ruby_clinic')]
#[RunTestsInSeparateProcesses]
final class ClinicalRecordsTest extends KernelTestBase {

  use AssertMailTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'node',
    'options',
    'datetime',
    'ruby_queue',
    'ruby_clinic',
  ];

  /**
   * The clinical records service.
   *
   * @var \Drupal\ruby_clinic\ClinicalRecords
   */
  private $records;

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
    $this->installEntitySchema('node');
    // The queue checks clinic holidays and staff leave when adding patients.
    $types = [
      'ruby_patient',
      'ruby_visit',
      'ruby_visit_log',
      'ruby_consultation',
      'ruby_clinic_holiday',
      'ruby_staff_leave',
    ];
    foreach ($types as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['ruby_queue', 'ruby_clinic']);
    // Patient links are real URLs, so the routes must exist.
    $this->container->get('router.builder')->rebuild();
    // User 1 is created first, so the doctor is an ordinary account.
    $this->createUser();
    $this->setCurrentUser($this->createUser(['access doctor desk', 'record consultations', 'view clinical records']));
    $this->records = $this->container->get('ruby_clinic.records');
    $this->queue = $this->container->get('ruby_queue.manager');
  }

  /**
   * A patient who is with the doctor now.
   */
  private function visitWithDoctor(string $mobile = '9876543210'): Visit {
    $patient = Patient::create(['first_name' => 'Asha', 'last_name' => 'Rao', 'mobile' => $mobile]);
    $visit = $this->queue->addToQueue($patient, []);
    $this->queue->moveTo($visit, 'called');
    $this->queue->moveTo($visit, 'with_doctor');
    return $visit;
  }

  /**
   * Finishing locks the record and completes the visit.
   */
  public function testFinishLocksAndCompletes(): void {
    $visit = $this->visitWithDoctor();
    $consultation = $this->records->forVisit($visit, TRUE);
    $this->records->save($consultation, [
      'complaint' => 'Fever for 2 days',
      'diagnosis' => 'Viral fever',
      'follow_up' => '2027-01-05',
      'medicines' => [
        ['name' => 'Paracetamol 650 mg', 'dose' => '1-1-1', 'when' => 'After food', 'days' => '3', 'note' => ''],
        ['name' => '', 'dose' => '1-0-1'],
      ],
    ], FALSE);
    $this->assertFalse($consultation->isFinal());
    $this->assertCount(1, $consultation->medicines(), 'Rows without a medicine name are dropped.');
    $this->assertSame('with_doctor', $visit->status());

    $this->records->save($consultation, ['diagnosis' => 'Viral fever', 'medicines' => $consultation->medicines()], TRUE);
    $consultation = Consultation::load($consultation->id());
    $this->assertTrue($consultation->isFinal());
    $this->assertNotEmpty($consultation->get('finished')->value);
    $this->assertSame('completed', Visit::load($visit->id())->status());
    $this->assertSame((string) $this->container->get('current_user')->id(), (string) $consultation->get('doctor')->target_id);

    $this->expectException(\LogicException::class);
    $this->records->save($consultation, ['diagnosis' => 'Changed'], FALSE);
  }

  /**
   * Follow-ups due list patients to call, until they are seen again.
   */
  public function testFollowUpsDue(): void {
    $today = new \DateTimeImmutable($this->queue->today());
    $visit = $this->visitWithDoctor('9811111111');
    $consultation = $this->records->forVisit($visit, TRUE);
    $this->records->save($consultation, [
      'diagnosis' => 'Review',
      'follow_up' => $today->modify('+1 day')->format('Y-m-d'),
      'medicines' => [],
    ], TRUE);
    $far = $this->records->forVisit($this->visitWithDoctor('9822222222'), TRUE);
    $this->records->save($far, [
      'diagnosis' => 'Check',
      'follow_up' => $today->modify('+20 day')->format('Y-m-d'),
      'medicines' => [],
    ], TRUE);

    $due = $this->records->followUpsDue();
    $this->assertCount(1, $due, 'Only follow-ups in the next few days.');
    $this->assertSame('9811111111', $due[0]['patient']->get('mobile')->value);
    $this->assertSame(['patient', 'date'], array_keys($due[0]), 'No clinical details.');

    // Seen again: no longer due.
    $again = $this->queue->addToQueue($visit->patient(), []);
    $this->queue->moveTo($again, 'called');
    $this->queue->moveTo($again, 'with_doctor');
    $this->records->forVisit($again, TRUE)->save();
    $this->assertSame([], $this->records->followUpsDue());
  }

  /**
   * Corrections are appended with a date and name; the original stays.
   */
  public function testCorrectionsOnlyAppend(): void {
    $consultation = $this->records->forVisit($this->visitWithDoctor(), TRUE);
    $this->records->save($consultation, ['diagnosis' => 'Viral fever'], TRUE);
    $this->records->addCorrection($consultation, 'Weight was 62 kg, not 26 kg.');
    $this->records->addCorrection($consultation, 'Second note.');
    $consultation = Consultation::load($consultation->id());
    $this->assertSame('Viral fever', $consultation->get('diagnosis')->value);
    $lines = explode("\n", (string) $consultation->get('corrections')->value);
    $this->assertCount(2, $lines);
    $this->assertStringContainsString('Weight was 62 kg, not 26 kg.', $lines[0]);
  }

  /**
   * Nobody can delete a record or edit a finished one; nurses only read.
   */
  public function testAccess(): void {
    $consultation = $this->records->forVisit($this->visitWithDoctor(), TRUE);
    $this->records->save($consultation, ['diagnosis' => 'Viral fever'], FALSE);
    $doctor = $this->container->get('current_user')->getAccount();
    $nurse = $this->createUser(['view clinical records']);
    $receptionist = $this->createUser(['access reception desk']);

    $this->assertTrue($consultation->access('update', $doctor));
    $this->assertFalse($consultation->access('update', $nurse));
    $this->assertTrue($consultation->access('view', $nurse));
    $this->assertFalse($consultation->access('view', $receptionist));
    $this->assertFalse($consultation->access('delete', $doctor));

    $this->records->save($consultation, ['diagnosis' => 'Viral fever'], TRUE);
    $this->container->get('entity_type.manager')->getAccessControlHandler('ruby_consultation')->resetCache();
    $this->assertFalse($consultation->access('update', $doctor), 'Finished records are locked.');
  }

  /**
   * Finishing creates a link and code; only the right code opens it.
   */
  public function testPatientLink(): void {
    $consultation = $this->records->forVisit($this->visitWithDoctor(), TRUE);
    $this->records->save($consultation, ['diagnosis' => 'Viral fever'], FALSE);
    $this->assertSame('', $this->records->linkUrl($consultation), 'Drafts have no patient link.');

    $this->records->save($consultation, ['diagnosis' => 'Viral fever'], TRUE);
    $consultation = Consultation::load($consultation->id());
    $token = (string) $consultation->get('link_token')->value;
    $code = (string) $consultation->get('link_code')->value;
    $this->assertGreaterThanOrEqual(40, strlen($token));
    $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
    $this->assertSame($consultation->id(), $this->records->findByToken($token)?->id());
    $this->assertNull($this->records->findByToken($token . 'x'));

    $wrong = $code === '000000' ? '111111' : '000000';
    $this->assertFalse($this->records->checkLinkCode($consultation, $wrong, '10.0.0.1'));
    $this->assertTrue($this->records->checkLinkCode($consultation, $code, '10.0.0.1'));
    $this->assertTrue($this->records->checkLinkCode($consultation, substr($code, 0, 3) . ' ' . substr($code, 3), '10.0.0.1'), 'Spaces are ignored.');

    // Five wrong codes from one address lock that address out for an hour.
    for ($i = 0; $i < 4; $i++) {
      $this->records->checkLinkCode($consultation, $wrong, '10.0.0.1');
    }
    $this->assertFalse($this->records->linkAttemptAllowed($consultation, '10.0.0.1'));
    $this->assertTrue($this->records->linkAttemptAllowed($consultation, '10.0.0.2'));

    // An expired link no longer opens.
    $consultation->set('link_until', $this->container->get('datetime.time')->getRequestTime() - 1)->save();
    $this->assertNull($this->records->findByToken($token));
  }

  /**
   * The email has the link only: no code, no medical details.
   */
  public function testLinkEmailHasNoMedicalDetails(): void {
    $visit = $this->visitWithDoctor();
    $visit->patient()->set('email', 'asha@example.com')->save();
    $consultation = $this->records->forVisit($visit, TRUE);
    $this->records->save($consultation, [
      'diagnosis' => 'Hypertension stage 1',
      'medicines' => [['name' => 'Amlodipine 5 mg', 'dose' => '1-0-0', 'when' => '', 'days' => '30', 'note' => '']],
    ], TRUE);
    $consultation = Consultation::load($consultation->id());

    $mails = $this->getMails(['id' => 'ruby_clinic_prescription_link']);
    $this->assertCount(1, $mails);
    $mail = reset($mails);
    $this->assertSame('asha@example.com', $mail['to']);
    $this->assertStringContainsString('appointments@rubyhealthcarecenter.com', $mail['headers']['From']);
    $this->assertStringContainsString((string) $consultation->get('link_token')->value, $mail['body']);
    $this->assertStringNotContainsString((string) $consultation->get('link_code')->value, $mail['body']);
    $this->assertStringNotContainsString('Hypertension', $mail['body']);
    $this->assertStringNotContainsString('Amlodipine', $mail['body']);
  }

  /**
   * History shows earlier finished visits only, and reading them is logged.
   */
  public function testHistoryAndViewLog(): void {
    $first = $this->visitWithDoctor();
    $this->records->save($this->records->forVisit($first, TRUE), ['diagnosis' => 'Hypertension'], TRUE);
    $patient = $first->patient();

    // Same patient comes back another time (yesterday's visit is completed).
    $second = $this->queue->addToQueue($patient, []);
    $this->assertCount(1, $this->records->history($patient, $second));
    $this->assertCount(0, $this->records->history($patient, $first));

    $past = $this->records->history($patient, $second);
    $this->records->summary(reset($past), 'doctor desk, test');
    $logs = $this->container->get('entity_type.manager')->getStorage('ruby_visit_log')
      ->loadByProperties(['visit' => $first->id(), 'action' => 'record viewed']);
    $this->assertCount(1, $logs);
    $this->assertSame('doctor desk, test', reset($logs)->get('details')->value);
  }

  /**
   * A printed prescription can be confirmed, and a made-up code cannot.
   */
  public function testPrescriptionCheck(): void {
    $visit = $this->visitWithDoctor('9876500011');
    $consultation = $this->records->forVisit($visit, TRUE);
    $this->records->save($consultation, ['diagnosis' => 'Viral fever'], FALSE);
    $this->assertFalse($this->records->isGenuine($consultation, $this->records->verifyToken($consultation)), 'A draft is never genuine.');

    $this->records->save($consultation, ['diagnosis' => 'Viral fever'], TRUE);
    $consultation = Consultation::load($consultation->id());
    $token = $this->records->verifyToken($consultation);
    $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $token);
    $this->assertTrue($this->records->isGenuine($consultation, $token));
    $this->assertFalse($this->records->isGenuine($consultation, str_repeat('A', 22)));
    $this->assertStringContainsString('/verify/' . $consultation->id() . '/' . $token, $this->records->verifyUrl($consultation));

    $other = $this->records->forVisit($this->visitWithDoctor('9876500012'), TRUE);
    $this->records->save($other, ['diagnosis' => 'Cough'], TRUE);
    $other = Consultation::load($other->id());
    $this->assertFalse($this->records->isGenuine($other, $token), "One prescription's code does not confirm another.");
  }

}
