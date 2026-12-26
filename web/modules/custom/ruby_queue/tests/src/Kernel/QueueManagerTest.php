<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_queue\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_queue\Entity\Patient;

/**
 * Tokens, status rules, patient search and the audit trail.
 *
 * @group ruby_queue
 */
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
    $this->queue = $this->container->get('ruby_queue.manager');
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
    $this->assertSame('9876543210', Patient::normaliseMobile('+91-98765 43210'));
  }

}
