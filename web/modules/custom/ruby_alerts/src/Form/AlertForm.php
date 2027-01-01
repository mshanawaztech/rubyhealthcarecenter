<?php

declare(strict_types=1);

namespace Drupal\ruby_alerts\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_alerts\Entity\Alert;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Adds or changes a website alert.
 */
final class AlertForm extends FormBase {

  /**
   * Language labels, in their own script.
   */
  private const LABELS = [
    'te' => 'తెలుగు (Telugu)',
    'hi' => 'हिन्दी (Hindi)',
    'ur' => 'اردو (Urdu)',
  ];

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('entity_type.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_alerts_alert';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Alert $ruby_alert = NULL): array {
    $form_state->set('alert', $ruby_alert?->id());
    $form['message'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Message in English'),
      '#maxlength' => 300,
      '#required' => TRUE,
      '#default_value' => $ruby_alert?->get('message')->value,
      '#description' => $this->t('One or two short sentences, for example: The clinic is closed on Monday 26 January for Republic Day.'),
    ];
    $form['translations'] = [
      '#type' => 'details',
      '#title' => $this->t('Telugu, Hindi and Urdu'),
      '#description' => $this->t('Shown on those language pages. An empty box shows the English message there.'),
      '#open' => TRUE,
    ];
    foreach (self::LABELS as $langcode => $label) {
      $form['translations']['message_' . $langcode] = [
        '#type' => 'textfield',
        '#title' => $label,
        '#maxlength' => 300,
        '#default_value' => $ruby_alert?->get('message_' . $langcode)->value,
        '#attributes' => ['lang' => $langcode, 'dir' => $langcode === 'ur' ? 'rtl' : 'ltr'],
      ];
    }
    $form['level'] = [
      '#type' => 'radios',
      '#title' => $this->t('Level'),
      '#options' => [
        'info' => $this->t('Information: blue; visitors can close it'),
        'warning' => $this->t('Important: amber; visitors can close it'),
        'urgent' => $this->t('Urgent: red; always shown'),
      ],
      '#default_value' => $ruby_alert?->get('level')->value ?? 'info',
      '#required' => TRUE,
    ];
    $form['link'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Link (optional)'),
      '#maxlength' => 255,
      '#default_value' => $ruby_alert?->get('link')->value,
      '#description' => $this->t('A page on this site, such as /contact or /book, or a full https:// address.'),
    ];
    $form['starts'] = [
      '#type' => 'date',
      '#title' => $this->t('Show from'),
      '#default_value' => $ruby_alert?->get('starts')->value,
      '#description' => $this->t('Leave empty to show it at once.'),
    ];
    $form['ends'] = [
      '#type' => 'date',
      '#title' => $this->t('Show until (last day)'),
      '#default_value' => $ruby_alert?->get('ends')->value,
      '#description' => $this->t('Leave empty to keep it up until you remove it.'),
    ];
    $form['active'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('On'),
      '#default_value' => $ruby_alert ? (bool) $ruby_alert->get('active')->value : TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save'), '#button_type' => 'primary'];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $link = trim((string) $form_state->getValue('link'));
    if ($link !== '' && !((str_starts_with($link, '/') && !str_starts_with($link, '//')) || str_starts_with($link, 'https://'))) {
      $form_state->setErrorByName('link', $this->t('Use a page on this site starting with /, or a full address starting with https://.'));
    }
    $starts = (string) $form_state->getValue('starts');
    $ends = (string) $form_state->getValue('ends');
    if ($starts !== '' && $ends !== '' && $ends < $starts) {
      $form_state->setErrorByName('ends', $this->t('The last day cannot be before the first day.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $id = $form_state->get('alert');
    $storage = $this->entityTypeManager->getStorage('ruby_alert');
    $alert = $id ? $storage->load($id) : $storage->create();
    $keys = ['message', 'level', 'link', 'starts', 'ends', 'active'];
    foreach (array_keys(self::LABELS) as $langcode) {
      $keys[] = 'message_' . $langcode;
    }
    foreach ($keys as $key) {
      $value = $form_state->getValue($key);
      $alert->set($key, is_string($value) ? trim($value) : $value);
    }
    $alert->set('changed_by', $this->currentUser()->id())->save();
    $this->messenger()->addStatus($this->t('Alert saved. The website shows it within 15 minutes.'));
    $form_state->setRedirect('ruby_alerts.list');
  }

}
