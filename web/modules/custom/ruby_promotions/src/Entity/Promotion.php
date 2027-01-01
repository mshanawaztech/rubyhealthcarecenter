<?php

declare(strict_types=1);

namespace Drupal\ruby_promotions\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * An offer: a discount on the consultation fee.
 *
 * Without a code it applies by itself (the online launch offer); with a
 * code the patient or reception enters it.
 */
#[ContentEntityType(
  id: 'ruby_promotion',
  label: new TranslatableMarkup('Offer'),
  label_collection: new TranslatableMarkup('Offers and promo codes'),
  base_table: 'ruby_promotion',
  admin_permission: 'manage promotions',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'label',
  ],
)]
final class Promotion extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Where an offer can be used.
   */
  public const CHANNELS = [
    'online' => 'Online bookings',
    'desk' => 'At the reception desk',
    'both' => 'Online and at the desk',
  ];

  /**
   * Kinds of discount.
   */
  public const KINDS = [
    'percent' => 'Percent off',
    'amount' => 'Rupees off',
  ];

  /**
   * The code in capitals, or '' for an automatic offer.
   */
  public function code(): string {
    return (string) $this->get('code')->value;
  }

  /**
   * Whether the offer was removed (it can be restored).
   */
  public function isRemoved(): bool {
    return (bool) $this->get('removed')->value;
  }

  /**
   * Whether it can be used on a channel ('online' or 'desk').
   */
  public function allows(string $channel): bool {
    $own = (string) $this->get('channel')->value;
    return $own === 'both' || $own === $channel;
  }

  /**
   * The discount on a fee, in whole rupees, never more than the fee.
   */
  public function discountOn(float $fee): float {
    $value = (float) $this->get('value')->value;
    $off = $this->get('kind')->value === 'amount' ? $value : $fee * $value / 100;
    return (float) min($fee, max(0, round($off)));
  }

  /**
   * A short description such as "10% off" or "₹50 off".
   */
  public function describe(): string {
    $value = (float) $this->get('value')->value;
    return $this->get('kind')->value === 'amount'
      ? (string) new TranslatableMarkup('₹@amount off', ['@amount' => number_format($value)])
      : (string) new TranslatableMarkup('@percent% off', ['@percent' => rtrim(rtrim(number_format($value, 1), '0'), '.')]);
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 100);
    $fields['code'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Promo code'))
      ->setDescription(t('Empty for an offer that applies by itself.'))
      ->setSetting('max_length', 32);
    $fields['kind'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Discount'))
      ->setRequired(TRUE)
      ->setDefaultValue('percent')
      ->setSetting('allowed_values', self::KINDS);
    $fields['value'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Amount'))
      ->setRequired(TRUE)
      ->setSetting('precision', 8)
      ->setSetting('scale', 2);
    $fields['channel'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Where'))
      ->setRequired(TRUE)
      ->setDefaultValue('online')
      ->setSetting('allowed_values', self::CHANNELS);
    $fields['max_uses'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Limit'))
      ->setDescription(t('0 means no limit.'))
      ->setDefaultValue(0);
    $fields['once_per_patient'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Once per patient'))
      ->setDefaultValue(TRUE);
    $fields['starts'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Starts'));
    $fields['expires'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Ends'))
      ->setDescription(t('Empty for no end date.'));
    $fields['active'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('On'))
      ->setDefaultValue(TRUE);
    $fields['referrer_mobile'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Referral code of'))
      ->setDescription(t("Set on a patient's own referral code: only new patients can use it, not the referrer."))
      ->setSetting('max_length', 16);
    $fields['only_mobile'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Only for this mobile'))
      ->setDescription(t('Set on a thank-you code: only this patient can use it.'))
      ->setSetting('max_length', 16);
    $fields['created_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Created by'))
      ->setSetting('target_type', 'user');
    $fields['removed'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Removed'))
      ->setDescription(t('Removed offers are kept so they can be restored.'));
    $fields['removed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Removed by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
