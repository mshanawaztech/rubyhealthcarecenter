<?php

declare(strict_types=1);

namespace Drupal\ruby_mail;

use DirectoryTree\ImapEngine\FolderInterface;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MessageInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Reads and sends clinic email through the shared Zoho mailbox.
 *
 * Nothing is stored on the site: every page reads live over IMAP. One Zoho
 * login reads over IMAP and sends over SMTP. Email goes out From one of that
 * account's aliases (or the login itself), which Zoho accepts without any
 * extra setup. Zoho files a copy of each sent email in Sent itself.
 *
 * The login is entered once by an administrator on the Clinic mail settings
 * page. The password is stored encrypted (AES-256-GCM) in the site's state,
 * never in config exports, with a key derived from the site's hash salt in
 * settings.php, so a database copy on its own cannot reveal it. If none is
 * saved, a $settings['ruby_mail'] login in the settings file is used, and
 * failing that the site's SMTP mailer_dsn login.
 */
final class MailboxClient {

  /**
   * The open IMAP connection, once connected in this request.
   */
  private ?Mailbox $mailbox = NULL;

  /**
   * The state key for the saved login.
   */
  private const STATE_KEY = 'ruby_mail.login';

  /**
   * Constructs the client.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The staff member, for the send log.
   * @param \Psr\Log\LoggerInterface $logger
   *   The ruby_mail log channel.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state store, for the encrypted login.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountProxyInterface $currentUser,
    private readonly LoggerInterface $logger,
    private readonly StateInterface $state,
  ) {}

  /**
   * Where the login in use comes from: saved, file, mailer or none.
   */
  public function loginSource(): string {
    if ($this->savedLogin()) {
      return 'saved';
    }
    $local = (array) Settings::get('ruby_mail', []);
    if (!empty($local['imap_user']) && !empty($local['imap_password'])) {
      return 'file';
    }
    $dsn = (array) $this->configFactory->get('system.mail')->get('mailer_dsn');
    return !empty($dsn['user']) && !empty($dsn['password']) ? 'mailer' : 'none';
  }

  /**
   * Checks a login against the mailbox without saving it.
   *
   * @throws \Throwable
   *   If Zoho refuses the login or cannot be reached.
   */
  public function checkLogin(string $username, string $password): void {
    $config = $this->configFactory->get('ruby_mail.settings');
    $mailbox = new Mailbox([
      'host' => (string) ($config->get('imap_host') ?: 'imappro.zoho.com'),
      'port' => (int) ($config->get('imap_port') ?: 993),
      'username' => $username,
      'password' => $password,
      'encryption' => 'ssl',
      'validate_cert' => TRUE,
      'timeout' => 20,
    ]);
    $mailbox->connect();
    $mailbox->disconnect();
  }

  /**
   * Saves the login, with the password encrypted.
   */
  public function saveLogin(string $username, string $password): void {
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($password, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === FALSE) {
      throw new \RuntimeException('The password could not be encrypted.');
    }
    $this->state->set(self::STATE_KEY, [
      'user' => strtolower(trim($username)),
      'secret' => base64_encode($iv . $tag . $cipher),
    ]);
    $this->mailbox = NULL;
    $this->logger->notice('@user saved the clinic mailbox login.', ['@user' => $this->currentUser->getAccountName()]);
  }

  /**
   * Removes the saved login.
   */
  public function forgetLogin(): void {
    $this->state->delete(self::STATE_KEY);
    $this->mailbox = NULL;
    $this->logger->notice('@user removed the clinic mailbox login.', ['@user' => $this->currentUser->getAccountName()]);
  }

  /**
   * The saved login's address, if there is one.
   */
  public function savedUser(): string {
    return $this->savedLogin()['user'] ?? '';
  }

  /**
   * The folder name for a box key: inbox, sent or trash.
   */
  public function folderName(string $box): string {
    $config = $this->configFactory->get('ruby_mail.settings');
    return match ($box) {
      'sent' => (string) ($config->get('sent_folder') ?: 'Sent'),
      'trash' => (string) ($config->get('trash_folder') ?: 'Trash'),
      default => (string) ($config->get('inbox_folder') ?: 'INBOX'),
    };
  }

  /**
   * The mailbox login address.
   */
  public function fromAddress(): string {
    return strtolower(trim($this->credentials()['username']));
  }

  /**
   * Addresses staff may send from: the aliases first, then the login.
   *
   * @return string[]
   *   Lowercase email addresses, the default first.
   */
  public function fromAddresses(): array {
    $aliases = (array) $this->configFactory->get('ruby_mail.settings')->get('from_addresses');
    $all = array_map(fn($a) => strtolower(trim((string) $a)), array_merge($aliases, [$this->fromAddress()]));
    return array_values(array_unique(array_filter($all)));
  }

  /**
   * Whether credentials are available on this site.
   */
  public function isConfigured(): bool {
    $credentials = $this->credentials();
    return $credentials['username'] !== '' && $credentials['password'] !== '';
  }

  /**
   * The mailbox's folders, for the connection test.
   *
   * @return string[]
   *   Folder paths.
   */
  public function folderPaths(): array {
    $paths = [];
    foreach ($this->mailbox()->folders()->get() as $folder) {
      $paths[] = $folder->path();
    }
    return $paths;
  }

  /**
   * One page of a folder, newest first, headers and flags only.
   *
   * @return array
   *   Keys 'total' and 'items'; each item has uid, from, to, subject, date (a
   *   timestamp or NULL) and seen.
   */
  public function listFolder(string $box, int $page, int $per_page): array {
    $paginator = $this->folder($box)->messages()
      ->withHeaders()
      ->withFlags()
      ->setFetchOrderDesc()
      ->paginate($per_page, $page + 1);
    $items = [];
    foreach ($paginator->items() as $message) {
      $items[] = [
        'uid' => $message->uid(),
        'from' => $this->addressLine($message->from() ? [$message->from()] : []),
        'to' => $this->addressLine($message->to()),
        'subject' => (string) $message->subject(),
        'date' => $message->date()?->getTimestamp(),
        'seen' => $message->isSeen(),
      ];
    }
    return ['total' => $paginator->total(), 'items' => $items];
  }

  /**
   * One full message.
   *
   * @return array|null
   *   Keys: uid, from, from_email, reply_to, to, cc (strings), to_list and
   *   cc_list (addresses), subject, date, message_id, references, html, text,
   *   seen and attachments (each with index, filename, type and size); NULL
   *   if the message no longer exists.
   */
  public function message(string $box, int $uid): ?array {
    $message = $this->load($box, $uid);
    if (!$message) {
      return NULL;
    }
    $attachments = [];
    foreach ($message->attachments() as $index => $attachment) {
      $attachments[] = [
        'index' => $index,
        'filename' => $this->safeFilename((string) ($attachment->filename() ?? ''), $index),
        'type' => $attachment->contentType(),
        'size' => strlen($attachment->contents()),
      ];
    }
    $reply_to = $message->replyTo() ?? $message->from();
    $references = trim((string) $message->header('References')?->getValue());
    return [
      'uid' => $message->uid(),
      'from' => $this->addressLine($message->from() ? [$message->from()] : []),
      'from_email' => (string) $message->from()?->email(),
      'reply_to' => (string) $reply_to?->email(),
      'to' => $this->addressLine($message->to()),
      'cc' => $this->addressLine($message->cc()),
      'to_list' => array_map(fn($a) => $a->email(), $message->to()),
      'cc_list' => array_map(fn($a) => $a->email(), $message->cc()),
      'subject' => (string) $message->subject(),
      'date' => $message->date()?->getTimestamp(),
      'message_id' => trim((string) $message->messageId(), '<> '),
      'references' => $references,
      'html' => (string) $message->html(),
      'text' => (string) $message->text(),
      'seen' => $message->isSeen(),
      'attachments' => $attachments,
    ];
  }

  /**
   * An attachment's name, type and contents.
   *
   * @return array|null
   *   Keys filename, type and contents; NULL if not found.
   */
  public function attachment(string $box, int $uid, int $index): ?array {
    $message = $this->load($box, $uid);
    $attachments = $message ? $message->attachments() : [];
    if (!isset($attachments[$index])) {
      return NULL;
    }
    $attachment = $attachments[$index];
    return [
      'filename' => $this->safeFilename((string) ($attachment->filename() ?? ''), $index),
      'type' => $attachment->contentType(),
      'contents' => $attachment->contents(),
    ];
  }

  /**
   * Marks a message read or unread.
   */
  public function setSeen(string $box, int $uid, bool $seen): void {
    $message = $this->load($box, $uid);
    if ($message && $seen) {
      $message->markSeen();
    }
    elseif ($message) {
      $message->unmarkSeen();
    }
  }

  /**
   * Moves a message to Trash, where it can still be recovered in Zoho.
   */
  public function trash(string $box, int $uid): bool {
    $message = $this->load($box, $uid);
    if (!$message || $box === 'trash') {
      return FALSE;
    }
    $message->move($this->folderName('trash'));
    $this->logger->notice('@user moved a message from @box to Trash.', [
      '@user' => $this->currentUser->getAccountName(),
      '@box' => $box,
    ]);
    return TRUE;
  }

  /**
   * Sends an email through the site's Zoho login.
   *
   * @param array $mail
   *   Keys: from, to (string[]), cc (string[]), subject, body, attachments
   *   (each with filename, type and contents), and optionally in_reply_to
   *   and references for replies.
   *
   * @throws \InvalidArgumentException
   *   If From is not the login or one of its aliases.
   * @throws \Symfony\Component\Mailer\Exception\TransportExceptionInterface
   *   If Zoho refuses the message.
   */
  public function send(array $mail): void {
    $from = strtolower(trim((string) ($mail['from'] ?? '')));
    if (!in_array($from, $this->fromAddresses(), TRUE)) {
      throw new \InvalidArgumentException('That sending address is not allowed.');
    }
    $email = (new Email())
      ->from(new Address($from, 'Ruby Health Care Center'))
      ->subject((string) $mail['subject'])
      ->text((string) $mail['body']);
    foreach ($mail['to'] as $to) {
      $email->addTo($to);
    }
    foreach ($mail['cc'] ?? [] as $cc) {
      $email->addCc($cc);
    }
    foreach ($mail['attachments'] ?? [] as $file) {
      $email->attach($file['contents'], $file['filename'], $file['type'] ?: 'application/octet-stream');
    }
    if (!empty($mail['in_reply_to'])) {
      $email->getHeaders()->addIdHeader('In-Reply-To', $mail['in_reply_to']);
      $references = trim(($mail['references'] ?? '') . ' <' . $mail['in_reply_to'] . '>');
      $email->getHeaders()->addTextHeader('References', $references);
    }
    // Same login as reading, so the From address always matches it.
    $credentials = $this->credentials();
    $config = $this->configFactory->get('ruby_mail.settings');
    $dsn = new Dsn(
      'smtps',
      (string) ($config->get('smtp_host') ?: 'smtppro.zoho.com'),
      $credentials['username'],
      $credentials['password'],
      (int) ($config->get('smtp_port') ?: 465),
    );
    $transport = (new Transport(Transport::getDefaultFactories()))->fromDsnObject($dsn);
    (new Mailer($transport))->send($email);
    // Who sent from which address to how many people; never the content.
    $this->logger->notice('@user sent an email from @from to @count recipient(s) with @files attachment(s).', [
      '@user' => $this->currentUser->getAccountName(),
      '@from' => $from,
      '@count' => count($mail['to']) + count($mail['cc'] ?? []),
      '@files' => count($mail['attachments'] ?? []),
    ]);
  }

  /**
   * Loads one message with headers, body and flags.
   */
  private function load(string $box, int $uid): ?MessageInterface {
    return $this->folder($box)->messages()
      ->withHeaders()
      ->withBody()
      ->withFlags()
      ->find($uid);
  }

  /**
   * A folder by box key.
   *
   * @throws \RuntimeException
   *   If the folder does not exist in the mailbox.
   */
  private function folder(string $box): FolderInterface {
    $name = $this->folderName($box);
    $folder = strcasecmp($name, 'INBOX') === 0 ? $this->mailbox()->inbox() : $this->mailbox()->folders()->find($name);
    if (!$folder) {
      throw new \RuntimeException(sprintf('The mailbox has no folder called "%s". Check the folder names in Clinic mail settings.', $name));
    }
    return $folder;
  }

  /**
   * The IMAP connection, opened on first use.
   */
  private function mailbox(): Mailbox {
    if (!$this->mailbox) {
      $credentials = $this->credentials();
      if ($credentials['username'] === '' || $credentials['password'] === '') {
        throw new \RuntimeException('The clinic mailbox login is not set on this site.');
      }
      $this->mailbox = new Mailbox($credentials + [
        'encryption' => 'ssl',
        'validate_cert' => TRUE,
        'timeout' => 20,
      ]);
      $this->mailbox->connect();
    }
    return $this->mailbox;
  }

  /**
   * Host, port, user name and password.
   */
  private function credentials(): array {
    $local = (array) Settings::get('ruby_mail', []);
    $config = $this->configFactory->get('ruby_mail.settings');
    $dsn = (array) $this->configFactory->get('system.mail')->get('mailer_dsn');
    $saved = $this->savedLogin();
    if ($saved) {
      [$username, $password] = [$saved['user'], $saved['password']];
    }
    elseif (!empty($local['imap_user']) && !empty($local['imap_password'])) {
      [$username, $password] = [$local['imap_user'], $local['imap_password']];
    }
    else {
      [$username, $password] = [$dsn['user'] ?? '', $dsn['password'] ?? ''];
    }
    return [
      'host' => (string) ($config->get('imap_host') ?: 'imappro.zoho.com'),
      'port' => (int) ($config->get('imap_port') ?: 993),
      'username' => (string) $username,
      'password' => (string) $password,
    ];
  }

  /**
   * The saved login, decrypted; NULL if none or it cannot be read.
   *
   * @return array|null
   *   Keys user and password.
   */
  private function savedLogin(): ?array {
    $stored = $this->state->get(self::STATE_KEY);
    if (!is_array($stored) || empty($stored['user']) || empty($stored['secret'])) {
      return NULL;
    }
    $raw = base64_decode((string) $stored['secret'], TRUE);
    if ($raw === FALSE || strlen($raw) < 29) {
      return NULL;
    }
    $password = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    // FALSE means the hash salt changed: the login must be entered again.
    return $password === FALSE ? NULL : ['user' => (string) $stored['user'], 'password' => $password];
  }

  /**
   * The encryption key, from the site's hash salt in settings.php.
   */
  private function key(): string {
    return hash_hmac('sha256', 'ruby_mail.login', Settings::getHashSalt(), TRUE);
  }

  /**
   * A list of addresses as "Name <email>, …".
   *
   * @param \DirectoryTree\ImapEngine\Address[] $addresses
   *   The addresses.
   */
  private function addressLine(array $addresses): string {
    $parts = [];
    foreach ($addresses as $address) {
      $name = trim($address->name());
      $parts[] = $name !== '' && $name !== $address->email() ? $name . ' <' . $address->email() . '>' : $address->email();
    }
    return implode(', ', $parts);
  }

  /**
   * A download file name with no path or control characters.
   */
  private function safeFilename(string $name, int $index): string {
    $name = basename(str_replace('\\', '/', $name));
    $name = preg_replace('/[\x00-\x1F\x7F"]+/', '', $name) ?? '';
    return $name !== '' ? mb_substr($name, 0, 150) : 'attachment-' . ($index + 1);
  }

}
