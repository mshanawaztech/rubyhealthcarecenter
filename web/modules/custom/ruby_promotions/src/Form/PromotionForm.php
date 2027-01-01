<?php

declare(strict_types=1);

namespace Drupal\ruby_promotions\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_promotions\Entity\Promotion;
use Drupal\ruby_promotions\PromotionManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Add or change an offer or promo code.
 *
 * New promo codes end 10 days from today unless staff choose otherwise.
 */
final class PromotionForm extends FormBase {

  /**
   * Days a new promo code lasts.
   */
  public const CODE_DAYS = 10;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The offers service.
   *
   * @var \Drupal\ruby_promotions\PromotionManager
   */
  protected $promotions;

  /**
   * The time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected $time;

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\ruby_promotions\PromotionManager $promotions
   *   The offers service.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, PromotionManager $promotions, TimeInterface $time) {
    $this->entityTypeManager = $entity_type_manager;
    $this->promotions = $promotions;
    $this->time = $time;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('ruby_promotions.manager'),
      $container->get('datetime.time'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_promotions_promotion';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Promotion $ruby_promotion = NULL): array {
    $form_state->set('promotion_id', $ruby_promotion?->id());
    $today = new DrupalDateTime('@' . $this->time->getRequestTime());
    $starts = (int) $ruby_promotion?->get('starts')->value;
    $expires = (int) $ruby_promotion?->get('expires')->value;
    if ($ruby_promotion) {
      $used = $this->promotions->usedCount($ruby_promotion);
      $form['used'] = [
        '#markup' => '<p>' . $this->t('Used @count times so far.', ['@count' => $used]) . '</p>',
      ];
    }
    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#description' => $this->t('Patients see it, for example "Health camp offer".'),
      '#required' => TRUE,
      '#maxlength' => 100,
      '#default_value' => $ruby_promotion?->label(),
    ];
    $form['code'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Promo code'),
      '#description' => $this->t('Letters, numbers and dashes, for example CAMP10. Leave empty for an offer that applies by itself to online bookings.'),
      '#maxlength' => 32,
      '#size' => 20,
      '#default_value' => $ruby_promotion ? $ruby_promotion->code() : '',
    ];
    $form['kind'] = [
      '#type' => 'radios',
      '#title' => $this->t('Discount'),
      '#options' => [
        'percent' => $this->t('Percent off the fee'),
        'amount' => $this->t('Rupees off the fee'),
      ],
      '#default_value' => $ruby_promotion?->get('kind')->value ?? 'percent',
      '#required' => TRUE,
    ];
    $form['value'] = [
      '#type' => 'number',
      '#title' => $this->t('How much off'),
      '#description' => $this->t('The consultation fee is ₹@fee.', ['@fee' => number_format($this->promotions->fee())]),
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
      '#default_value' => $ruby_promotion ? (int) $ruby_promotion->get('value')->value : 10,
    ];
    $form['channel'] = [
      '#type' => 'radios',
      '#title' => $this->t('Where it can be used'),
      '#options' => Promotion::CHANNELS,
      '#default_value' => $ruby_promotion?->get('channel')->value ?? 'both',
      '#required' => TRUE,
    ];
    $form['max_uses'] = [
      '#type' => 'number',
      '#title' => $this->t('Limit'),
      '#description' => $this->t('How many times it can be used in total. 0 for no limit. Cancelled bookings give their place back.'),
      '#min' => 0,
      '#step' => 1,
      '#default_value' => $ruby_promotion ? (int) $ruby_promotion->get('max_uses')->value : 0,
    ];
    $form['once_per_patient'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Once per patient (by mobile number)'),
      '#default_value' => $ruby_promotion ? (bool) $ruby_promotion->get('once_per_patient')->value : TRUE,
    ];
    $form['starts'] = [
      '#type' => 'date',
      '#title' => $this->t('Starts'),
      '#default_value' => ($starts ? new DrupalDateTime('@' . $starts) : $today)->format('Y-m-d'),
    ];
    $form['expires'] = [
      '#type' => 'date',
      '#title' => $this->t('Last day'),
      '#description' => $this->t('New promo codes end @days days from today. Leave empty for no end date.', ['@days' => self::CODE_DAYS]),
      '#default_value' => $ruby_promotion
        ? ($expires ? (new DrupalDateTime('@' . $expires))->format('Y-m-d') : '')
        : (clone $today)->modify('+' . self::CODE_DAYS . ' days')->format('Y-m-d'),
    ];
    $form['active'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('On'),
      '#description' => $this->t('Untick to pause it without removing it.'),
      '#default_value' => $ruby_promotion ? (bool) $ruby_promotion->get('active')->value : TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $raw = trim((string) $form_state->getValue('code'));
    $code = PromotionManager::normaliseCode($raw);
    if ($raw !== '' && ($code !== strtoupper($raw) || strlen($code) < 4)) {
      $form_state->setErrorByName('code', $this->t('Use at least 4 letters, numbers or dashes, with no spaces.'));
    }
    $same = $code !== '' ? $this->promotions->byCode($code) : NULL;
    if ($same && (int) $same->id() !== (int) $form_state->get('promotion_id')) {
      $form_state->setErrorByName('code', $this->t('Another offer already uses this code.'));
    }
    $value = (float) $form_state->getValue('value');
    if ($form_state->getValue('kind') === 'percent' && $value > 50) {
      $form_state->setErrorByName('value', $this->t('At most 50% off. For a free visit, reception records it as free.'));
    }
    if ($form_state->getValue('kind') === 'amount' && $value >= $this->promotions->fee()) {
      $form_state->setErrorByName('value', $this->t('Less than the ₹@fee fee. For a free visit, reception records it as free.', ['@fee' => number_format($this->promotions->fee())]));
    }
    if ($code === '' && $form_state->getValue('channel') !== 'online') {
      $form_state->setErrorByName('channel', $this->t('An offer without a code only works for online bookings. Add a code for use at the desk.'));
    }
    $starts = (string) $form_state->getValue('starts');
    $expires = (string) $form_state->getValue('expires');
    if ($starts !== '' && $expires !== '' && $expires < $starts) {
      $form_state->setErrorByName('expires', $this->t('The last day must be on or after the start.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $storage = $this->entityTypeManager->getStorage('ruby_promotion');
    $id = $form_state->get('promotion_id');
    /** @var \Drupal\ruby_promotions\Entity\Promotion $promotion */
    $promotion = $id ? $storage->load($id) : $storage->create(['created_by' => $this->currentUser()->id()]);
    $starts = (string) $form_state->getValue('starts');
    $expires = (string) $form_state->getValue('expires');
    $promotion
      ->set('label', trim((string) $form_state->getValue('label')))
      ->set('code', PromotionManager::normaliseCode((string) $form_state->getValue('code')))
      ->set('kind', $form_state->getValue('kind'))
      ->set('value', (int) $form_state->getValue('value'))
      ->set('channel', $form_state->getValue('channel'))
      ->set('max_uses', max(0, (int) $form_state->getValue('max_uses')))
      ->set('once_per_patient', (bool) $form_state->getValue('once_per_patient'))
      ->set('starts', $starts !== '' ? (new DrupalDateTime($starts . ' 00:00:00'))->getTimestamp() : NULL)
      ->set('expires', $expires !== '' ? (new DrupalDateTime($expires . ' 23:59:59'))->getTimestamp() : NULL)
      ->set('active', (bool) $form_state->getValue('active'))
      ->save();
    $this->messenger()->addStatus($this->t('@name saved.', ['@name' => $promotion->label()]));
    $form_state->setRedirect('ruby_promotions.list');
  }

}
