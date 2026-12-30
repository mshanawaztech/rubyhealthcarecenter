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
 * A staff-submitted request to correct a missed attendance punch.
 */
#[ContentEntityType(
  id: 'ruby_attendance_correction',
  label: new TranslatableMarkup('Attendance correction request'),
  label_collection: new TranslatableMarkup('Attendance correction requests'),
  base_table: 'ruby_attendance_correction',
  admin_permission: 'manage staff roster',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class StaffAttendanceCorrection extends ContentEntityBase {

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
    $fields['requested_check_in'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Requested check-in time'))
      ->setSetting('max_length', 5);
    $fields['requested_check_out'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Requested check-out time'))
      ->setSetting('max_length', 5);
    $fields['reason'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Reason'))
      ->setRequired(TRUE);
    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Decision'))
      ->setRequired(TRUE)
      ->setDefaultValue('pending')
      ->setSetting('allowed_values', [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
      ]);
    $fields['reviewed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Reviewed by'))
      ->setSetting('target_type', 'user');
    $fields['reviewed'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Reviewed at'));
    $fields['previous_check_in'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Previous check-in time'));
    $fields['previous_check_out'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Previous check-out time'));
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Submitted'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Updated'));
    return $fields;
  }

}
