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
 * A regular check-up plan, such as every 3 months for diabetes or BP.
 */
#[ContentEntityType(
  id: 'ruby_care_plan',
  label: new TranslatableMarkup('Regular check-up plan'),
  label_collection: new TranslatableMarkup('Regular check-up plans'),
  base_table: 'ruby_care_plan',
  admin_permission: 'record consultations',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class CarePlan extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['patient'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Patient'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_patient');
    $fields['diabetes'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Diabetes follow-up'))
      ->setDefaultValue(FALSE);
    $fields['bp'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Blood pressure follow-up'))
      ->setDefaultValue(FALSE);
    $fields['every_months'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Check-up every (months)'))
      ->setDefaultValue(3);
    $fields['next_check'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Next check-up'))
      ->setDescription(t('Y-m-d.'))
      ->setSetting('max_length', 10);
    $fields['active'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('On'))
      ->setDefaultValue(TRUE);
    $fields['changed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Changed by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
