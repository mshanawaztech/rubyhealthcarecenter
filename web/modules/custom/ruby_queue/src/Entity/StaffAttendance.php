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
 * One staff member's QR attendance record for a clinic day.
 */
#[ContentEntityType(
  id: 'ruby_staff_attendance',
  label: new TranslatableMarkup('Staff attendance'),
  label_collection: new TranslatableMarkup('Staff attendance records'),
  base_table: 'ruby_staff_attendance',
  admin_permission: 'manage staff roster',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class StaffAttendance extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['staff'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Staff member'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'user');
    $fields['attendance_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Clinic date'))
      ->setRequired(TRUE)
      ->setSetting('datetime_type', 'date');
    $fields['check_in'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Checked in'));
    $fields['check_out'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Checked out'));
    $fields['source'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Record source'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', [
        'qr' => 'QR scan',
        'correction' => 'Approved correction',
      ]);
    $fields['created_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Created by'))
      ->setSetting('target_type', 'user');
    $fields['changed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Last changed by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Updated'));
    return $fields;
  }

}
