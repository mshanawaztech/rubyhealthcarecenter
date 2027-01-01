<?php

namespace Drupal\ruby_site\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\ruby_site\ClinicHours;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides an editable Ruby clinic contact block.
 *
 * @Block(
 *   id = "ruby_clinic_contact",
 *   admin_label = @Translation("Ruby clinic contact"),
 *   category = @Translation("Ruby Health Care")
 * )
 */
class ClinicContactBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The config factory, for the clinic details.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The language manager.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected $languageManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->configFactory = $container->get('config.factory');
    $instance->languageManager = $container->get('language_manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'heading' => 'Visit Ruby Health Care Center',
      'address' => '2-76/7/A, C. Anjaiah Nagar, Gachibowli, Hyderabad, Telangana 500032',
      'phone' => '',
      'whatsapp' => '',
      'email' => 'info@rubyhealthcarecenter.com',
      'opening_hours' => '',
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state) {
    $form['heading'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Heading'),
      '#default_value' => $this->configuration['heading'],
    ];
    $form['address'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Address'),
      '#default_value' => $this->configuration['address'],
    ];
    $form['phone'] = [
      '#type' => 'tel',
      '#title' => $this->t('Phone number'),
      '#default_value' => $this->configuration['phone'],
    ];
    $form['whatsapp'] = [
      '#type' => 'textfield',
      '#title' => $this->t('WhatsApp number'),
      '#description' => $this->t('International format without spaces or symbols, for example 919876543210.'),
      '#default_value' => $this->configuration['whatsapp'],
    ];
    $form['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email address'),
      '#default_value' => $this->configuration['email'],
    ];
    $form['opening_hours'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Opening hours'),
      '#default_value' => $this->configuration['opening_hours'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state) {
    foreach (array_keys($this->defaultConfiguration()) as $key) {
      if ($key !== 'cache') {
        $this->configuration[$key] = $form_state->getValue($key);
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    // Contact details come from the "Clinic details" page so staff edit them
    // in one place; the block's own settings are used only as a fallback.
    $clinic = $this->configFactory->get('ruby_site.settings');
    $value = fn(string $key) => $clinic->get($key) ?: ($this->configuration[$key] ?? '');
    return [
      '#theme' => 'ruby_clinic_contact',
      '#heading' => $this->configuration['heading'],
      '#address' => $value('address'),
      '#phone' => $value('phone'),
      '#whatsapp' => $value('whatsapp'),
      '#email' => $value('email'),
      '#opening_hours' => ClinicHours::forLanguage($clinic, $this->languageManager->getCurrentLanguage()->getId()) ?: ($this->configuration['opening_hours'] ?? ''),
      '#attached' => ['library' => ['ruby_site/clinic-actions']],
      '#cache' => ['tags' => $clinic->getCacheTags()],
    ];
  }

}
