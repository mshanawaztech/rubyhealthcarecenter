<?php

declare(strict_types=1);

namespace Drupal\ruby_alerts;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\ruby_alerts\Entity\Alert;
use Drupal\ruby_queue\QueueManager;
use Psr\Log\LoggerInterface;

/**
 * Which website alerts show today, in the page's language.
 */
final class AlertManager {

  /**
   * Order on the page: most urgent first.
   */
  private const ORDER = ['urgent' => 0, 'warning' => 1, 'info' => 2];

  /**
   * Constructs the service.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly QueueManager $queue,
    private readonly AccountInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Alerts to show now, ready for the page.
   *
   * @return array
   *   Rows with id, level, text, link and whether visitors may close it.
   */
  public function current(string $langcode, ?string $today = NULL): array {
    $today ??= $this->queue->today();
    $rows = [];
    foreach ($this->alerts() as $alert) {
      if (!$alert->showsOn($today)) {
        continue;
      }
      $level = (string) $alert->get('level')->value;
      $rows[] = [
        'id' => (int) $alert->id(),
        'level' => $level,
        'text' => $alert->messageIn($langcode),
        'link' => $this->link((string) $alert->get('link')->value),
        'closable' => $level !== 'urgent',
        // Changing the text makes a closed alert show again.
        'key' => $alert->id() . '-' . $alert->get('changed')->value,
      ];
    }
    usort($rows, fn($a, $b) => (self::ORDER[$a['level']] ?? 9) <=> (self::ORDER[$b['level']] ?? 9) ?: $b['id'] <=> $a['id']);
    return $rows;
  }

  /**
   * Today in the clinic's time zone (Y-m-d).
   */
  public function today(): string {
    return $this->queue->today();
  }

  /**
   * Seconds until the next clinic midnight, when the set of alerts can change.
   */
  public function secondsToMidnight(): int {
    $zone = new \DateTimeZone(QueueManager::TIMEZONE);
    $now = (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone($zone);
    return max(60, $now->modify('tomorrow')->getTimestamp() - $now->getTimestamp());
  }

  /**
   * All alerts, newest first.
   *
   * @return \Drupal\ruby_alerts\Entity\Alert[]
   *   The alerts.
   */
  public function alerts(bool $removed = FALSE): array {
    $ids = $this->storage()->getQuery()->accessCheck(FALSE)
      ->condition('removed', NULL, $removed ? 'IS NOT NULL' : 'IS NULL')
      ->sort('id', 'DESC')
      ->execute();
    return array_values($this->storage()->loadMultiple($ids));
  }

  /**
   * Removes or restores an alert.
   */
  public function toggle(int $id, bool $remove): bool {
    $alert = $this->storage()->load($id);
    if (!$alert instanceof Alert) {
      return FALSE;
    }
    $alert->set('removed', $remove ? $this->time->getRequestTime() : NULL)
      ->set('changed_by', $this->currentUser->id())
      ->save();
    $this->logger->notice('Alert @id @action by @user.', [
      '@id' => $id,
      '@action' => $remove ? 'removed' : 'restored',
      '@user' => $this->currentUser->getAccountName(),
    ]);
    return TRUE;
  }

  /**
   * A safe link: a path on this site or an https address; anything else none.
   */
  private function link(string $link): ?string {
    $link = trim($link);
    if ($link === '') {
      return NULL;
    }
    if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
      return Url::fromUserInput($link)->toString();
    }
    return str_starts_with($link, 'https://') ? $link : NULL;
  }

  /**
   * The alert storage.
   */
  private function storage(): EntityStorageInterface {
    return $this->entityTypeManager->getStorage('ruby_alert');
  }

}
