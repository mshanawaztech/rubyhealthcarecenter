<?php

declare(strict_types=1);

namespace Drupal\ruby_engage\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A patient's private rating of one visit.
 */
#[ContentEntityType(
  id: 'ruby_feedback',
  label: new TranslatableMarkup('Patient feedback'),
  label_collection: new TranslatableMarkup('Patient feedback'),
  base_table: 'ruby_feedback',
  admin_permission: 'view patient feedback',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class Feedback extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['visit'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Visit'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_visit');
    $fields['rating'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Rating (1 to 5)'))
      ->setRequired(TRUE);
    $fields['comment'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Comment'));
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Given'));
    return $fields;
  }

}
