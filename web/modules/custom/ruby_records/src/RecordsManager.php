<?php

declare(strict_types=1);

namespace Drupal\ruby_records;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Drupal\ruby_clinic\ClinicalRecords;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_records\Entity\LabOrder;
use Drupal\ruby_records\Entity\Partner;
use Drupal\ruby_records\Entity\Report;
use Psr\Log\LoggerInterface;

/**
 * Lab and X-ray orders, consented sharing, results and the access log.
 */
final class RecordsManager {

  /**
   * Partner link openings allowed per link and address per hour.
   */
  public const LINK_OPENS_PER_HOUR = 30;

  /**
   * Constructs the manager.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The staff member.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Mail\MailManagerInterface $mailManager
   *   The mail manager.
   * @param \Drupal\file\FileUsage\FileUsageInterface $fileUsage
   *   File usage, so report files are kept.
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   Flood control for partner links.
   * @param \Drupal\ruby_clinic\ClinicalRecords $clinical
   *   Clinical records, for the doctor's details.
   * @param \Psr\Log\LoggerInterface $logger
   *   The ruby_records log channel.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly MailManagerInterface $mailManager,
    private readonly FileUsageInterface $fileUsage,
    private readonly FloodInterface $flood,
    private readonly ClinicalRecords $clinical,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Records an access or change in the records access log.
   */
  public function log(?Patient $patient, string $action, string $details = '', string $actor = ''): void {
    $this->storage('ruby_records_log')->create([
      'patient' => $patient?->id(),
      'uid' => $this->currentUser->id(),
      'actor' => $actor,
      'action' => $action,
      'details' => mb_substr($details, 0, 255),
    ])->save();
  }

  /**
   * The clinic's common tests for a kind of order.
   *
   * @return string[]
   *   Test names.
   */
  public function commonTests(string $kind): array {
    $key = $kind === 'xray' ? 'xray_tests' : 'lab_tests';
    return array_values(array_filter((array) $this->configFactory->get('ruby_records.settings')->get($key)));
  }

  /**
   * Creates an order.
   *
   * @param \Drupal\ruby_queue\Entity\Patient $patient
   *   The patient.
   * @param string $kind
   *   The kind: lab or xray.
   * @param string[] $tests
   *   Test names.
   * @param string $instructions
   *   Instructions for the partner and patient, with no clinical notes.
   * @param \Drupal\ruby_queue\Entity\Visit|null $visit
   *   The visit it belongs to, if any.
   */
  public function createOrder(Patient $patient, string $kind, array $tests, string $instructions, ?Visit $visit = NULL): LabOrder {
    $tests = array_values(array_filter(array_map('trim', $tests)));
    if (!$tests || !isset(LabOrder::KINDS[$kind])) {
      throw new \InvalidArgumentException('An order needs at least one test.');
    }
    /** @var \Drupal\ruby_records\Entity\LabOrder $order */
    $order = $this->storage('ruby_lab_order')->create([
      'ref' => $this->newRef(),
      'patient' => $patient->id(),
      'visit' => $visit?->id(),
      'doctor' => $this->currentUser->id(),
      'kind' => $kind,
      'tests' => implode("\n", $tests),
      'instructions' => trim($instructions),
      'status' => 'ordered',
    ]);
    $order->save();
    $this->log($patient, 'order created', $order->label() . ': ' . implode(', ', $tests));
    return $order;
  }

  /**
   * Active partners of a kind, nearest first. Never a default or a ranking.
   *
   * @return \Drupal\ruby_records\Entity\Partner[]
   *   The partners.
   */
  public function partners(string $kind): array {
    $ids = $this->storage('ruby_partner')->getQuery()
      ->accessCheck(FALSE)
      ->condition('kind', $kind)
      ->condition('active', 1)
      ->execute();
    $partners = $this->storage('ruby_partner')->loadMultiple($ids);
    uasort($partners, function (Partner $a, Partner $b): int {
      $da = $a->get('distance_km')->value === NULL ? PHP_FLOAT_MAX : (float) $a->get('distance_km')->value;
      $db = $b->get('distance_km')->value === NULL ? PHP_FLOAT_MAX : (float) $b->get('distance_km')->value;
      return [$da, $a->label()] <=> [$db, $b->label()];
    });
    return $partners;
  }

  /**
   * Shares an order with a partner the patient chose and agreed to.
   *
   * @return \Drupal\Core\Url
   *   The partner's private link.
   *
   * @throws \RuntimeException
   *   When consent is missing or the order can't be shared.
   */
  public function share(LabOrder $order, Partner $partner, bool $patient_agreed): Url {
    if (!$patient_agreed) {
      throw new \RuntimeException('Record the patient\'s agreement to share this order with this partner first.');
    }
    if ($order->status() !== 'ordered') {
      throw new \RuntimeException('Only an order that is not shared yet can be shared.');
    }
    if (!$partner->get('active')->value || $partner->get('kind')->value !== $order->get('kind')->value) {
      throw new \RuntimeException('Choose an active partner of the right kind.');
    }
    $days = max(1, (int) ($this->configFactory->get('ruby_records.settings')->get('link_days') ?: 14));
    $order->set('partner', $partner->id())
      ->set('consent_at', $this->time->getRequestTime())
      ->set('consent_by', $this->currentUser->id())
      ->set('token', Crypt::randomBytesBase64(32))
      ->set('link_until', $this->time->getRequestTime() + $days * 86400)
      ->set('shared_at', $this->time->getRequestTime())
      ->set('opened_at', NULL)
      ->set('status', 'shared')
      ->save();
    $url = $this->partnerUrl($order);
    $this->log($order->patient(), 'order shared', sprintf('%s with %s (patient agreed)', $order->label(), $partner->label()));
    $email = (string) $partner->get('email')->value;
    if ($email !== '') {
      $from = (string) ($this->configFactory->get('ruby_records.settings')->get('mail_from') ?: 'info@rubyhealthcarecenter.com');
      $this->mailManager->mail('ruby_records', 'order_link', $email, 'en', [
        'from' => $from,
        'partner' => $partner->label(),
        'ref' => $order->label(),
        'url' => $url->toString(),
        'days' => $days,
      ]);
    }
    return $url;
  }

  /**
   * Withdraws a share before the partner opens it.
   *
   * @throws \RuntimeException
   *   When the partner has already opened it.
   */
  public function revoke(LabOrder $order): void {
    if ($order->status() !== 'shared') {
      throw new \RuntimeException('Only a share the partner has not opened can be withdrawn.');
    }
    $partner = $order->get('partner')->entity?->label() ?? '';
    $order->set('token', NULL)->set('link_until', NULL)->set('partner', NULL)->set('status', 'ordered')->save();
    $this->log($order->patient(), 'share withdrawn', sprintf('%s from %s', $order->label(), $partner));
  }

  /**
   * Cancels an order that has no results.
   */
  public function cancel(LabOrder $order): void {
    if (in_array($order->status(), ['resulted', 'reviewed', 'cancelled'], TRUE)) {
      return;
    }
    $order->set('token', NULL)->set('status', 'cancelled')->save();
    $this->log($order->patient(), 'order cancelled', $order->label());
  }

  /**
   * An order by its partner link, while the link works.
   */
  public function orderByToken(string $token): ?LabOrder {
    if ($token === '') {
      return NULL;
    }
    $found = $this->storage('ruby_lab_order')->loadByProperties(['token' => $token]);
    $order = reset($found);
    if (!$order instanceof LabOrder || !hash_equals((string) $order->get('token')->value, $token)) {
      return NULL;
    }
    if (!in_array($order->status(), ['shared', 'opened', 'resulted'], TRUE) || (int) $order->get('link_until')->value < $this->time->getRequestTime()) {
      return NULL;
    }
    return $order;
  }

  /**
   * Whether a partner link may be opened again from this address now.
   */
  public function linkAllowed(LabOrder $order, string $ip): bool {
    $id = $order->id() . ':' . $ip;
    if (!$this->flood->isAllowed('ruby_records.partner_link', self::LINK_OPENS_PER_HOUR, 3600, $id)) {
      return FALSE;
    }
    $this->flood->register('ruby_records.partner_link', 3600, $id);
    return TRUE;
  }

  /**
   * Records the partner's first opening of the link.
   */
  public function partnerOpened(LabOrder $order): void {
    if ($order->get('opened_at')->value) {
      return;
    }
    $order->set('opened_at', $this->time->getRequestTime());
    if ($order->status() === 'shared') {
      $order->set('status', 'opened');
    }
    $order->save();
    $this->log($order->patient(), 'partner opened order', $order->label(), (string) ($order->get('partner')->entity?->label() ?? 'partner'));
  }

  /**
   * What a partner may see: name and age, the tests, the doctor. No phone.
   */
  public function partnerView(LabOrder $order): array {
    $patient = $order->patient();
    $year = (int) ($patient?->get('birth_year')->value ?? 0);
    $doctor = $this->clinical->doctorDetails((int) $order->get('doctor')->target_id);
    return [
      'patient' => $patient?->label() ?? '',
      'age' => $year ? ((int) date('Y') - $year) . ' years' : '',
      'sex' => ['f' => 'Female', 'm' => 'Male', 'o' => 'Other'][(string) $patient?->get('sex')->value] ?? '',
      'tests' => $order->tests(),
      'instructions' => (string) $order->get('instructions')->value,
      'doctor' => $doctor['name'],
      'qualifications' => $doctor['qualifications'],
      'registration' => $doctor['registration'],
      'ordered' => (int) $order->get('created')->value,
      'ref' => $order->label(),
    ];
  }

  /**
   * Saves a report file for a patient, from the partner or the clinic.
   */
  public function addReport(Patient $patient, FileInterface $file, string $title, string $date, string $source, ?LabOrder $order = NULL, string $actor = ''): Report {
    $file->setPermanent();
    $file->save();
    /** @var \Drupal\ruby_records\Entity\Report $report */
    $report = $this->storage('ruby_report')->create([
      'patient' => $patient->id(),
      'lab_order' => $order?->id(),
      'title' => trim($title) !== '' ? trim($title) : 'Report',
      'report_date' => $date,
      'file' => $file->id(),
      'source' => $source,
      'uploaded_by' => $source === 'clinic' ? $this->currentUser->id() : NULL,
    ]);
    $report->save();
    $this->fileUsage->add($file, 'ruby_records', 'ruby_report', (string) $report->id());
    if ($order && in_array($order->status(), ['shared', 'opened', 'resulted', 'reviewed'], TRUE)) {
      $order->set('status', 'resulted')->save();
    }
    $this->log($patient, 'report added', sprintf('%s (%s)%s', $report->label(), $source, $order ? ' for ' . $order->label() : ''), $actor);
    return $report;
  }

  /**
   * Marks a report reviewed; an order is reviewed once all its reports are.
   */
  public function review(Report $report, string $note): void {
    if ($report->get('reviewed')->value) {
      return;
    }
    $report->set('reviewed', $this->time->getRequestTime())
      ->set('reviewed_by', $this->currentUser->id())
      ->set('review_note', trim($note))
      ->save();
    $patient = $report->get('patient')->entity;
    $this->log($patient instanceof Patient ? $patient : NULL, 'report reviewed', $report->label());
    $order = $report->get('lab_order')->entity;
    if ($order instanceof LabOrder && !$this->unreviewed($order)) {
      $order->set('status', 'reviewed')->save();
    }
  }

  /**
   * Reports waiting for review, oldest first, optionally for one order.
   *
   * @return \Drupal\ruby_records\Entity\Report[]
   *   The reports.
   */
  public function unreviewed(?LabOrder $order = NULL): array {
    $query = $this->storage('ruby_report')->getQuery()->accessCheck(FALSE)->notExists('reviewed')->sort('created');
    if ($order) {
      $query->condition('lab_order', $order->id());
    }
    return $this->storage('ruby_report')->loadMultiple($query->execute());
  }

  /**
   * A patient's orders, newest first.
   *
   * @return \Drupal\ruby_records\Entity\LabOrder[]
   *   The orders.
   */
  public function ordersFor(Patient $patient): array {
    return $this->newest('ruby_lab_order', $patient);
  }

  /**
   * A patient's reports, newest first.
   *
   * @return \Drupal\ruby_records\Entity\Report[]
   *   The reports.
   */
  public function reportsFor(Patient $patient): array {
    return $this->newest('ruby_report', $patient);
  }

  /**
   * A patient's visits, newest first.
   *
   * @return \Drupal\ruby_queue\Entity\Visit[]
   *   The visits.
   */
  public function visitsFor(Patient $patient): array {
    $ids = $this->storage('ruby_visit')->getQuery()
      ->accessCheck(FALSE)
      ->condition('patient', $patient->id())
      ->sort('visit_date', 'DESC')
      ->sort('id', 'DESC')
      ->range(0, 100)
      ->execute();
    return $this->storage('ruby_visit')->loadMultiple($ids);
  }

  /**
   * The partner's private link to an order.
   */
  public function partnerUrl(LabOrder $order): Url {
    return Url::fromRoute('ruby_records.partner', ['token' => $order->get('token')->value], ['absolute' => TRUE]);
  }

  /**
   * Entity storage.
   */
  public function storage(string $type): EntityStorageInterface {
    return $this->entityTypeManager->getStorage($type);
  }

  /**
   * The newest entities of a type for a patient.
   */
  private function newest(string $type, Patient $patient): array {
    $ids = $this->storage($type)->getQuery()
      ->accessCheck(FALSE)
      ->condition('patient', $patient->id())
      ->sort('created', 'DESC')
      ->sort('id', 'DESC')
      ->range(0, 100)
      ->execute();
    return $this->storage($type)->loadMultiple($ids);
  }

  /**
   * A short order number, such as ORD-7K3M9, easy to read out on the phone.
   */
  private function newRef(): string {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
      $ref = 'ORD-';
      for ($i = 0; $i < 5; $i++) {
        $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
      }
    } while ($this->storage('ruby_lab_order')->loadByProperties(['ref' => $ref]));
    return $ref;
  }

}
