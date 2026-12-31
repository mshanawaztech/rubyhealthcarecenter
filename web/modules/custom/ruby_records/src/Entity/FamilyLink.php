<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ruby_records\Access\RecordsAccessControlHandler;

/**
 * Links two patients of one family, such as a parent and a child.
 */
#[ContentEntityType(
  id: 'ruby_family_link',
  label: new TranslatableMarkup('Family link'),
  label_collection: new TranslatableMarkup('Family links'),
  handlers: [
    'access' => RecordsAccessControlHandler::class,
  ],
  base_table: 'ruby_family_link',
  admin_permission: 'handle data requests',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class FamilyLink extends ContentEntityBase {

  /**
   * How the second patient relates to the first.
   */
  public const RELATIONS = [
    'child' => 'Child',
    'parent' => 'Parent',
    'spouse' => 'Spouse',
    'sibling' => 'Brother or sister',
    'guardian' => 'Guardian',
    'ward' => 'In their care',
    'other' => 'Other family',
  ];

  /**
   * The same relation seen from the other patient.
   */
  public const REVERSE = [
    'child' => 'parent',
    'parent' => 'child',
    'spouse' => 'spouse',
    'sibling' => 'sibling',
    'guardian' => 'ward',
    'ward' => 'guardian',
    'other' => 'other',
  ];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['patient'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Patient'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_patient');
    $fields['relative'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Family member'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_patient');
    $fields['relation'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Family member is their'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::RELATIONS);
    $fields['created_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Linked by'))
      ->setSetting('target_type', 'user');
    $fields['removed'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Removed'))
      ->setDescription(t('Removed links are kept so they can be restored.'));
    $fields['removed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Removed by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Linked'));
    return $fields;
  }

}
