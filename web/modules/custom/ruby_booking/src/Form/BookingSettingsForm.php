<?php

declare(strict_types=1);

namespace Drupal\ruby_booking\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Menu\MenuLinkManagerInterface;
use Drupal\Core\Url;
use Drupal\ruby_booking\BookingManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Online booking on or off, days ahead, online share and cut-off.
 */
final class BookingSettingsForm extends ConfigFormBase {

  /**
   * The booking manager.
   *
   * @var \Drupal\ruby_booking\BookingManager
   */
  protected $bookings;

  /**
   * The menu link manager, to show or hide "Book online".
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
   * @param \Drupal\ruby_booking\BookingManager $bookings
   *   The booking manager.
   * @param \Drupal\Core\Menu\MenuLinkManagerInterface $menuLinks
   *   The menu link manager.
   */
  public function __construct(ConfigFactoryInterface $config_factory, TypedConfigManagerInterface $typed_config, BookingManager $bookings, MenuLinkManagerInterface $menuLinks) {
    parent::__construct($config_factory, $typed_config);
    $this->bookings = $bookings;
    $this->menuLinks = $menuLinks;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('ruby_booking.manager'),
      $container->get('plugin.manager.menu.link'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_booking_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_booking.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('ruby_booking.settings');
    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Patients can book online'),
      '#description' => $this->t('Shows "Book online" in the main menu and opens <a href=":url">the booking page</a>. Switch on once the doctors, shift times and roster are set.', [
        ':url' => Url::fromRoute('ruby_booking.book')->toString(),
      ]),
      '#default_value' => $config->get('enabled'),
    ];
    $form['days_ahead'] = [
      '#type' => 'number',
      '#title' => $this->t('Days ahead patients can book, including today'),
      '#default_value' => $config->get('days_ahead'),
      '#min' => 1,
      '#max' => 30,
      '#required' => TRUE,
    ];
    $form['online_share'] = [
      '#type' => 'number',
      '#title' => $this->t('Share of each shift that can be booked online (%)'),
      '#description' => $this->t('The rest is kept for walk-ins and phone bookings. Shift size comes from <a href=":url">reception queue settings</a>, the roster, approved leave and clinic holidays.', [
        ':url' => Url::fromRoute('ruby_queue.settings')->toString(),
      ]),
      '#default_value' => $config->get('online_share'),
      '#min' => 0,
      '#max' => 100,
      '#required' => TRUE,
    ];
    $form['cutoff_minutes'] = [
      '#type' => 'number',
      '#title' => $this->t('Stop booking for today this many minutes before a shift ends'),
      '#default_value' => $config->get('cutoff_minutes'),
      '#min' => 0,
      '#max' => 240,
      '#required' => TRUE,
    ];
    $form['mail_from'] = [
      '#type' => 'email',
      '#title' => $this->t('Send booking emails from'),
      '#description' => $this->t('An alias of the clinic mailbox, such as appointments@.'),
      '#default_value' => $config->get('mail_from'),
      '#required' => TRUE,
    ];
    $rows = [];
    foreach ($this->bookings->slots() as $slot) {
      $rows[] = [$slot['label'], $slot['remaining']];
    }
    $form['preview'] = [
      '#type' => 'details',
      '#title' => $this->t('Online places left, with the saved settings'),
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Shift'), $this->t('Places left online')],
        '#rows' => $rows,
      ],
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('ruby_booking.settings')
      ->set('enabled', (bool) $form_state->getValue('enabled'))
      ->set('days_ahead', (int) $form_state->getValue('days_ahead'))
      ->set('online_share', (int) $form_state->getValue('online_share'))
      ->set('cutoff_minutes', (int) $form_state->getValue('cutoff_minutes'))
      ->set('mail_from', trim((string) $form_state->getValue('mail_from')))
      ->save();
    // Show or hide "Book online" in the main menu.
    $this->menuLinks->rebuild();
    parent::submitForm($form, $form_state);
  }

}
