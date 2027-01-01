<?php

declare(strict_types=1);

namespace Drupal\ruby_payroll\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A one-off amount for one month: a bonus, an allowance or a deduction.
 */
#[ContentEntityType(
  id: 'ruby_pay_adjustment',
  label: new TranslatableMarkup('Pay adjustment'),
  label_collection: new TranslatableMarkup('Pay adjustments'),
  base_table: 'ruby_pay_adjustment',
  admin_permission: 'manage payroll',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class PayAdjustment extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['profile'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Staff'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_pay_profile');
    $fields['month'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Month'))
      ->setDescription(t('YYYY-MM.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 7);
    $fields['amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Amount'))
      ->setDescription(t('Negative for a deduction.'))
      ->setRequired(TRUE)
      ->setSetting('precision', 12)
      ->setSetting('scale', 2);
    $fields['note'] = BaseFieldDefinition::create('string')
      ->setLabel(t('What for'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 120);
    $fields['created_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Added by'))
      ->setSetting('target_type', 'user');
    $fields['removed'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Removed'));
    $fields['removed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Removed by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Added'));
    return $fields;
  }

}
