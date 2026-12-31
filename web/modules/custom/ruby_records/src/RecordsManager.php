<?php

declare(strict_types=1);

namespace Drupal\ruby_records;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Drupal\ruby_clinic\ClinicalRecords;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_records\Entity\DataRequest;
use Drupal\ruby_records\Entity\FamilyLink;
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
   * Days the clinic gives itself to answer a data request.
   */
  public function requestDays(): int {
    return max(1, (int) ($this->configFactory->get('ruby_records.settings')->get('request_days') ?: 30));
  }

  /**
   * Records a patient's request to see, correct or delete their data.
   */
  public function recordRequest(Patient $patient, string $kind, string $details): DataRequest {
    if (!isset(DataRequest::KINDS[$kind])) {
      throw new \InvalidArgumentException('Unknown request kind.');
    }
    /** @var \Drupal\ruby_records\Entity\DataRequest $request */
    $request = $this->storage('ruby_data_request')->create([
      'patient' => $patient->id(),
      'kind' => $kind,
      'details' => trim($details),
      'status' => 'open',
      'due' => $this->time->getRequestTime() + $this->requestDays() * 86400,
      'recorded_by' => $this->currentUser->id(),
    ]);
    $request->save();
    $this->log($patient, 'data request recorded', DataRequest::KINDS[$kind]);
    return $request;
  }

  /**
   * Closes a request as done or refused, with what was done.
   */
  public function closeRequest(DataRequest $request, string $status, string $outcome): void {
    if (!in_array($status, ['done', 'refused'], TRUE) || $request->get('status')->value !== 'open') {
      throw new \RuntimeException('Only an open request can be closed, as done or refused.');
    }
    $request->set('status', $status)
      ->set('outcome', trim($outcome))
      ->set('handled_by', $this->currentUser->id())
      ->set('closed', $this->time->getRequestTime())
      ->save();
    $patient = $request->get('patient')->entity;
    $this->log($patient instanceof Patient ? $patient : NULL, 'data request ' . $status, (string) (DataRequest::KINDS[(string) $request->get('kind')->value] ?? ''));
  }

  /**
   * Open requests, the one due soonest first.
   *
   * @return \Drupal\ruby_records\Entity\DataRequest[]
   *   The requests.
   */
  public function openRequests(): array {
    $ids = $this->storage('ruby_data_request')->getQuery()->accessCheck(FALSE)
      ->condition('status', 'open')->sort('due')->sort('id')->execute();
    return $this->storage('ruby_data_request')->loadMultiple($ids);
  }

  /**
   * Days an erasure can still be undone (setting, default 30).
   */
  public function eraseGraceDays(): int {
    return max(1, (int) ($this->configFactory->get('ruby_records.settings')->get('erase_grace_days') ?: 30));
  }

  /**
   * Erases a patient's personal details after an approved deletion request.
   *
   * Medical records stay, as the law requires, but no longer say who they
   * belong to. Bookings and online payments for this patient lose their
   * names and contact details too, and family links are removed. An
   * encrypted copy is kept until the erasure becomes final, so a mistake
   * can be undone; then cron destroys the copy.
   *
   * @return int[]
   *   Counts: bookings and payments cleared, family links removed.
   *
   * @throws \RuntimeException
   *   When the request is not an open deletion request.
   */
  public function erasePatient(DataRequest $request): array {
    if ($request->get('kind')->value !== 'deletion' || $request->get('status')->value !== 'open') {
      throw new \RuntimeException('Only an open deletion request can erase a patient.');
    }
    $patient = $request->get('patient')->entity;
    if (!$patient instanceof Patient) {
      throw new \RuntimeException('The patient no longer exists.');
    }
    $person = ['first_name', 'last_name', 'mobile', 'email', 'birth_year', 'sex'];
    $now = $this->time->getRequestTime();
    $bookings = $this->bookingsOf($patient);
    $payments = $this->paymentsOf($patient, array_keys($bookings));
    $links = $this->familyLinks($patient);

    // Copy everything first and encrypt it: if that fails, nothing changes.
    $backup = [
      'patient' => $this->snapshot($patient, $person),
      'bookings' => [],
      'payments' => [],
      'family' => array_map('intval', array_keys($links)),
    ];
    foreach ($bookings as $id => $booking) {
      $backup['bookings'][$id] = $this->snapshot($booking, ['first_name', 'last_name', 'mobile', 'email']);
    }
    foreach ($payments as $id => $payment) {
      $backup['payments'][$id] = $this->snapshot($payment, ['payer_name', 'payer_mobile', 'payer_email']);
    }
    $sealed = $this->seal($backup);

    foreach ($bookings as $booking) {
      $booking->set('first_name', 'Erased')->set('last_name', 'patient')->set('mobile', '')->set('email', NULL)->save();
    }
    foreach ($payments as $payment) {
      $payment->set('payer_name', 'Erased patient')->set('payer_mobile', '')->set('payer_email', NULL)->save();
    }
    foreach ($links as $link) {
      $link->set('removed', $now)->set('removed_by', $this->currentUser->id())->save();
    }
    $patient->set('first_name', 'Erased')
      ->set('last_name', 'patient #' . $patient->id())
      ->set('mobile', '')
      ->set('email', NULL)
      ->set('birth_year', NULL)
      ->set('sex', NULL)
      ->save();
    $counts = ['bookings' => count($bookings), 'payments' => count($payments), 'family' => count($links)];
    $final = $now + $this->eraseGraceDays() * 86400;
    $request->set('erased', $now)
      ->set('erase_backup', $sealed)
      ->set('final_after', $final)
      ->set('restored', NULL)
      ->save();
    $this->closeRequest($request, 'done', sprintf(
      'Personal details erased. Medical records kept without the name. Bookings cleared: %d, payments cleared: %d, family links removed: %d. Can be undone until %s.',
      $counts['bookings'], $counts['payments'], $counts['family'], date('j M Y', $final),
    ));
    $this->log($patient, 'personal details erased', 'After deletion request #' . $request->id());
    return $counts;
  }

  /**
   * Whether an erasure can still be undone.
   */
  public function canUndoErasure(DataRequest $request): bool {
    return !$request->get('erase_backup')->isEmpty()
      && (int) $request->get('final_after')->value > $this->time->getRequestTime();
  }

  /**
   * Puts back everything an erasure removed, before it became final.
   *
   * @throws \RuntimeException
   *   When the erasure is already final or was never made.
   */
  public function undoErasure(DataRequest $request, string $reason): void {
    if (!$this->canUndoErasure($request)) {
      throw new \RuntimeException('This erasure is final and cannot be undone.');
    }
    $backup = $this->unseal((string) $request->get('erase_backup')->value);
    $patient = $request->get('patient')->entity;
    if (!$backup || !$patient instanceof Patient) {
      throw new \RuntimeException('The saved copy could not be read. Nothing was changed.');
    }
    $this->restoreSnapshot($patient, $backup['patient'] ?? []);
    foreach ($this->storage('ruby_booking', TRUE)?->loadMultiple(array_keys($backup['bookings'] ?? [])) ?? [] as $id => $booking) {
      $this->restoreSnapshot($booking, $backup['bookings'][$id]);
    }
    foreach ($this->storage('ruby_payment', TRUE)?->loadMultiple(array_keys($backup['payments'] ?? [])) ?? [] as $id => $payment) {
      $this->restoreSnapshot($payment, $backup['payments'][$id]);
    }
    foreach ($this->storage('ruby_family_link')->loadMultiple($backup['family'] ?? []) as $link) {
      $link->set('removed', NULL)->set('removed_by', NULL)->save();
    }
    $note = trim((string) $request->get('outcome')->value) . "\nErasure undone on " . date('j M Y') . ': ' . trim($reason);
    $request->set('erase_backup', NULL)
      ->set('final_after', NULL)
      ->set('restored', $this->time->getRequestTime())
      ->set('outcome', trim($note))
      ->save();
    $this->log($patient, 'erasure undone', 'Deletion request #' . $request->id() . ': ' . mb_substr(trim($reason), 0, 150));
  }

  /**
   * Makes erasures final once their undo window has passed (cron).
   *
   * @return int
   *   How many saved copies were destroyed.
   */
  public function finaliseErasures(): int {
    $ids = $this->storage('ruby_data_request')->getQuery()->accessCheck(FALSE)
      ->exists('erase_backup')
      ->condition('final_after', $this->time->getRequestTime(), '<=')
      ->execute();
    $done = 0;
    foreach ($this->storage('ruby_data_request')->loadMultiple($ids) as $request) {
      $request->set('erase_backup', NULL)->save();
      $patient = $request->get('patient')->entity;
      $this->log($patient instanceof Patient ? $patient : NULL, 'erasure made final', 'Deletion request #' . $request->id());
      $done++;
    }
    return $done;
  }

  /**
   * The patient's bookings: their visits, or their mobile and first name.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface[]
   *   Bookings by id.
   */
  private function bookingsOf(Patient $patient): array {
    $storage = $this->storage('ruby_booking', TRUE);
    if (!$storage) {
      return [];
    }
    $mobile = (string) $patient->get('mobile')->value;
    $visit_ids = $this->visitIds($patient);
    $query = $storage->getQuery()->accessCheck(FALSE);
    $or = $query->orConditionGroup();
    if ($mobile !== '') {
      // Families often share one mobile number: match the first name too,
      // so a child's or parent's bookings are never cleared by mistake.
      $or->condition($query->andConditionGroup()
        ->condition('mobile', $mobile)
        ->condition('first_name', (string) $patient->get('first_name')->value));
    }
    if ($visit_ids) {
      $or->condition('visit', $visit_ids, 'IN');
    }
    return $or->count() ? $storage->loadMultiple($query->condition($or)->execute()) : [];
  }

  /**
   * The patient's online payments, by their bookings or visits.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface[]
   *   Payments by id.
   */
  private function paymentsOf(Patient $patient, array $booking_ids): array {
    $storage = $this->storage('ruby_payment', TRUE);
    $visit_ids = $this->visitIds($patient);
    if (!$storage || (!$booking_ids && !$visit_ids)) {
      return [];
    }
    $query = $storage->getQuery()->accessCheck(FALSE);
    $or = $query->orConditionGroup();
    if ($booking_ids) {
      $or->condition('booking', $booking_ids, 'IN');
    }
    if ($visit_ids) {
      $or->condition('visit', $visit_ids, 'IN');
    }
    return $storage->loadMultiple($query->condition($or)->execute());
  }

  /**
   * Ids of the patient's visits.
   *
   * @return int[]
   *   Visit ids.
   */
  private function visitIds(Patient $patient): array {
    return array_values($this->storage('ruby_visit')->getQuery()->accessCheck(FALSE)->condition('patient', $patient->id())->execute());
  }

  /**
   * The values of some fields, to put back later.
   */
  private function snapshot(ContentEntityInterface $entity, array $fields): array {
    $values = [];
    foreach ($fields as $field) {
      $values[$field] = $entity->get($field)->value;
    }
    return $values;
  }

  /**
   * Puts back values taken by snapshot().
   */
  private function restoreSnapshot(ContentEntityInterface $entity, array $values): void {
    foreach ($values as $field => $value) {
      if ($entity->hasField($field)) {
        $entity->set($field, $value);
      }
    }
    $entity->save();
  }

  /**
   * Encrypts a value with a key derived from the site's secret.
   */
  private function seal(array $value): string {
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt((string) json_encode($value), 'aes-256-gcm', $this->eraseKey(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === FALSE) {
      throw new \RuntimeException('The erased details could not be encrypted. Nothing was erased.');
    }
    return base64_encode($iv . $tag . $cipher);
  }

  /**
   * Decrypts a value made by seal(); NULL when it can't be read.
   */
  private function unseal(string $sealed): ?array {
    $raw = base64_decode($sealed, TRUE);
    if ($raw === FALSE || strlen($raw) < 29) {
      return NULL;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->eraseKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    $value = $plain === FALSE ? NULL : json_decode($plain, TRUE);
    return is_array($value) ? $value : NULL;
  }

  /**
   * The key for erased-detail copies.
   */
  private function eraseKey(): string {
    return hash_hmac('sha256', 'ruby_records.erase', Settings::getHashSalt(), TRUE);
  }

  /**
   * A patient's family, each as the other patient and how they relate.
   *
   * @return array<int, array{link: \Drupal\ruby_records\Entity\FamilyLink, patient: \Drupal\ruby_queue\Entity\Patient, relation: string}>
   *   The family, by link id.
   */
  public function familyFor(Patient $patient): array {
    $family = [];
    foreach ($this->familyLinks($patient) as $link) {
      $relation = (string) $link->get('relation')->value;
      if ((int) $link->get('patient')->target_id === (int) $patient->id()) {
        $other = $link->get('relative')->entity;
      }
      else {
        $other = $link->get('patient')->entity;
        $relation = FamilyLink::REVERSE[$relation] ?? 'other';
      }
      if ($other instanceof Patient) {
        $family[(int) $link->id()] = ['link' => $link, 'patient' => $other, 'relation' => $relation];
      }
    }
    return $family;
  }

  /**
   * Links a family member: $relative is $patient's $relation.
   *
   * @throws \RuntimeException
   *   When they are the same patient or already linked.
   */
  public function linkFamily(Patient $patient, Patient $relative, string $relation): FamilyLink {
    if ((int) $patient->id() === (int) $relative->id()) {
      throw new \RuntimeException('A patient cannot be linked to themselves.');
    }
    if (!isset(FamilyLink::RELATIONS[$relation])) {
      throw new \InvalidArgumentException('Unknown relation.');
    }
    foreach ($this->familyFor($patient) as $member) {
      if ((int) $member['patient']->id() === (int) $relative->id()) {
        throw new \RuntimeException('These two patients are already linked.');
      }
    }
    /** @var \Drupal\ruby_records\Entity\FamilyLink $link */
    $link = $this->storage('ruby_family_link')->create([
      'patient' => $patient->id(),
      'relative' => $relative->id(),
      'relation' => $relation,
      'created_by' => $this->currentUser->id(),
    ]);
    $link->save();
    $this->log($patient, 'family linked', FamilyLink::RELATIONS[$relation] . ': ' . $relative->label());
    return $link;
  }

  /**
   * Removes a family link.
   */
  public function unlinkFamily(FamilyLink $link): void {
    $patient = $link->get('patient')->entity;
    $link->set('removed', $this->time->getRequestTime())->set('removed_by', $this->currentUser->id())->save();
    $this->log($patient instanceof Patient ? $patient : NULL, 'family link removed', 'Can be restored');
  }

  /**
   * Restores a removed family link.
   */
  public function restoreFamily(FamilyLink $link): void {
    $patient = $link->get('patient')->entity;
    $relative = $link->get('relative')->entity;
    if ($patient instanceof Patient && $relative instanceof Patient) {
      foreach ($this->familyFor($patient) as $member) {
        if ((int) $member['patient']->id() === (int) $relative->id()) {
          throw new \RuntimeException('These two patients are already linked again.');
        }
      }
    }
    $link->set('removed', NULL)->set('removed_by', NULL)->save();
    $this->log($patient instanceof Patient ? $patient : NULL, 'family link restored');
  }

  /**
   * Removed family links of a patient, newest first, to restore.
   *
   * @return \Drupal\ruby_records\Entity\FamilyLink[]
   *   The links.
   */
  public function removedFamilyLinks(Patient $patient): array {
    $query = $this->storage('ruby_family_link')->getQuery()->accessCheck(FALSE);
    $or = $query->orConditionGroup()->condition('patient', $patient->id())->condition('relative', $patient->id());
    $ids = $query->condition($or)->exists('removed')->sort('removed', 'DESC')->range(0, 20)->execute();
    return $this->storage('ruby_family_link')->loadMultiple($ids);
  }

  /**
   * Every family link that involves a patient.
   *
   * @return \Drupal\ruby_records\Entity\FamilyLink[]
   *   The links.
   */
  private function familyLinks(Patient $patient): array {
    $query = $this->storage('ruby_family_link')->getQuery()->accessCheck(FALSE);
    $or = $query->orConditionGroup()->condition('patient', $patient->id())->condition('relative', $patient->id());
    return $this->storage('ruby_family_link')->loadMultiple($query->condition($or)->notExists('removed')->execute());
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
  public function storage(string $type, bool $optional = FALSE): ?EntityStorageInterface {
    if ($optional && !$this->entityTypeManager->hasDefinition($type)) {
      return NULL;
    }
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
