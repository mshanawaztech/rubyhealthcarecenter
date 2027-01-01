<?php

declare(strict_types=1);

namespace Drupal\ruby_finance\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Money the clinic spent: rent, supplies, utilities and the like.
 */
#[ContentEntityType(
  id: 'ruby_expense',
  label: new TranslatableMarkup('Expense'),
  label_collection: new TranslatableMarkup('Expenses'),
  base_table: 'ruby_expense',
  admin_permission: 'manage clinic finances',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class Expense extends ContentEntityBase {

  /**
   * Expense categories.
   */
  public const CATEGORIES = [
    'rent' => 'Rent',
    'utilities' => 'Electricity, water, internet, phone',
    'supplies' => 'Medical supplies and consumables',
    'equipment' => 'Equipment and repairs',
    'marketing' => 'Marketing and printing',
    'software' => 'Software and hosting',
    'staff_other' => 'Staff extras (uniforms, tea, travel)',
    'fees' => 'Licences, fees and professional services',
    'other' => 'Other',
  ];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['spent_on'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Date'))
      ->setDescription(t('Y-m-d.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 10);
    $fields['category'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Category'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::CATEGORIES);
    $fields['amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Amount'))
      ->setRequired(TRUE)
      ->setSetting('precision', 12)
      ->setSetting('scale', 2);
    $fields['note'] = BaseFieldDefinition::create('string')
      ->setLabel(t('What for'))
      ->setSetting('max_length', 160);
    $fields['created_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Added by'))
      ->setSetting('target_type', 'user');
    $fields['removed'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Removed'))
      ->setDescription(t('Removed expenses are kept so they can be restored.'));
    $fields['removed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Removed by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Added'));
    return $fields;
  }

}
