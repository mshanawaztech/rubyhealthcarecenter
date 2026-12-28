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
 * An auditable staff leave request.
 */
#[ContentEntityType(
  id: 'ruby_staff_leave',
  label: new TranslatableMarkup('Staff leave request'),
  label_collection: new TranslatableMarkup('Staff leave requests'),
  base_table: 'ruby_staff_leave',
  admin_permission: 'manage staff roster',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class StaffLeaveRequest extends ContentEntityBase {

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
    $fields['start_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('First day of leave'))
      ->setRequired(TRUE)
      ->setSetting('datetime_type', 'date');
    $fields['end_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Last day of leave'))
      ->setRequired(TRUE)
      ->setSetting('datetime_type', 'date');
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
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Submitted'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Updated'));
    return $fields;
  }

}
