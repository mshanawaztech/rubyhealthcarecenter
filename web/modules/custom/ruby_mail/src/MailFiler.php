<?php

declare(strict_types=1);

namespace Drupal\ruby_mail;

use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;

/**
 * Files new inbox emails against the patient, booking or applicant.
 *
 * Matching is by the sender's email address only. Nothing of the email is
 * copied: a filed email is a pointer, opened live in Clinic mail.
 */
final class MailFiler {

  /**
   * State key: the highest inbox message number already looked at.
   */
  public const LAST_UID = 'ruby_mail.filer_last_uid';

  /**
   * Inbox messages looked at per run, newest first.
   */
  public const PER_RUN = 50;

  /**
   * Constructs the filer.
   */
  public function __construct(
    private readonly MailboxClient $mailbox,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly StateInterface $state,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Looks at new inbox emails and files them (cron).
   *
   * @return int
   *   How many filings were added.
   */
  public function fileNew(): int {
    if (!$this->mailbox->isConfigured()) {
      return 0;
    }
    $items = $this->mailbox->listFolder('inbox', 0, self::PER_RUN)['items'];
    return $this->fileItems($items);
  }

  /**
   * Files inbox items (uid, from, date) that have not been looked at yet.
   *
   * @param array $items
   *   Items as MailboxClient::listFolder() gives them.
   *
   * @return int
   *   How many filings were added.
   */
  public function fileItems(array $items): int {
    $last = (int) $this->state->get(self::LAST_UID, 0);
    $highest = $last;
    $added = 0;
    foreach ($items as $item) {
      $uid = (int) $item['uid'];
      $highest = max($highest, $uid);
      if ($uid <= $last) {
        continue;
      }
      $email = self::emailFrom((string) $item['from']);
      if ($email === '') {
        continue;
      }
      foreach ($this->matches($email) as [$type, $id]) {
        $this->storage()->create([
          'uid_in_box' => $uid,
          'message_id' => (string) ($item['message_id'] ?? ''),
          'from_email' => $email,
          'received' => $item['date'] ?? NULL,
          'target_type' => $type,
          'target_id' => $id,
        ])->save();
        $added++;
      }
    }
    $this->state->set(self::LAST_UID, $highest);
    if ($added) {
      $this->logger->notice('Filed @count new inbox email(s) against patients, bookings or applicants.', ['@count' => $added]);
    }
    return $added;
  }

  /**
   * Records an address belongs to: patients, else bookings, plus applicants.
   *
   * @return array<int, array{0: string, 1: int}>
   *   Entity type and id pairs.
   */
  public function matches(string $email): array {
    $email = mb_strtolower(trim($email));
    $found = [];
    $patients = $this->idsByEmail('ruby_patient', $email);
    foreach ($patients as $id) {
      $found[] = ['ruby_patient', $id];
    }
    if (!$patients) {
      // Only the newest booking, so one email is not filed many times.
      $bookings = $this->idsByEmail('ruby_booking', $email);
      if ($bookings) {
        $found[] = ['ruby_booking', max($bookings)];
      }
    }
    foreach ($this->idsByEmail('ruby_job_application', $email) as $id) {
      $found[] = ['ruby_job_application', $id];
    }
    return $found;
  }

  /**
   * Filed emails for one record, newest first.
   *
   * @return \Drupal\ruby_mail\Entity\MailLink[]
   *   The filed emails.
   */
  public function linksFor(string $type, int $id, int $limit = 20): array {
    $ids = $this->storage()->getQuery()->accessCheck(FALSE)
      ->condition('target_type', $type)
      ->condition('target_id', $id)
      ->sort('received', 'DESC')
      ->range(0, $limit)
      ->execute();
    return $this->storage()->loadMultiple($ids);
  }

  /**
   * The newest filed emails, for the overview page.
   *
   * @return \Drupal\ruby_mail\Entity\MailLink[]
   *   The filed emails.
   */
  public function recent(int $limit = 100): array {
    $ids = $this->storage()->getQuery()->accessCheck(FALSE)
      ->sort('received', 'DESC')
      ->sort('id', 'DESC')
      ->range(0, $limit)
      ->execute();
    return $this->storage()->loadMultiple($ids);
  }

  /**
   * Where a filed email's record is, for staff.
   */
  public function targetUrl(string $type, int $id): ?Url {
    return match ($type) {
      'ruby_patient' => Url::fromRoute('ruby_records.patient', ['ruby_patient' => $id]),
      'ruby_booking' => Url::fromRoute('ruby_booking.reception'),
      'ruby_job_application' => Url::fromRoute('ruby_careers.pipeline'),
      default => NULL,
    };
  }

  /**
   * The address part of "Name <address>".
   */
  public static function emailFrom(string $from): string {
    if (preg_match('/<([^>]+)>/', $from, $m)) {
      $from = $m[1];
    }
    $from = mb_strtolower(trim($from));
    return filter_var($from, FILTER_VALIDATE_EMAIL) ? $from : '';
  }

  /**
   * Ids of an entity type with this email, if the type exists.
   *
   * @return int[]
   *   The ids.
   */
  private function idsByEmail(string $type, string $email): array {
    if (!$this->entityTypeManager->hasDefinition($type)) {
      return [];
    }
    $ids = $this->entityTypeManager->getStorage($type)->getQuery()->accessCheck(FALSE)
      ->condition('email', $email)
      ->range(0, 5)
      ->execute();
    return array_map('intval', array_values($ids));
  }

  /**
   * Filed email storage.
   */
  private function storage(): EntityStorageInterface {
    return $this->entityTypeManager->getStorage('ruby_mail_link');
  }

}
