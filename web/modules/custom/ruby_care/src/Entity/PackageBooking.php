<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The check-up package chosen with a booking, at the price on the day.
 */
#[ContentEntityType(
  id: 'ruby_package_booking',
  label: new TranslatableMarkup('Package booking'),
  label_collection: new TranslatableMarkup('Package bookings'),
  base_table: 'ruby_package_booking',
  admin_permission: 'manage check-up packages',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class PackageBooking extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['booking'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Booking'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_booking');
    $fields['package'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Package'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_package');
    $fields['price'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Price'))
      ->setSetting('precision', 10)
      ->setSetting('scale', 2);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Chosen'));
    return $fields;
  }

}
