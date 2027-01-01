<?php

declare(strict_types=1);

namespace Drupal\ruby_assistant\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Menu\MenuLinkManagerInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Ask Ruby on or off, the fee it quotes, and its safety word lists.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * The menu link manager, to show or hide "Ask Ruby".
   *
   * @var \Drupal\Core\Menu\MenuLinkManagerInterface
   */
  protected $menuLinks;

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config
   *   The typed config manager.
   * @param \Drupal\Core\Menu\MenuLinkManagerInterface $menuLinks
   *   The menu link manager.
   */
  public function __construct(ConfigFactoryInterface $config_factory, TypedConfigManagerInterface $typed_config, MenuLinkManagerInterface $menuLinks) {
    parent::__construct($config_factory, $typed_config);
    $this->menuLinks = $menuLinks;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('plugin.manager.menu.link'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_assistant_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_assistant.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('ruby_assistant.settings');
    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Patients can use Ask Ruby'),
      '#description' => $this->t('Shows the Ask Ruby chat button on website pages. Check <a href=":faqs">the approved answers</a> and <a href=":ask">try it yourself</a> first.', [
        ':faqs' => Url::fromRoute('ruby_assistant.faqs')->toString(),
        ':ask' => Url::fromRoute('ruby_assistant.ask')->toString(),
      ]),
      '#default_value' => (bool) $config->get('enabled'),
    ];
    $form['fee'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Consultation fee to quote'),
      '#description' => $this->t('For example "₹500". Leave empty and Ask Ruby will not answer fee questions.'),
      '#maxlength' => 60,
      '#default_value' => $config->get('fee'),
    ];
    $form['keep_unanswered_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Days to keep unanswered questions'),
      '#min' => 1,
      '#max' => 365,
      '#default_value' => $config->get('keep_unanswered_days') ?: 90,
      '#required' => TRUE,
    ];
    $form['emergency_words'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Emergency words'),
      '#description' => $this->t('One per line. Any of these in a question gets the 108 / 112 emergency message straight away.'),
      '#rows' => 8,
      '#default_value' => implode("\n", (array) $config->get('emergency_words')),
    ];
    $form['medicine_words'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Medicine and diagnosis words'),
      '#description' => $this->t('One per line. Any of these sends the patient to the doctor or pharmacist instead of answering.'),
      '#rows' => 8,
      '#default_value' => implode("\n", (array) $config->get('medicine_words')),
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $lines = fn(string $key) => array_values(array_unique(array_filter(array_map(
      fn($line) => mb_strtolower(trim($line)),
      preg_split('/\R/', (string) $form_state->getValue($key)) ?: [],
    ))));
    $this->config('ruby_assistant.settings')
      ->set('enabled', (bool) $form_state->getValue('enabled'))
      ->set('fee', trim((string) $form_state->getValue('fee')))
      ->set('keep_unanswered_days', (int) $form_state->getValue('keep_unanswered_days'))
      ->set('emergency_words', $lines('emergency_words'))
      ->set('medicine_words', $lines('medicine_words'))
      ->save();
    // Clear any old "Ask Ruby" menu link.
    $this->menuLinks->rebuild();
    parent::submitForm($form, $form_state);
  }

}
