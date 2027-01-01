<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * One vaccine dose given to a patient.
 */
#[ContentEntityType(
  id: 'ruby_vaccination',
  label: new TranslatableMarkup('Vaccination'),
  label_collection: new TranslatableMarkup('Vaccinations'),
  base_table: 'ruby_vaccination',
  admin_permission: 'record vaccinations',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class Vaccination extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['patient'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Patient'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_patient');
    $fields['dose'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Dose'))
      ->setDescription(t('The dose key from the schedule, for example mmr_1.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 32);
    $fields['given_on'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Given on'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 10);
    $fields['batch'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Brand and batch'))
      ->setSetting('max_length', 80);
    $fields['given_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Recorded by'))
      ->setSetting('target_type', 'user');
    $fields['removed'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Removed'));
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Recorded'));
    return $fields;
  }

}
