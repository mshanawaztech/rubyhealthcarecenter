<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A child's vaccination card: date of birth and whether to send reminders.
 */
#[ContentEntityType(
  id: 'ruby_vaccine_card',
  label: new TranslatableMarkup('Vaccination card'),
  label_collection: new TranslatableMarkup('Vaccination cards'),
  base_table: 'ruby_vaccine_card',
  admin_permission: 'record vaccinations',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class VaccineCard extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['patient'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Child'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_patient');
    $fields['birth_date'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Date of birth'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 10);
    $fields['reminders'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Email reminders to the parent'))
      ->setDefaultValue(TRUE);
    $fields['changed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Changed by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
