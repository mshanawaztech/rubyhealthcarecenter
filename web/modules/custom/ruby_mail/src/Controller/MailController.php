<?php

declare(strict_types=1);

namespace Drupal\ruby_mail\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\Url;
use Drupal\ruby_mail\MailboxClient;
use Drupal\ruby_mail\MessageSanitizer;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Inbox, Sent, a single message, attachments and message actions.
 */
final class MailController extends ControllerBase {

  /**
   * The mailbox client.
   *
   * @var \Drupal\ruby_mail\MailboxClient
   */
  protected $mailbox;

  /**
   * The pager manager.
   *
   * @var \Drupal\Core\Pager\PagerManagerInterface
   */
  protected $pagerManager;

  /**
   * The date formatter.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected $dateFormatter;

  /**
   * Constructs the controller.
   *
   * @param \Drupal\ruby_mail\MailboxClient $mailbox
   *   The mailbox client.
   * @param \Drupal\Core\Pager\PagerManagerInterface $pagerManager
   *   The pager manager.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   */
  public function __construct(MailboxClient $mailbox, PagerManagerInterface $pagerManager, DateFormatterInterface $dateFormatter) {
    $this->mailbox = $mailbox;
    $this->pagerManager = $pagerManager;
    $this->dateFormatter = $dateFormatter;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_mail.mailbox'),
      $container->get('pager.manager'),
      $container->get('date.formatter'),
    );
  }

  /**
   * A folder listing, newest first.
   */
  public function folder(string $box): array {
    $build = $this->base();
    if (!$this->mailbox->isConfigured()) {
      return $build + $this->notConfigured();
    }
    $per_page = max(5, (int) ($this->config('ruby_mail.settings')->get('page_size') ?: 25));
    $page = $this->pagerManager->findPage();
    try {
      $result = $this->mailbox->listFolder($box, $page, $per_page);
    }
    catch (\Throwable $e) {
      return $build + $this->unreachable($e);
    }
    $this->pagerManager->createPager($result['total'], $per_page);
    $rows = [];
    foreach ($result['items'] as $item) {
      $url = Url::fromRoute('ruby_mail.message', ['box' => $box, 'uid' => $item['uid']]);
      $rows[] = [
        'class' => $item['seen'] ? ['rm-row'] : ['rm-row', 'rm-row--unread'],
        'data' => [
          $box === 'sent' ? $item['to'] : $item['from'],
          [
            'data' => [
              '#type' => 'link',
              '#title' => $item['subject'] !== '' ? $item['subject'] : $this->t('(no subject)'),
              '#url' => $url,
            ],
          ],
          $item['date'] ? $this->dateFormatter->format($item['date'], 'custom', 'j M, H:i') : '',
        ],
      ];
    }
    $build['list'] = [
      '#type' => 'table',
      '#header' => [
        $box === 'sent' ? $this->t('To') : $this->t('From'),
        $this->t('Subject'),
        $this->t('Date'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No messages.'),
      '#attributes' => ['class' => ['rm-list']],
    ];
    $build['pager'] = ['#type' => 'pager'];
    return $build;
  }

  /**
   * One message, marked read when opened.
   */
  public function message(string $box, int $uid): array {
    $build = $this->base();
    if (!$this->mailbox->isConfigured()) {
      return $build + $this->notConfigured();
    }
    try {
      $message = $this->mailbox->message($box, $uid);
      if ($message && !$message['seen']) {
        $this->mailbox->setSeen($box, $uid, TRUE);
      }
    }
    catch (\Throwable $e) {
      return $build + $this->unreachable($e);
    }
    if (!$message) {
      throw new NotFoundHttpException();
    }
    $build['#title'] = $message['subject'] !== '' ? $message['subject'] : $this->t('(no subject)');

    $actions = [];
    $actions[] = $this->button($this->t('Reply'), $this->composeUrl($box, $uid, 'reply'), TRUE);
    $actions[] = $this->button($this->t('Reply all'), $this->composeUrl($box, $uid, 'all'));
    $actions[] = $this->button($this->t('Forward'), $this->composeUrl($box, $uid, 'forward'));
    $actions[] = $this->button($this->t('Mark unread'), $this->actionUrl($box, $uid, 'unread'));
    if ($box !== 'trash') {
      $actions[] = $this->button($this->t('Delete'), $this->actionUrl($box, $uid, 'trash'));
    }
    $build['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rm-actions']],
      'links' => $actions,
    ];

    $date = $message['date'] ? $this->dateFormatter->format($message['date'], 'custom', 'l, j F Y, H:i') : '';
    $meta = [
      [$this->t('From'), $message['from']],
      [$this->t('To'), $message['to']],
      [$this->t('Cc'), $message['cc']],
      [$this->t('Date'), $date],
    ];
    $items = [];
    foreach ($meta as [$label, $value]) {
      if ($value !== '') {
        $items[] = ['#markup' => '<strong>' . $label . ':</strong> ' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8')];
      }
    }
    $build['meta'] = ['#theme' => 'item_list', '#items' => $items, '#attributes' => ['class' => ['rm-meta']]];

    if ($message['attachments']) {
      $files = [];
      foreach ($message['attachments'] as $file) {
        $files[] = [
          '#type' => 'link',
          '#title' => $file['filename'] . ' (' . ByteSizeMarkup::create($file['size']) . ')',
          '#url' => Url::fromRoute('ruby_mail.attachment', ['box' => $box, 'uid' => $uid, 'index' => $file['index']]),
        ];
      }
      $build['files'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('Attachments'),
        '#items' => $files,
        '#attributes' => ['class' => ['rm-files']],
      ];
    }

    $body = $message['html'] !== ''
      ? MessageSanitizer::html($message['html'])
      : MessageSanitizer::text($message['text']);
    $build['body'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rm-body']],
      // Already filtered by MessageSanitizer; Markup stops a second escape.
      'content' => ['#markup' => Markup::create($body)],
    ];
    if ($message['html'] !== '') {
      $note = $this->t('Images in this email are hidden for privacy. Open it in Zoho Mail to see them.');
      $build['note'] = ['#markup' => '<p class="rm-note">' . $note . '</p>'];
    }
    return $build;
  }

  /**
   * Downloads an attachment. Always as a download, never shown in the page.
   */
  public function attachment(string $box, int $uid, int $index): Response {
    try {
      $file = $this->mailbox->attachment($box, $uid, $index);
    }
    catch (\Throwable $e) {
      $this->getLogger('ruby_mail')->error('Attachment download failed: @message', ['@message' => $e->getMessage()]);
      return new Response('The mailbox could not be reached. Please try again.', 503, [
        'Cache-Control' => 'no-store, private',
      ]);
    }
    if (!$file) {
      throw new NotFoundHttpException();
    }
    $name = $file['filename'];
    return new Response($file['contents'], 200, [
      'Content-Type' => 'application/octet-stream',
      'Content-Disposition' => 'attachment; filename="' . addcslashes($name, '"\\') . '"; filename*=UTF-8\'\'' . rawurlencode($name),
      'X-Content-Type-Options' => 'nosniff',
      'Cache-Control' => 'no-store, private',
    ]);
  }

  /**
   * Marks read or unread, or moves to Trash (CSRF-protected link).
   */
  public function action(string $box, int $uid, string $action): RedirectResponse {
    try {
      if ($action === 'trash') {
        $this->mailbox->trash($box, $uid);
        $this->messenger()->addStatus($this->t('Moved to Trash. It can be restored from Trash in Zoho Mail.'));
        return $this->redirect($box === 'sent' ? 'ruby_mail.sent' : 'ruby_mail.inbox');
      }
      $this->mailbox->setSeen($box, $uid, $action === 'read');
      if ($action === 'unread') {
        $this->messenger()->addStatus($this->t('Marked as unread.'));
        return $this->redirect($box === 'sent' ? 'ruby_mail.sent' : 'ruby_mail.inbox');
      }
    }
    catch (\Throwable $e) {
      $this->getLogger('ruby_mail')->error('Mail action @action failed: @message', [
        '@action' => $action,
        '@message' => $e->getMessage(),
      ]);
      $this->messenger()->addError($this->t('The mailbox could not be reached. Please try again.'));
    }
    return $this->redirect('ruby_mail.message', ['box' => $box, 'uid' => $uid]);
  }

  /**
   * The parts every mail page shares.
   */
  private function base(): array {
    return [
      '#attached' => ['library' => ['ruby_mail/mail']],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Shown when this site has no mailbox login.
   */
  private function notConfigured(): array {
    $text = $this->t('The clinic mailbox login is not set yet. An administrator enters it once on the Clinic mail settings page.');
    return ['missing' => ['#markup' => '<p>' . $text . '</p>']];
  }

  /**
   * Shown when Zoho cannot be reached; the details go to the log only.
   */
  private function unreachable(\Throwable $e): array {
    $this->getLogger('ruby_mail')->error('Mailbox error: @message', ['@message' => $e->getMessage()]);
    $text = $this->t('The mailbox could not be reached just now. Please try again in a minute; if it keeps happening, check Clinic mail settings.');
    return ['error' => ['#markup' => '<p>' . $text . '</p>']];
  }

  /**
   * A CSRF-protected action link.
   */
  private function actionUrl(string $box, int $uid, string $action): Url {
    return Url::fromRoute('ruby_mail.action', ['box' => $box, 'uid' => $uid, 'action' => $action]);
  }

  /**
   * The compose form prefilled from a message: reply, all or forward.
   */
  private function composeUrl(string $box, int $uid, string $mode): Url {
    return Url::fromRoute('ruby_mail.compose', [], ['query' => ['box' => $box, 'uid' => $uid, 'mode' => $mode]]);
  }

  /**
   * A small button link.
   */
  private function button($title, Url $url, bool $primary = FALSE): array {
    return [
      '#type' => 'link',
      '#title' => $title,
      '#url' => $url,
      '#attributes' => ['class' => array_filter(['button', 'button--small', $primary ? 'button--primary' : ''])],
    ];
  }

}
