<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_payments\PaymentManager;
use Drupal\ruby_payments\SecretStore;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Fee, online discount, and each gateway's mode and keys.
 *
 * Keys are typed once, checked, and saved encrypted; they are never shown
 * again and never appear in config exports.
 */
final class PaymentSettingsForm extends ConfigFormBase {

  /**
   * The payment manager.
   *
   * @var \Drupal\ruby_payments\PaymentManager
   */
  protected $payments;

  /**
   * The encrypted keys.
   *
   * @var \Drupal\ruby_payments\SecretStore
   */
  protected $secrets;

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config
   *   The typed config manager.
   * @param \Drupal\ruby_payments\PaymentManager $payments
   *   The payment manager.
   * @param \Drupal\ruby_payments\SecretStore $secrets
   *   The encrypted keys.
   */
  public function __construct(ConfigFactoryInterface $config_factory, TypedConfigManagerInterface $typed_config, PaymentManager $payments, SecretStore $secrets) {
    parent::__construct($config_factory, $typed_config);
    $this->payments = $payments;
    $this->secrets = $secrets;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('ruby_payments.manager'),
      $container->get('ruby_payments.secrets'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_payments_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_payments.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('ruby_payments.settings');
    $form['booking_payments'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Offer online payment after booking'),
      '#description' => $this->t('Patients see "Pay online now, or pay at the clinic" on their booking page. Paying online stays optional. Needs at least one gateway switched on with keys.'),
      '#default_value' => $config->get('booking_payments'),
    ];
    $form['consultation_fee'] = [
      '#type' => 'number',
      '#title' => $this->t('Consultation fee (₹)'),
      '#default_value' => $config->get('consultation_fee'),
      '#min' => 0,
      '#max' => 100000,
      '#required' => TRUE,
    ];
    $form['online_discount'] = [
      '#type' => 'number',
      '#title' => $this->t('Discount for paying online (%)'),
      '#description' => $this->t('0 for none. Patients pay ₹@now online with the saved settings.', ['@now' => number_format($this->payments->onlineAmount())]),
      '#default_value' => $config->get('online_discount'),
      '#min' => 0,
      '#max' => 50,
      '#required' => TRUE,
    ];
    $form['mail_from'] = [
      '#type' => 'email',
      '#title' => $this->t('Send receipts from'),
      '#default_value' => $config->get('mail_from'),
      '#required' => TRUE,
    ];
    $enabled = (array) $config->get('gateways');
    foreach (PaymentManager::GATEWAYS as $id => $label) {
      $gateway = $this->payments->gateway($id);
      $form[$id] = [
        '#type' => 'details',
        '#title' => $this->t('@name: @state', [
          '@name' => $label,
          '@state' => in_array($id, $enabled, TRUE) && $gateway->isConfigured()
            ? $this->t('on, @mode mode', ['@mode' => $config->get('modes.' . $id) === 'live' ? $this->t('live') : $this->t('test')])
            : $this->t('off'),
        ]),
        '#open' => FALSE,
        '#tree' => TRUE,
      ];
      $form[$id]['enabled'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Offer @name to patients', ['@name' => $label]),
        '#default_value' => in_array($id, $enabled, TRUE),
      ];
      $form[$id]['mode'] = [
        '#type' => 'radios',
        '#title' => $this->t('Mode'),
        '#options' => ['test' => $this->t('Test (sandbox, no real money)'), 'live' => $this->t('Live (after KYC)')],
        '#default_value' => $config->get('modes.' . $id) === 'live' ? 'live' : 'test',
      ];
      foreach ($gateway->secretFields() as $name => $field_label) {
        $form[$id][$name] = [
          '#type' => 'password',
          '#title' => $field_label,
          '#description' => $this->secrets->has($id, $name) ? $this->t('Saved. Leave empty to keep it.') : $this->t('Not set.'),
          '#attributes' => ['autocomplete' => 'new-password'],
        ];
      }
      $form[$id]['webhook'] = [
        '#type' => 'item',
        '#title' => $this->t('Webhook address to enter in the @name dashboard', ['@name' => $label]),
        '#markup' => '<code>' . Url::fromRoute('ruby_payments.webhook', ['gateway' => $id], ['absolute' => TRUE])->toString() . '</code>',
      ];
      $form[$id]['test'] = [
        '#type' => 'submit',
        '#value' => $this->t('Save and test @name', ['@name' => $label]),
        '#name' => 'test_' . $id,
        '#gateway' => $id,
        '#submit' => ['::submitForm', '::testGateway'],
      ];
      $form[$id]['forget'] = [
        '#type' => 'submit',
        '#value' => $this->t('Remove @name keys', ['@name' => $label]),
        '#name' => 'forget_' . $id,
        '#gateway' => $id,
        '#submit' => ['::forgetGateway'],
        '#limit_validation_errors' => [],
      ];
    }
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    foreach (PaymentManager::GATEWAYS as $id => $label) {
      $values = (array) $form_state->getValue($id);
      if (empty($values['enabled'])) {
        continue;
      }
      foreach (array_keys($this->payments->gateway($id)->secretFields()) as $name) {
        if (($values[$name] ?? '') === '' && !$this->secrets->has($id, $name)) {
          $form_state->setErrorByName($id . '][' . $name, $this->t('@name needs all its keys before it can be switched on.', ['@name' => $label]));
          break;
        }
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $enabled = [];
    $modes = [];
    foreach (array_keys(PaymentManager::GATEWAYS) as $id) {
      $values = (array) $form_state->getValue($id);
      foreach (array_keys($this->payments->gateway($id)->secretFields()) as $name) {
        $value = trim((string) ($values[$name] ?? ''));
        if ($value !== '') {
          $this->secrets->set($id, $name, $value);
        }
      }
      if (!empty($values['enabled'])) {
        $enabled[] = $id;
      }
      $modes[$id] = ($values['mode'] ?? 'test') === 'live' ? 'live' : 'test';
    }
    $this->config('ruby_payments.settings')
      ->set('booking_payments', (bool) $form_state->getValue('booking_payments'))
      ->set('consultation_fee', (int) $form_state->getValue('consultation_fee'))
      ->set('online_discount', (int) $form_state->getValue('online_discount'))
      ->set('mail_from', trim((string) $form_state->getValue('mail_from')))
      ->set('gateways', $enabled)
      ->set('modes', $modes)
      ->save();
    parent::submitForm($form, $form_state);
  }

  /**
   * Checks a gateway's saved keys with the gateway.
   */
  public function testGateway(array &$form, FormStateInterface $form_state): void {
    $id = (string) ($form_state->getTriggeringElement()['#gateway'] ?? '');
    $gateway = $this->payments->gateway($id);
    if (!$gateway || !$gateway->isConfigured()) {
      $this->messenger()->addError($this->t('Enter all the keys first.'));
      return;
    }
    try {
      $gateway->testConnection();
      $this->messenger()->addStatus($this->t('@name accepted the keys.', ['@name' => $gateway->label()]));
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($this->t('@name did not accept the keys: @message', [
        '@name' => $gateway->label(),
        '@message' => $e->getMessage(),
      ]));
    }
  }

  /**
   * Removes a gateway's keys and switches it off.
   */
  public function forgetGateway(array &$form, FormStateInterface $form_state): void {
    $id = (string) ($form_state->getTriggeringElement()['#gateway'] ?? '');
    if (!isset(PaymentManager::GATEWAYS[$id])) {
      return;
    }
    $this->secrets->forget($id);
    $config = $this->config('ruby_payments.settings');
    $config->set('gateways', array_values(array_diff((array) $config->get('gateways'), [$id])))->save();
    $this->messenger()->addStatus($this->t('@name keys removed and switched off.', ['@name' => PaymentManager::GATEWAYS[$id]]));
  }

}
