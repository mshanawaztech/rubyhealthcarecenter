<?php

declare(strict_types=1);

namespace Drupal\ruby_clinic;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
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
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly QueueManager $queue,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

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
    }
    $consultation->save();
    if ($visit) {
      $this->queue->log($visit, $finish ? 'consultation finished' : 'consultation saved', $visit->status(), $visit->status(), sprintf('%d medicine(s)', count($medicines)));
      if ($finish && $visit->canMoveTo('completed')) {
        $this->queue->moveTo($visit, 'completed');
      }
    }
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
      $meds[] = implode(' · ', array_filter([$item['name'], $item['dose'], $item['when'], $item['days'] !== '' ? $item['days'] . ' days' : '', $item['note']]));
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
