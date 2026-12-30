<?php

declare(strict_types=1);

namespace Drupal\ruby_mail\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_mail\MailboxClient;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Folder names, sending addresses and limits, with a connection test.
 *
 * The mailbox login is checked with Zoho, then saved encrypted in the
 * site's state; it is never in config exports and never shown again.
 */
final class MailSettingsForm extends ConfigFormBase {

  /**
   * The mailbox client.
   *
   * @var \Drupal\ruby_mail\MailboxClient
   */
  protected $mailbox;

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config
   *   The typed config manager.
   * @param \Drupal\ruby_mail\MailboxClient $mailbox
   *   The mailbox client.
   */
  public function __construct(ConfigFactoryInterface $config_factory, TypedConfigManagerInterface $typed_config, MailboxClient $mailbox) {
    parent::__construct($config_factory, $typed_config);
    $this->mailbox = $mailbox;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('ruby_mail.mailbox'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_mail_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_mail.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('ruby_mail.settings');
    $source = $this->mailbox->loginSource();
    $status = match ($source) {
      'saved' => $this->t('Saved for @user. The password is stored encrypted and is never shown again.', ['@user' => $this->mailbox->savedUser()]),
      'file' => $this->t('Taken from the server settings file.'),
      'mailer' => $this->t("Using the site's outgoing email login (@user).", ['@user' => $this->mailbox->fromAddress()]),
      default => $this->t('Not set yet. Enter the main Zoho address and its app password below.'),
    };
    $form['login'] = [
      '#type' => 'details',
      '#title' => $this->t('Mailbox login'),
      '#open' => $source === 'none',
      'status' => ['#markup' => '<p>' . $status . '</p>'],
    ];
    $form['login']['login_user'] = [
      '#type' => 'email',
      '#title' => $this->t('Main Zoho address'),
      '#default_value' => $this->mailbox->savedUser(),
      '#description' => $this->t('The account address itself, not an alias.'),
    ];
    $form['login']['login_password'] = [
      '#type' => 'password',
      '#title' => $this->t('Zoho app password'),
      '#description' => $this->t('Only to set or change it. Leave empty to keep the saved one. It is checked with Zoho before it is saved.'),
      '#attributes' => ['autocomplete' => 'new-password'],
    ];
    if ($source === 'saved') {
      $form['login']['forget'] = [
        '#type' => 'submit',
        '#value' => $this->t('Remove saved login'),
        '#submit' => ['::forgetLogin'],
        '#limit_validation_errors' => [],
      ];
    }
    $form['imap_host'] = [
      '#type' => 'textfield',
      '#title' => $this->t('IMAP server'),
      '#default_value' => $config->get('imap_host'),
      '#required' => TRUE,
    ];
    $form['imap_port'] = [
      '#type' => 'number',
      '#title' => $this->t('IMAP port (SSL)'),
      '#default_value' => $config->get('imap_port'),
      '#min' => 1,
      '#max' => 65535,
      '#required' => TRUE,
    ];
    $folders = [
      'inbox' => $this->t('Inbox folder'),
      'sent' => $this->t('Sent folder'),
      'trash' => $this->t('Trash folder'),
    ];
    foreach ($folders as $box => $label) {
      $form[$box . '_folder'] = [
        '#type' => 'textfield',
        '#title' => $label,
        '#default_value' => $config->get($box . '_folder'),
        '#required' => TRUE,
      ];
    }
    $form['smtp_host'] = [
      '#type' => 'textfield',
      '#title' => $this->t('SMTP server'),
      '#default_value' => $config->get('smtp_host'),
      '#description' => $this->t('Email is sent with the same login.'),
      '#required' => TRUE,
    ];
    $form['smtp_port'] = [
      '#type' => 'number',
      '#title' => $this->t('SMTP port (SSL)'),
      '#default_value' => $config->get('smtp_port'),
      '#min' => 1,
      '#max' => 65535,
      '#required' => TRUE,
    ];
    $form['from_addresses'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Send-from addresses'),
      '#default_value' => implode("\n", $config->get('from_addresses') ?? []),
      '#description' => $this->t('One per line, the default first. Use only aliases of the mailbox account (@login), or Zoho will refuse the email. The login address is always allowed and listed last.', [
        '@login' => $this->mailbox->fromAddress() ?: $this->t('not set'),
      ]),
      '#rows' => 4,
    ];
    $form['page_size'] = [
      '#type' => 'number',
      '#title' => $this->t('Messages per page'),
      '#default_value' => $config->get('page_size'),
      '#min' => 5,
      '#max' => 100,
    ];
    $form['max_attachment_mb'] = [
      '#type' => 'number',
      '#title' => $this->t('Largest total attachment size when sending (MB)'),
      '#default_value' => $config->get('max_attachment_mb'),
      '#min' => 1,
      '#max' => 25,
    ];
    $form = parent::buildForm($form, $form_state);
    $form['actions']['test'] = [
      '#type' => 'submit',
      '#value' => $this->t('Test connection'),
      '#submit' => ['::testConnection'],
      '#limit_validation_errors' => [],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $user = trim((string) $form_state->getValue('login_user'));
    $password = (string) $form_state->getValue('login_password');
    foreach ($this->lines((string) $form_state->getValue('from_addresses')) as $address) {
      if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
        $form_state->setErrorByName('from_addresses', $this->t('%address is not a valid email address.', ['%address' => $address]));
      }
    }
    if ($password === '') {
      if ($user !== '' && $user !== $this->mailbox->savedUser()) {
        $form_state->setErrorByName('login_password', $this->t('Enter the app password for the new address.'));
      }
      return;
    }
    if ($user === '') {
      $form_state->setErrorByName('login_user', $this->t('Enter the main Zoho address.'));
      return;
    }
    try {
      $this->mailbox->checkLogin($user, $password);
    }
    catch (\Throwable $e) {
      $this->logger('ruby_mail')->warning('A new mailbox login was refused: @message', ['@message' => $e->getMessage()]);
      $form_state->setErrorByName('login_password', $this->t('Zoho did not accept this address and password, so nothing was saved. Check the app password and that IMAP is on.'));
    }
  }

  /**
   * Non-empty, lowercased, unique lines.
   */
  private function lines(string $text): array {
    $lines = array_map(fn($line) => strtolower(trim($line)), preg_split('/\R/', $text) ?: []);
    return array_values(array_unique(array_filter($lines)));
  }

  /**
   * Removes the saved login.
   */
  public function forgetLogin(array &$form, FormStateInterface $form_state): void {
    $this->mailbox->forgetLogin();
    $this->messenger()->addStatus($this->t('The saved mailbox login was removed.'));
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('ruby_mail.settings')
      ->set('imap_host', trim((string) $form_state->getValue('imap_host')))
      ->set('imap_port', (int) $form_state->getValue('imap_port'))
      ->set('inbox_folder', trim((string) $form_state->getValue('inbox_folder')))
      ->set('sent_folder', trim((string) $form_state->getValue('sent_folder')))
      ->set('trash_folder', trim((string) $form_state->getValue('trash_folder')))
      ->set('smtp_host', trim((string) $form_state->getValue('smtp_host')))
      ->set('smtp_port', (int) $form_state->getValue('smtp_port'))
      ->set('from_addresses', $this->lines((string) $form_state->getValue('from_addresses')))
      ->set('page_size', (int) $form_state->getValue('page_size'))
      ->set('max_attachment_mb', (int) $form_state->getValue('max_attachment_mb'))
      ->save();
    $password = (string) $form_state->getValue('login_password');
    if ($password !== '') {
      $this->mailbox->saveLogin((string) $form_state->getValue('login_user'), $password);
      $this->messenger()->addStatus($this->t('Mailbox login checked with Zoho and saved.'));
    }
    parent::submitForm($form, $form_state);
  }

  /**
   * Logs in to the mailbox with the saved settings and lists its folders.
   */
  public function testConnection(array &$form, FormStateInterface $form_state): void {
    if (!$this->mailbox->isConfigured()) {
      $this->messenger()->addError($this->t('The mailbox login is not set on this site.'));
      return;
    }
    try {
      $paths = $this->mailbox->folderPaths();
    }
    catch (\Throwable $e) {
      $this->logger('ruby_mail')->error('Connection test failed: @message', ['@message' => $e->getMessage()]);
      $this->messenger()->addError($this->t('Could not log in to the mailbox. Check the saved login and that IMAP is turned on in Zoho Mail.'));
      return;
    }
    $this->messenger()->addStatus($this->t('Connected. Folders in the mailbox: @folders', ['@folders' => implode(', ', $paths)]));
    $config = $this->config('ruby_mail.settings');
    foreach (['inbox', 'sent', 'trash'] as $box) {
      $name = (string) $config->get($box . '_folder');
      $found = array_filter($paths, fn($path) => strcasecmp($path, $name) === 0);
      if (!$found) {
        $this->messenger()->addWarning($this->t('There is no folder called %name; correct it above.', ['%name' => $name]));
      }
    }
  }

}
