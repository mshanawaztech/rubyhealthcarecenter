<?php

declare(strict_types=1);

namespace Drupal\ruby_mail\Form;

use Drupal\Component\Utility\EmailValidatorInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\ruby_mail\MailboxClient;
use Drupal\ruby_mail\MessageSanitizer;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Writes a new email, a reply, a reply to all or a forward.
 *
 * Uploaded files go straight from the request into the email; nothing is
 * saved on the server.
 */
final class ComposeForm extends FormBase {

  /**
   * The mailbox client.
   *
   * @var \Drupal\ruby_mail\MailboxClient
   */
  protected $mailbox;

  /**
   * The email validator.
   *
   * @var \Drupal\Component\Utility\EmailValidatorInterface
   */
  protected $emailValidator;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_mail\MailboxClient $mailbox
   *   The mailbox client.
   * @param \Drupal\Component\Utility\EmailValidatorInterface $emailValidator
   *   The email validator.
   */
  public function __construct(MailboxClient $mailbox, EmailValidatorInterface $emailValidator) {
    $this->mailbox = $mailbox;
    $this->emailValidator = $emailValidator;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_mail.mailbox'),
      $container->get('email.validator'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_mail_compose';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attached']['library'][] = 'ruby_mail/mail';
    $form['#attributes']['class'][] = 'rm-compose';
    $form['#cache']['max-age'] = 0;
    if (!$this->mailbox->isConfigured()) {
      $text = $this->t('The clinic mailbox login is not set on this site yet.');
      $form['missing'] = ['#markup' => '<p>' . $text . '</p>'];
      return $form;
    }

    $prefill = $form_state->get('prefill');
    if ($prefill === NULL) {
      $prefill = $this->prefill();
      $form_state->set('prefill', $prefill);
    }

    $addresses = $this->mailbox->fromAddresses();
    $form['from'] = [
      '#type' => 'select',
      '#title' => $this->t('From'),
      '#options' => array_combine($addresses, $addresses),
      '#default_value' => in_array($prefill['from'], $addresses, TRUE) ? $prefill['from'] : reset($addresses),
      '#required' => TRUE,
    ];
    $form['to'] = [
      '#type' => 'textfield',
      '#title' => $this->t('To'),
      '#default_value' => $prefill['to'],
      '#description' => $this->t('Separate several addresses with commas.'),
      '#maxlength' => 1000,
      '#required' => TRUE,
    ];
    $form['cc'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Cc'),
      '#default_value' => $prefill['cc'],
      '#maxlength' => 1000,
    ];
    $form['subject'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Subject'),
      '#default_value' => $prefill['subject'],
      '#maxlength' => 255,
      '#required' => TRUE,
    ];
    $form['body'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Message'),
      '#default_value' => $prefill['body'],
      '#rows' => 14,
      '#required' => TRUE,
    ];
    if ($prefill['forward']) {
      $names = array_map(fn($file) => $file['filename'], $prefill['forward']);
      $form['forwarded'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Include the original attachments: @files', ['@files' => implode(', ', $names)]),
        '#default_value' => TRUE,
      ];
    }
    $limit = $this->limitMb();
    $form['attachments'] = [
      '#type' => 'file',
      '#title' => $this->t('Attach files'),
      '#multiple' => TRUE,
      '#description' => $this->t('Up to @mb MB in total. Files are sent with the email and not kept on this site.', [
        '@mb' => $limit,
      ]),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Send')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach (['to', 'cc'] as $field) {
      $list = $this->addressList((string) $form_state->getValue($field));
      foreach ($list as $address) {
        if (!$this->emailValidator->isValid($address)) {
          $form_state->setErrorByName($field, $this->t('%address is not a valid email address.', [
            '%address' => $address,
          ]));
        }
      }
      $form_state->set($field . '_list', $list);
    }
    if (!$form_state->get('to_list')) {
      $form_state->setErrorByName('to', $this->t('Add at least one address in To.'));
    }
    if (count($form_state->get('to_list')) + count($form_state->get('cc_list')) > 20) {
      $form_state->setErrorByName('to', $this->t('Send to at most 20 people at once.'));
    }

    $files = [];
    $total = 0;
    foreach ($this->uploads() as $upload) {
      if (!$upload->isValid()) {
        $form_state->setErrorByName('attachments', $this->t('%file could not be uploaded.', [
          '%file' => $upload->getClientOriginalName(),
        ]));
        continue;
      }
      $total += (int) $upload->getSize();
      $files[] = [
        'filename' => $upload->getClientOriginalName(),
        'type' => 'application/octet-stream',
        'contents' => (string) file_get_contents($upload->getRealPath()),
      ];
    }
    $prefill = $form_state->get('prefill');
    if ($prefill['forward'] && $form_state->getValue('forwarded')) {
      foreach ($prefill['forward'] as $file) {
        $total += $file['size'];
      }
    }
    if ($total > $this->limitMb() * 1024 * 1024) {
      $form_state->setErrorByName('attachments', $this->t('The attachments come to @size; the limit is @mb MB.', [
        '@size' => ByteSizeMarkup::create($total),
        '@mb' => $this->limitMb(),
      ]));
    }
    $form_state->set('files', $files);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $prefill = $form_state->get('prefill');
    $files = $form_state->get('files') ?? [];
    try {
      if ($prefill['forward'] && $form_state->getValue('forwarded')) {
        foreach ($prefill['forward'] as $file) {
          $original = $this->mailbox->attachment($prefill['box'], $prefill['uid'], $file['index']);
          if ($original) {
            $files[] = $original;
          }
        }
      }
      $this->mailbox->send([
        'from' => $form_state->getValue('from'),
        'to' => $form_state->get('to_list'),
        'cc' => $form_state->get('cc_list'),
        'subject' => trim((string) $form_state->getValue('subject')),
        'body' => (string) $form_state->getValue('body'),
        'attachments' => $files,
        'in_reply_to' => $prefill['in_reply_to'],
        'references' => $prefill['references'],
      ]);
    }
    catch (\Throwable $e) {
      $this->logger('ruby_mail')->error('Sending failed: @message', ['@message' => $e->getMessage()]);
      $this->messenger()->addError($this->t('The email was not sent. Please try again, and check Clinic mail settings if it keeps happening.'));
      $form_state->setRebuild();
      return;
    }
    $this->messenger()->addStatus($this->t('Email sent.'));
    $form_state->setRedirect('ruby_mail.sent');
  }

  /**
   * Starting values, from the message being replied to or forwarded.
   */
  private function prefill(): array {
    $values = [
      'from' => '',
      'to' => '',
      'cc' => '',
      'subject' => '',
      'body' => '',
      'forward' => [],
      'box' => '',
      'uid' => 0,
      'in_reply_to' => '',
      'references' => '',
    ];
    $query = $this->getRequest()->query;
    $box = (string) $query->get('box');
    $uid = (int) $query->get('uid');
    $mode = (string) $query->get('mode');
    $valid = in_array($box, ['inbox', 'sent', 'trash'], TRUE) && $uid > 0
      && in_array($mode, ['reply', 'all', 'forward'], TRUE);
    if (!$valid) {
      return $values;
    }
    try {
      $message = $this->mailbox->message($box, $uid);
    }
    catch (\Throwable $e) {
      $this->logger('ruby_mail')->error('Could not load the message to reply to: @message', [
        '@message' => $e->getMessage(),
      ]);
      $this->messenger()->addWarning($this->t('The original message could not be loaded.'));
      return $values;
    }
    if (!$message) {
      return $values;
    }
    $ours = $this->mailbox->fromAddresses();
    $text = $message['text'] !== '' ? $message['text'] : MessageSanitizer::htmlToText($message['html']);
    $when = $message['date'] ? date('j M Y, H:i', $message['date']) : '';
    $values['box'] = $box;
    $values['uid'] = $uid;
    // Answer from the clinic alias the message was sent to; never default
    // to the account's own login address, which patients should not see.
    $aliases = array_diff($ours, [$this->mailbox->fromAddress()]);
    foreach (array_merge($message['to_list'], $message['cc_list']) as $address) {
      if (in_array(strtolower($address), $aliases, TRUE)) {
        $values['from'] = strtolower($address);
        break;
      }
    }
    $subject = $message['subject'];

    if ($mode === 'forward') {
      $values['subject'] = preg_match('/^fwd?:/i', $subject) ? $subject : 'Fwd: ' . $subject;
      $values['body'] = "\n\n---------- Forwarded message ----------\n"
        . 'From: ' . $message['from'] . "\n"
        . 'Date: ' . $when . "\n"
        . 'Subject: ' . $subject . "\n"
        . 'To: ' . $message['to'] . "\n\n" . $text;
      $values['forward'] = $message['attachments'];
      return $values;
    }

    $values['subject'] = preg_match('/^re:/i', $subject) ? $subject : 'Re: ' . $subject;
    $values['body'] = MessageSanitizer::quote($text, 'On ' . $when . ', ' . $message['from'] . ' wrote:');
    $values['in_reply_to'] = $message['message_id'];
    $values['references'] = $message['references'];
    // A reply from Sent goes back to the people it was sent to.
    $values['to'] = $box === 'sent' ? implode(', ', $message['to_list']) : $message['reply_to'];
    if ($mode === 'all') {
      $others = array_merge($message['to_list'], $message['cc_list']);
      $others = array_filter(
        $others,
        fn($a) => !in_array(strtolower($a), $ours, TRUE) && strcasecmp($a, $values['to']) !== 0,
      );
      $values['cc'] = implode(', ', array_unique($others));
    }
    return $values;
  }

  /**
   * Addresses from a comma- or semicolon-separated line, "Name <a@b>" allowed.
   */
  private function addressList(string $line): array {
    $list = [];
    foreach (preg_split('/[,;]/', $line) ?: [] as $part) {
      $part = trim($part);
      if (preg_match('/<([^>]+)>/', $part, $match)) {
        $part = trim($match[1]);
      }
      if ($part !== '') {
        $list[] = $part;
      }
    }
    return array_values(array_unique($list));
  }

  /**
   * The files uploaded with this submission.
   *
   * @return \Symfony\Component\HttpFoundation\File\UploadedFile[]
   *   The uploads.
   */
  private function uploads(): array {
    $all = $this->getRequest()->files->get('files', []);
    $uploads = $all['attachments'] ?? [];
    $uploads = is_array($uploads) ? $uploads : [$uploads];
    return array_values(array_filter($uploads, fn($upload) => $upload instanceof UploadedFile));
  }

  /**
   * The total attachment limit in MB.
   */
  private function limitMb(): int {
    return max(1, (int) ($this->config('ruby_mail.settings')->get('max_attachment_mb') ?: 10));
  }

}
