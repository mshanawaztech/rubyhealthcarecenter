<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_records\Kernel;

use Drupal\Core\Test\AssertMailTrait;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_records\Entity\LabOrder;
use Drupal\ruby_records\Entity\Partner;
use Drupal\ruby_records\Entity\Report;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Orders, consented sharing, partner links, results and review.
 */
#[Group('ruby_records')]
#[RunTestsInSeparateProcesses]
final class RecordsManagerTest extends KernelTestBase {

  use AssertMailTrait;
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
      'ruby_clinic_holiday', 'ruby_staff_leave', 'ruby_partner', 'ruby_lab_order', 'ruby_report', 'ruby_records_log',
    ];
    foreach ($types as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['ruby_queue', 'ruby_clinic', 'ruby_records']);
    $this->container->get('router.builder')->rebuild();
    $this->createUser();
    $this->setCurrentUser($this->createUser(['order tests', 'share orders', 'review results', 'view clinical records']));
    $this->records = $this->container->get('ruby_records.manager');
  }

  /**
   * Nothing is shared without the patient's agreement, and then only once.
   */
  public function testShareNeedsConsent(): void {
    $order = $this->order();
    $lab = $this->partner('Near Lab', 'lab', 1.2, 'lab@example.com');
    try {
      $this->records->share($order, $lab, FALSE);
      $this->fail('Sharing without consent must fail.');
    }
    catch (\RuntimeException) {
      $this->assertSame('ordered', LabOrder::load($order->id())->status());
      $this->assertEmpty(LabOrder::load($order->id())->get('token')->value);
    }
    $url = $this->records->share($order, $lab, TRUE);
    $order = LabOrder::load($order->id());
    $this->assertSame('shared', $order->status());
    $this->assertNotEmpty($order->get('consent_at')->value);
    $this->assertSame((string) $this->container->get('current_user')->id(), (string) $order->get('consent_by')->target_id);
    $this->assertStringContainsString('/orders/', $url->toString());

    $mails = $this->getMails(['id' => 'ruby_records_order_link']);
    $this->assertCount(1, $mails);
    $this->assertSame('lab@example.com', $mails[0]['to']);
    $body = implode("\n", (array) $mails[0]['body']);
    $this->assertStringNotContainsString('Asha', $body, 'No patient details go by email.');
    $this->assertStringNotContainsString('9876543210', $body);

    $this->expectException(\RuntimeException::class);
    $this->records->share($order, $lab, TRUE);
  }

  /**
   * An X-ray order can't go to a lab, and inactive partners aren't offered.
   */
  public function testPartnerKindAndNeutralOrder(): void {
    $far = $this->partner('Far Lab', 'lab', 5.0);
    $near = $this->partner('Near Lab', 'lab', 0.8);
    $this->partner('Closed Lab', 'lab', 0.1)->set('active', FALSE)->save();
    $this->partner('Scan Centre', 'xray', 2.0);
    $this->assertSame([(int) $near->id(), (int) $far->id()], array_keys($this->records->partners('lab')));

    $xray = $this->records->createOrder($this->patient(), 'xray', ['Chest X-ray PA view'], '');
    $this->expectException(\RuntimeException::class);
    $this->records->share($xray, $near, TRUE);
  }

  /**
   * The partner sees name and age, tests and the doctor: never the phone.
   */
  public function testPartnerSeesOnlyWhatItNeeds(): void {
    $order = $this->order();
    $this->records->share($order, $this->partner('Lab', 'lab', 1.0), TRUE);
    $order = LabOrder::load($order->id());
    $found = $this->records->orderByToken((string) $order->get('token')->value);
    $this->assertNotNull($found);
    $view = $this->records->partnerView($found);
    $flat = json_encode($view);
    $this->assertStringContainsString('Asha Rao', $flat);
    $this->assertStringNotContainsString('9876543210', $flat);
    $this->assertSame(['Complete blood count (CBC)', 'HbA1c'], $view['tests']);
    $this->assertSame([
      'patient',
      'age',
      'sex',
      'tests',
      'instructions',
      'doctor',
      'qualifications',
      'registration',
      'ordered',
      'ref',
    ], array_keys($view));

    $this->records->partnerOpened($found);
    $this->assertSame('opened', LabOrder::load($order->id())->status());
    $this->assertNull($this->records->orderByToken('wrong-token-wrong-token-wrong-token-wrong'));
  }

  /**
   * A share can be withdrawn until the partner opens it; then the link dies.
   */
  public function testRevokeAndExpiry(): void {
    $order = $this->order();
    $this->records->share($order, $this->partner('Lab', 'lab', 1.0), TRUE);
    $token = (string) LabOrder::load($order->id())->get('token')->value;
    $this->records->revoke(LabOrder::load($order->id()));
    $this->assertNull($this->records->orderByToken($token));
    $this->assertSame('ordered', LabOrder::load($order->id())->status());

    $order = LabOrder::load($order->id());
    $this->records->share($order, $this->partner('Lab 2', 'lab', 2.0), TRUE);
    $order = LabOrder::load($order->id());
    // Kernel tests freeze the request time at the start, so expire against it.
    $order->set('link_until', $this->container->get('datetime.time')->getRequestTime() - 1)->save();
    $this->assertNull($this->records->orderByToken((string) $order->get('token')->value));
  }

  /**
   * Results wait in the inbox until reviewed; the order follows.
   */
  public function testResultsInboxAndReview(): void {
    $order = $this->order();
    $this->records->share($order, $this->partner('Lab', 'lab', 1.0), TRUE);
    $order = LabOrder::load($order->id());
    $report = $this->records->addReport($order->patient(), $this->file(), 'CBC', '2026-12-30', 'partner', $order, 'Lab: Ravi');
    $this->assertSame('resulted', LabOrder::load($order->id())->status());
    $this->assertSame([(int) $report->id()], array_keys($this->records->unreviewed()));
    $this->assertSame(1, (int) File::load($report->get('file')->target_id)->isPermanent());

    $this->records->review($report, 'Normal');
    $this->assertSame([], $this->records->unreviewed());
    $this->assertSame('reviewed', LabOrder::load($order->id())->status());
    $this->assertSame('Normal', Report::load($report->id())->get('review_note')->value);
    $this->assertNull($this->records->orderByToken((string) $order->get('token')->value), 'The link stops once results are reviewed.');
  }

  /**
   * Every share, upload and review is in the access log.
   */
  public function testAccessLog(): void {
    $order = $this->order();
    $this->records->share($order, $this->partner('Lab', 'lab', 1.0), TRUE);
    $order = LabOrder::load($order->id());
    $report = $this->records->addReport($order->patient(), $this->file(), 'CBC', '', 'partner', $order, 'Lab: Ravi');
    $this->records->review($report, '');
    $storage = $this->container->get('entity_type.manager')->getStorage('ruby_records_log');
    $actions = array_map(fn($e) => $e->get('action')->value, $storage->loadMultiple());
    $this->assertSame(['order created', 'order shared', 'report added', 'report reviewed'], array_values($actions));
    $partner_entry = array_values($storage->loadByProperties(['action' => 'report added']))[0];
    $this->assertSame('Lab: Ravi', $partner_entry->get('actor')->value);
  }

  /**
   * Report files are never served through the generic private file route.
   */
  public function testFilesNotServedDirectly(): void {
    $this->assertSame(-1, ruby_records_file_download('private://records/report.pdf'));
    $this->assertNull(ruby_records_file_download('private://careers/cv.pdf'));
  }

  /**
   * A patient.
   */
  private function patient(): Patient {
    $patient = Patient::create([
      'first_name' => 'Asha',
      'last_name' => 'Rao',
      'mobile' => '9876543210',
      'birth_year' => 1990,
      'sex' => 'f',
    ]);
    $patient->save();
    return $patient;
  }

  /**
   * A lab order.
   */
  private function order(): LabOrder {
    return $this->records->createOrder($this->patient(), 'lab', ['Complete blood count (CBC)', ' HbA1c ', ''], 'Fasting 10 to 12 hours');
  }

  /**
   * A partner.
   */
  private function partner(string $name, string $kind, float $km, string $email = ''): Partner {
    $partner = Partner::create([
      'name' => $name,
      'kind' => $kind,
      'distance_km' => $km,
      'email' => $email,
      'active' => TRUE,
    ]);
    $partner->save();
    return $partner;
  }

  /**
   * A temporary uploaded file.
   */
  private function file(): File {
    $uri = 'public://report-' . bin2hex(random_bytes(4)) . '.pdf';
    file_put_contents($uri, '%PDF-1.4 test');
    $file = File::create(['uri' => $uri, 'filename' => basename($uri), 'status' => 0]);
    $file->save();
    return $file;
  }

}
