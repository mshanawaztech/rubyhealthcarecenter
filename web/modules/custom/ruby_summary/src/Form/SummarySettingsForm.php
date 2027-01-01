<?php

declare(strict_types=1);

namespace Drupal\ruby_summary\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_queue\QueueManager;
use Drupal\ruby_summary\DailySummary;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Who gets the nightly summary, when, and a preview of today's.
 */
final class SummarySettingsForm extends ConfigFormBase {

  /**
   * The daily summary.
   *
   * @var \Drupal\ruby_summary\DailySummary
   */
  protected $summary;

  /**
   * The queue service, for today's date.
   *
   * @var \Drupal\ruby_queue\QueueManager
   */
  protected $queue;

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config
   *   The typed config manager.
   * @param \Drupal\ruby_summary\DailySummary $summary
   *   The daily summary.
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The queue service, for today's date.
   */
  public function __construct(ConfigFactoryInterface $config_factory, TypedConfigManagerInterface $typed_config, DailySummary $summary, QueueManager $queue) {
    parent::__construct($config_factory, $typed_config);
    $this->summary = $summary;
    $this->queue = $queue;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('ruby_summary.summary'),
      $container->get('ruby_queue.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_summary_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_summary.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('ruby_summary.settings');
    $form['recipients'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Send the summary to'),
      '#description' => $this->t('Email addresses, separated by commas. Leave empty and no summary is sent.'),
      '#rows' => 2,
      '#default_value' => $config->get('recipients'),
    ];
    $form['send_after'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Send after (clinic time)'),
      '#description' => $this->t('24-hour time, for example 22:00 for after the evening shift. It goes out with the next hourly check after this time.'),
      '#size' => 6,
      '#maxlength' => 5,
      '#default_value' => $config->get('send_after') ?: '22:00',
    ];
    $message = $this->summary->message($this->queue->today());
    $form['preview'] = [
      '#type' => 'details',
      '#title' => $this->t('Preview: today so far'),
      '#open' => TRUE,
      'text' => [
        '#markup' => '<p><strong>' . Html::escape($message['subject']) . '</strong></p><p>'
          . implode('<br>', array_map([Html::class, 'escape'], $message['lines'])) . '</p>',
      ],
    ];
    $form = parent::buildForm($form, $form_state);
    $form['actions']['send_now'] = [
      '#type' => 'submit',
      '#value' => $this->t("Save and send today's summary now"),
      '#submit' => ['::submitForm', '::sendNow'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach (preg_split('/[\s,;]+/', (string) $form_state->getValue('recipients')) ?: [] as $address) {
      if ($address !== '' && !filter_var($address, FILTER_VALIDATE_EMAIL)) {
        $form_state->setErrorByName('recipients', $this->t('"@a" is not an email address.', ['@a' => $address]));
      }
    }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $form_state->getValue('send_after'))) {
      $form_state->setErrorByName('send_after', $this->t('Use a 24-hour time such as 22:00.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('ruby_summary.settings')
      ->set('recipients', trim((string) $form_state->getValue('recipients')))
      ->set('send_after', (string) $form_state->getValue('send_after'))
      ->save();
    parent::submitForm($form, $form_state);
  }

  /**
   * Sends today's summary straight away.
   */
  public function sendNow(array &$form, FormStateInterface $form_state): void {
    if (!$this->summary->recipients()) {
      $this->messenger()->addWarning($this->t('Add at least one email address first.'));
      return;
    }
    $this->summary->send($this->queue->today())
      ? $this->messenger()->addStatus($this->t("Today's summary was sent."))
      : $this->messenger()->addError($this->t('The summary could not be sent. Check Clinic mail settings.'));
  }

}
