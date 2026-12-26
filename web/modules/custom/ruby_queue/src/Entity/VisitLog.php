<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ruby_queue\Access\QueueEntityAccessControlHandler;

/**
 * Append-only audit entry: who did what to which visit, and when.
 */
#[ContentEntityType(
  id: 'ruby_visit_log',
  label: new TranslatableMarkup('Visit log entry'),
  handlers: [
    'access' => QueueEntityAccessControlHandler::class,
  ],
  base_table: 'ruby_visit_log',
  admin_permission: 'administer ruby queue',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class VisitLog extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['visit'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Visit'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_visit');
    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Staff member'))
      ->setSetting('target_type', 'user');
    $fields['action'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Action'))
      ->setSetting('max_length', 32);
    $fields['from_status'] = BaseFieldDefinition::create('string')
      ->setLabel(t('From'))
      ->setSetting('max_length', 16);
    $fields['to_status'] = BaseFieldDefinition::create('string')
      ->setLabel(t('To'))
      ->setSetting('max_length', 16);
    $fields['details'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Details'))
      ->setDescription(t('Short, non-clinical note, e.g. "squeeze-in" or "₹300 cash".'))
      ->setSetting('max_length', 255);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('When'));
    return $fields;
  }

}
