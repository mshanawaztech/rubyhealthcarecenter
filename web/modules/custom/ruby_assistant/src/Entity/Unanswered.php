<?php

declare(strict_types=1);

namespace Drupal\ruby_assistant\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A question Ask Ruby could not answer, kept briefly to improve answers.
 *
 * Holds only the words asked: no name, address, account or IP. Deleted
 * automatically after the configured number of days.
 */
#[ContentEntityType(
  id: 'ruby_faq_unanswered',
  label: new TranslatableMarkup('Unanswered question'),
  label_collection: new TranslatableMarkup('Unanswered questions'),
  base_table: 'ruby_faq_unanswered',
  admin_permission: 'administer ask ruby',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'question',
  ],
)]
final class Unanswered extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['question'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Question'))
      ->setSetting('max_length', 200);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Asked'));
    return $fields;
  }

}
