<?php

declare(strict_types=1);

namespace Drupal\ruby_clinic;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\ruby_clinic\Entity\Consultation;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;

/**
 * Writes, finishes and reads consultations, and logs every read.
 */
final class ClinicalRecords {

  /**
   * Prescription checks allowed per address per hour.
   */
  public const VERIFY_PER_HOUR = 30;

  /**
   * Constructs the service.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The queue, for status changes and the audit log.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The staff member.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   Flood control, limiting wrong codes on a patient link.
   * @param \Drupal\Core\Mail\MailManagerInterface $mailManager
   *   The mail manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly QueueManager $queue,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly FloodInterface $flood,
    private readonly MailManagerInterface $mailManager,
  ) {}

  /**
   * Wrong codes allowed per link and address in LINK_WINDOW seconds.
   */
  public const LINK_ATTEMPTS = 5;

  /**
   * Window for LINK_ATTEMPTS, in seconds.
   */
  public const LINK_WINDOW = 3600;

  /**
   * Patients whose follow-up is due, for reception to call.
   *
   * Finished consultations with a follow-up date from a few days ago to a
   * few days ahead. Left out: patients seen again since, and patients who
   * already have a booking from today on. No clinical details are returned.
   *
   * @return array<int, array{patient: \Drupal\ruby_queue\Entity\Patient, date: string}>
   *   Patient and follow-up date, soonest first.
   */
  public function followUpsDue(int $back = 3, int $ahead = 3): array {
    $today = new \DateTimeImmutable($this->queue->today());
    $ids = $this->entityTypeManager->getStorage('ruby_consultation')->getQuery()->accessCheck(FALSE)
      ->condition('status', 'final')
      ->condition('follow_up', $today->modify("-$back day")->format('Y-m-d'), '>=')
      ->condition('follow_up', $today->modify("+$ahead day")->format('Y-m-d'), '<=')
      ->sort('follow_up')
      ->range(0, 200)
      ->execute();
    $due = [];
    foreach ($this->entityTypeManager->getStorage('ruby_consultation')->loadMultiple($ids) as $consultation) {
      $patient = $consultation->get('patient')->entity;
      if (!$patient instanceof Patient || isset($due[(int) $patient->id()])) {
        continue;
      }
      $later = $this->entityTypeManager->getStorage('ruby_consultation')->getQuery()->accessCheck(FALSE)
        ->condition('patient', $patient->id())
        ->condition('id', $consultation->id(), '>')
        ->count()
        ->execute();
      if ($later || $this->hasBookingAhead($patient, $today->format('Y-m-d'))) {
        continue;
      }
      $due[(int) $patient->id()] = ['patient' => $patient, 'date' => (string) $consultation->get('follow_up')->value];
    }
    return array_values($due);
  }

  /**
   * Whether a patient's mobile has an open booking from a date on.
   */
  private function hasBookingAhead(Patient $patient, string $date): bool {
    $mobile = (string) $patient->get('mobile')->value;
    if ($mobile === '' || !$this->entityTypeManager->hasDefinition('ruby_booking')) {
      return FALSE;
    }
    return (bool) $this->entityTypeManager->getStorage('ruby_booking')->getQuery()->accessCheck(FALSE)
      ->condition('mobile', $mobile)
      ->condition('booking_date', $date, '>=')
      ->condition('status', ['booked', 'checked_in'], 'IN')
      ->count()
      ->execute();
  }

  /**
   * The consultation for a visit, optionally starting one.
   */
  public function forVisit(Visit $visit, bool $create = FALSE): ?Consultation {
    $storage = $this->entityTypeManager->getStorage('ruby_consultation');
    $found = $storage->loadByProperties(['visit' => $visit->id()]);
    $consultation = reset($found);
    if ($consultation instanceof Consultation) {
      return $consultation;
    }
    if (!$create) {
      return NULL;
    }
    /** @var \Drupal\ruby_clinic\Entity\Consultation $consultation */
    $consultation = $storage->create([
      'visit' => $visit->id(),
      'patient' => $visit->get('patient')->target_id,
      'doctor' => $this->currentUser->id(),
      'status' => 'draft',
    ]);
    return $consultation;
  }

  /**
   * A patient's finished consultations, newest first.
   *
   * @return \Drupal\ruby_clinic\Entity\Consultation[]
   *   Up to $limit consultations.
   */
  public function history(Patient $patient, ?Visit $except = NULL, int $limit = 10): array {
    $storage = $this->entityTypeManager->getStorage('ruby_consultation');
    $query = $storage->getQuery()->accessCheck(FALSE)
      ->condition('patient', $patient->id())
      ->condition('status', 'final')
      ->sort('finished', 'DESC')
      ->range(0, $limit);
    if ($except) {
      $query->condition('visit', $except->id(), '<>');
    }
    return $storage->loadMultiple($query->execute());
  }

  /**
   * Records in the audit log that a clinical record was read, and where.
   */
  public function logView(Consultation $consultation, string $where): void {
    $visit = $consultation->visit();
    if ($visit) {
      $this->queue->log($visit, 'record viewed', $visit->status(), $visit->status(), $where);
    }
  }

  /**
   * Saves the doctor's entries; finishing locks it and completes the visit.
   *
   * @param \Drupal\ruby_clinic\Entity\Consultation $consultation
   *   A draft consultation.
   * @param array $values
   *   complaint, findings, diagnosis, advice, follow_up (Y-m-d or ''), and
   *   medicines (rows with name, dose, when, days, note).
   * @param bool $finish
   *   TRUE to finish and lock it.
   *
   * @throws \LogicException
   *   If the consultation is already finished.
   */
  public function save(Consultation $consultation, array $values, bool $finish): void {
    if ($consultation->isFinal()) {
      throw new \LogicException('A finished consultation can only get correction notes.');
    }
    foreach (['complaint', 'findings', 'diagnosis', 'advice'] as $name) {
      $consultation->set($name, trim((string) ($values[$name] ?? '')));
    }
    $medicines = [];
    foreach ($values['medicines'] ?? [] as $row) {
      $name = trim((string) ($row['name'] ?? ''));
      if ($name === '') {
        continue;
      }
      $medicines[] = [
        'name' => mb_substr($name, 0, 120),
        'dose' => mb_substr(trim((string) ($row['dose'] ?? '')), 0, 40),
        'when' => mb_substr(trim((string) ($row['when'] ?? '')), 0, 40),
        'days' => mb_substr(trim((string) ($row['days'] ?? '')), 0, 20),
        'note' => mb_substr(trim((string) ($row['note'] ?? '')), 0, 120),
      ];
    }
    $consultation->set('medicines', json_encode($medicines, JSON_UNESCAPED_UNICODE));
    $follow_up = (string) ($values['follow_up'] ?? '');
    $consultation->set('follow_up', preg_match('/^\d{4}-\d{2}-\d{2}$/', $follow_up) ? $follow_up : NULL);
    if ($consultation->get('doctor')->isEmpty()) {
      $consultation->set('doctor', $this->currentUser->id());
    }
    $visit = $consultation->visit();
    if ($finish) {
      $consultation->set('status', 'final');
      $consultation->set('finished', $this->time->getRequestTime());
      $this->prepareLink($consultation);
    }
    $consultation->save();
    if ($visit) {
      $this->queue->log($visit, $finish ? 'consultation finished' : 'consultation saved', $visit->status(), $visit->status(), sprintf('%d medicine(s)', count($medicines)));
      if ($finish && $visit->canMoveTo('completed')) {
        $this->queue->moveTo($visit, 'completed');
      }
    }
    $email = $finish ? trim((string) $consultation->patient()?->get('email')->value) : '';
    if ($email !== '') {
      $this->sendLink($consultation, $email);
    }
  }

  /**
   * The prescription as escaped HTML.
   *
   * Shared by the print page and the patient's link page.
   */
  public function prescriptionBody(Consultation $consultation): string {
    $body = '';
    foreach (['complaint' => 'Complaint', 'findings' => 'Findings', 'diagnosis' => 'Diagnosis'] as $field => $label) {
      $value = trim((string) $consultation->get($field)->value);
      if ($value !== '') {
        $body .= '<p><b>' . $label . ':</b> ' . nl2br(Html::escape($value)) . '</p>';
      }
    }
    $rows = '';
    foreach ($consultation->medicines() as $i => $item) {
      $rows .= '<tr><td>' . ($i + 1) . '</td><td><b>' . Html::escape($item['name']) . '</b>'
        . ($item['note'] !== '' ? '<br><small>' . Html::escape($item['note']) . '</small>' : '')
        . '</td><td>' . Html::escape($item['dose']) . '</td><td>' . Html::escape($item['when']) . '</td><td>'
        . Html::escape($item['days'] !== '' ? $item['days'] . ' days' : '') . '</td></tr>';
    }
    if ($rows !== '') {
      $body .= '<h2>℞</h2><table class="rx"><thead><tr><th>#</th><th>Medicine</th><th>Dose</th><th>When</th><th>For</th></tr></thead><tbody>' . $rows . '</tbody></table>';
    }
    if ($advice = trim((string) $consultation->get('advice')->value)) {
      $body .= '<p><b>Advice:</b> ' . nl2br(Html::escape($advice)) . '</p>';
    }
    if ($date = $consultation->get('follow_up')->value) {
      $body .= '<p><b>Follow-up:</b> ' . Html::escape(date('l, j F Y', strtotime($date))) . '</p>';
    }
    if ($corrections = trim((string) $consultation->get('corrections')->value)) {
      $body .= '<p class="corr"><b>Corrections:</b><br>' . nl2br(Html::escape($corrections)) . '</p>';
    }
    return $body;
  }

  /**
   * Gives a consultation its patient link and code, if it has none yet.
   *
   * Does not save; the caller saves.
   */
  public function prepareLink(Consultation $consultation): void {
    if (!$consultation->get('link_token')->isEmpty()) {
      return;
    }
    $days = max(1, (int) ($this->configFactory->get('ruby_clinic.settings')->get('link_days') ?? 90));
    $consultation->set('link_token', Crypt::randomBytesBase64(32));
    $consultation->set('link_code', sprintf('%06d', random_int(0, 999999)));
    $consultation->set('link_until', $this->time->getRequestTime() + $days * 86400);
  }

  /**
   * The code that proves a printed prescription came from this clinic.
   *
   * Derived from the consultation and the moment it was finished, signed
   * with the site's secret, so nothing extra is stored and it can't be
   * guessed or forged.
   */
  public function verifyToken(Consultation $consultation): string {
    $data = 'rx-verify:' . $consultation->id() . ':' . (int) $consultation->get('finished')->value;
    $raw = hash_hmac('sha256', $data, Settings::getHashSalt(), TRUE);
    return substr(rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 0, 22);
  }

  /**
   * Whether a verification code belongs to this finished consultation.
   */
  public function isGenuine(Consultation $consultation, string $token): bool {
    return $consultation->isFinal() && hash_equals($this->verifyToken($consultation), $token);
  }

  /**
   * The public address printed as a QR code on the prescription.
   */
  public function verifyUrl(Consultation $consultation): string {
    return Url::fromRoute('ruby_clinic.verify', [
      'ruby_consultation' => $consultation->id(),
      'token' => $this->verifyToken($consultation),
    ], ['absolute' => TRUE])->toString();
  }

  /**
   * Whether this address may check another prescription now.
   */
  public function verifyAllowed(string $ip): bool {
    if (!$this->flood->isAllowed('ruby_clinic.verify', self::VERIFY_PER_HOUR, 3600, $ip)) {
      return FALSE;
    }
    $this->flood->register('ruby_clinic.verify', 3600, $ip);
    return TRUE;
  }

  /**
   * The prescription's patient-link address, or '' when none was created.
   */
  public function linkUrl(Consultation $consultation): string {
    $token = (string) $consultation->get('link_token')->value;
    return $token === '' ? '' : Url::fromRoute('ruby_clinic.patient_link', ['token' => $token], ['absolute' => TRUE])->toString();
  }

  /**
   * The finished, unexpired consultation behind a patient link token.
   */
  public function findByToken(string $token): ?Consultation {
    if ($token === '' || strlen($token) > 64) {
      return NULL;
    }
    $found = $this->entityTypeManager->getStorage('ruby_consultation')->loadByProperties(['link_token' => $token]);
    $consultation = reset($found);
    if (!$consultation instanceof Consultation || !$consultation->isFinal()
      || !hash_equals((string) $consultation->get('link_token')->value, $token)
      || (int) $consultation->get('link_until')->value < $this->time->getRequestTime()) {
      return NULL;
    }
    return $consultation;
  }

  /**
   * Whether more codes may be tried on this link from this address.
   */
  public function linkAttemptAllowed(Consultation $consultation, string $ip): bool {
    return $this->flood->isAllowed('ruby_clinic.patient_link', self::LINK_ATTEMPTS, self::LINK_WINDOW, $consultation->id() . ':' . $ip);
  }

  /**
   * Checks a code; wrong codes count towards the limit.
   */
  public function checkLinkCode(Consultation $consultation, string $code, string $ip): bool {
    $expected = (string) $consultation->get('link_code')->value;
    $ok = $expected !== '' && hash_equals($expected, preg_replace('/\D/', '', $code) ?? '');
    if (!$ok) {
      $this->flood->register('ruby_clinic.patient_link', self::LINK_WINDOW, $consultation->id() . ':' . $ip);
    }
    return $ok;
  }

  /**
   * Emails the patient their link: no code, no medical details.
   *
   * @return bool
   *   Whether the mail system accepted the message.
   */
  public function sendLink(Consultation $consultation, string $email): bool {
    $url = $this->linkUrl($consultation);
    if ($url === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      return FALSE;
    }
    $result = $this->mailManager->mail('ruby_clinic', 'prescription_link', $email, 'en', [
      'name' => (string) $consultation->patient()?->get('first_name')->value,
      'url' => $url,
      'until' => $this->dateFormatter->format((int) $consultation->get('link_until')->value, 'custom', 'j F Y', QueueManager::TIMEZONE),
      'from' => (string) ($this->configFactory->get('ruby_clinic.settings')->get('mail_from') ?: ''),
    ]);
    $sent = !empty($result['result']);
    if ($visit = $consultation->visit()) {
      $this->queue->log($visit, $sent ? 'link emailed' : 'link email failed', $visit->status(), $visit->status(), 'prescription link');
    }
    return $sent;
  }

  /**
   * Appends a dated correction note to a finished consultation.
   */
  public function addCorrection(Consultation $consultation, string $text): void {
    $text = trim($text);
    if ($text === '') {
      return;
    }
    $stamp = $this->dateFormatter->format($this->time->getRequestTime(), 'custom', 'j M Y, H:i', QueueManager::TIMEZONE);
    $line = sprintf('[%s, %s] %s', $stamp, $this->currentUser->getDisplayName(), $text);
    $existing = (string) $consultation->get('corrections')->value;
    $consultation->set('corrections', $existing === '' ? $line : $existing . "\n" . $line);
    $consultation->save();
    if ($visit = $consultation->visit()) {
      $this->queue->log($visit, 'correction added', $visit->status(), $visit->status(), 'correction note');
    }
  }

  /**
   * Today's vitals for a visit as one line, e.g. "BP 130/84 · Pulse 78".
   */
  public static function vitalsLine(Visit $visit): string {
    $parts = [];
    if ($visit->get('bp_systolic')->value && $visit->get('bp_diastolic')->value) {
      $parts[] = 'BP ' . $visit->get('bp_systolic')->value . '/' . $visit->get('bp_diastolic')->value;
    }
    foreach ([
      'pulse' => 'Pulse %s',
      'temperature_c' => 'Temp %s °C',
      'weight_kg' => 'Wt %s kg',
      'spo2' => 'SpO₂ %s%%',
    ] as $field => $format) {
      $value = $visit->get($field)->value;
      if ($value !== NULL && $value !== '') {
        $parts[] = sprintf($format, rtrim(rtrim((string) $value, '0'), '.'));
      }
    }
    return implode(' · ', $parts);
  }

  /**
   * A finished consultation as a render array, for history and records.
   *
   * Logs the view; call it only when the record is actually shown.
   */
  public function summary(Consultation $consultation, string $where): array {
    $this->logView($consultation, $where);
    $visit = $consultation->visit();
    $doctor = $this->doctorDetails((int) $consultation->get('doctor')->target_id);
    $when = $consultation->get('finished')->value
      ? $this->dateFormatter->format((int) $consultation->get('finished')->value, 'custom', 'j M Y', QueueManager::TIMEZONE)
      : '';
    $lines = [];
    foreach (['complaint' => 'Complaint', 'findings' => 'Findings', 'diagnosis' => 'Diagnosis', 'advice' => 'Advice'] as $field => $label) {
      $value = trim((string) $consultation->get($field)->value);
      if ($value !== '') {
        $lines[] = ['#markup' => '<p><strong>' . $label . ':</strong> ' . nl2br(Html::escape($value)) . '</p>'];
      }
    }
    $meds = [];
    foreach ($consultation->medicines() as $item) {
      $meds[] = implode(' · ', array_filter([
        $item['name'],
        $item['dose'],
        $item['when'],
        $item['days'] !== '' ? $item['days'] . ' days' : '',
        $item['note'],
      ]));
    }
    if ($meds) {
      $lines[] = ['#theme' => 'item_list', '#title' => 'Medicines', '#items' => $meds];
    }
    if ($date = $consultation->get('follow_up')->value) {
      $lines[] = ['#markup' => '<p><strong>Follow-up:</strong> ' . Html::escape(date('j M Y', strtotime($date))) . '</p>'];
    }
    if ($corrections = trim((string) $consultation->get('corrections')->value)) {
      $lines[] = ['#markup' => '<p class="rc-corrections"><strong>Corrections:</strong><br>' . nl2br(Html::escape($corrections)) . '</p>'];
    }
    return [
      '#type' => 'details',
      '#title' => trim($when . ' · ' . ($visit ? $visit->get('token')->value : '') . ' · ' . $doctor['name'] . ($consultation->get('diagnosis')->value ? ' · ' . mb_strimwidth((string) $consultation->get('diagnosis')->value, 0, 60, '…') : ''), ' ·'),
      '#open' => FALSE,
      'body' => $lines,
    ];
  }

  /**
   * The clinic medicine list.
   *
   * @return array[]
   *   Each with name, dose, when and days (defaults for the prescription).
   */
  public function medicineList(): array {
    $list = [];
    foreach ($this->configFactory->get('ruby_clinic.settings')->get('medicines') ?? [] as $line) {
      $parts = array_map('trim', explode('|', (string) $line));
      if (($parts[0] ?? '') === '') {
        continue;
      }
      $list[] = [
        'name' => $parts[0],
        'dose' => $parts[1] ?? '',
        'when' => $parts[2] ?? '',
        'days' => $parts[3] ?? '',
      ];
    }
    return $list;
  }

  /**
   * The doctor's name, qualifications and registration for the letterhead.
   *
   * Taken from the doctor's profile page (the one they are the author of);
   * falls back to the account name.
   */
  public function doctorDetails(?int $uid): array {
    $details = ['name' => '', 'qualifications' => '', 'registration' => ''];
    if (!$uid) {
      return $details;
    }
    $nodes = $this->entityTypeManager->getStorage('node')->loadByProperties(['type' => 'doctor', 'uid' => $uid]);
    $node = reset($nodes);
    if ($node instanceof NodeInterface) {
      $details['name'] = $node->label();
      foreach (['qualifications' => 'field_qualifications', 'registration' => 'field_registration_number'] as $key => $field) {
        if ($node->hasField($field) && !$node->get($field)->isEmpty()) {
          $details[$key] = (string) $node->get($field)->value;
        }
      }
    }
    if ($details['name'] === '') {
      $account = $this->entityTypeManager->getStorage('user')->load($uid);
      $details['name'] = $account ? $account->getDisplayName() : '';
    }
    return $details;
  }

}
