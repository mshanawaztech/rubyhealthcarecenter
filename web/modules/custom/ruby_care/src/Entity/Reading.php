<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A sugar or HbA1c result for a patient's care chart.
 */
#[ContentEntityType(
  id: 'ruby_care_reading',
  label: new TranslatableMarkup('Care reading'),
  label_collection: new TranslatableMarkup('Care readings'),
  base_table: 'ruby_care_reading',
  admin_permission: 'record care readings',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class Reading extends ContentEntityBase {

  /**
   * Kinds of reading, with their unit.
   */
  public const KINDS = [
    'fbs' => 'Fasting sugar (mg/dL)',
    'ppbs' => 'After-meal sugar (mg/dL)',
    'rbs' => 'Random sugar (mg/dL)',
    'hba1c' => 'HbA1c (%)',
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
    $fields['kind'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Reading'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::KINDS);
    $fields['value'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Value'))
      ->setRequired(TRUE)
      ->setSetting('precision', 6)
      ->setSetting('scale', 1);
    $fields['taken_on'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Date'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 10);
    $fields['entered_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Entered by'))
      ->setSetting('target_type', 'user');
    $fields['removed'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Removed'));
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Entered'));
    return $fields;
  }

}
