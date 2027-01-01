<?php

declare(strict_types=1);

namespace Drupal\ruby_promotions\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * One use of an offer, on a booking or at the desk.
 *
 * A cancelled booking releases its use (it is marked, not deleted), so the
 * place goes back to the offer.
 */
#[ContentEntityType(
  id: 'ruby_promotion_use',
  label: new TranslatableMarkup('Offer use'),
  label_collection: new TranslatableMarkup('Offer uses'),
  base_table: 'ruby_promotion_use',
  admin_permission: 'manage promotions',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class PromotionUse extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['promotion'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Offer'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_promotion');
    $fields['booking'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Booking'))
      ->setSetting('target_type', 'ruby_booking');
    $fields['visit'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Visit'))
      ->setSetting('target_type', 'ruby_visit');
    $fields['mobile'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Mobile'))
      ->setSetting('max_length', 16);
    $fields['channel'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Where'))
      ->setSetting('max_length', 16);
    $fields['fee'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Fee'))
      ->setSetting('precision', 10)
      ->setSetting('scale', 2);
    $fields['discount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Discount'))
      ->setSetting('precision', 10)
      ->setSetting('scale', 2);
    $fields['released'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Released'))
      ->setDescription(t('Set when the booking was cancelled; the place goes back to the offer.'));
    $fields['created_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Recorded by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Used'));
    return $fields;
  }

}
