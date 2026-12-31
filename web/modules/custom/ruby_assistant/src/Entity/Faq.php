<?php

declare(strict_types=1);

namespace Drupal\ruby_assistant\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A clinic-approved question and answer Ask Ruby can give.
 */
#[ContentEntityType(
  id: 'ruby_faq',
  label: new TranslatableMarkup('Approved answer'),
  label_collection: new TranslatableMarkup('Approved answers'),
  base_table: 'ruby_faq',
  admin_permission: 'administer ask ruby',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'question',
  ],
)]
final class Faq extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['question'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Question'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 200);
    $fields['keywords'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Words people might use'))
      ->setDescription(t('Comma-separated.'))
      ->setSetting('max_length', 500);
    $fields['answer'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Answer'))
      ->setRequired(TRUE);
    $fields['weight'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Order'))
      ->setDefaultValue(0);
    $fields['published'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Approved and shown'))
      ->setDefaultValue(TRUE);
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
