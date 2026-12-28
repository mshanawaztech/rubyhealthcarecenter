<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A clinic-wide holiday that closes all OPD shifts for a date.
 */
#[ContentEntityType(
  id: 'ruby_clinic_holiday',
  label: new TranslatableMarkup('Clinic holiday'),
  label_collection: new TranslatableMarkup('Clinic holidays'),
  base_table: 'ruby_clinic_holiday',
  admin_permission: 'manage staff roster',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class ClinicHoliday extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['holiday_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Date'))
      ->setRequired(TRUE)
      ->setSetting('datetime_type', 'date');
    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Holiday'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 120);
    $fields['created_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Added by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Updated'));
    return $fields;
  }

}
