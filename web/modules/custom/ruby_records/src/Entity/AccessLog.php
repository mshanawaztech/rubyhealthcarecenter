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
 * Who viewed, ordered, shared, uploaded or downloaded which patient's records.
 */
#[ContentEntityType(
  id: 'ruby_records_log',
  label: new TranslatableMarkup('Records access log entry'),
  label_collection: new TranslatableMarkup('Records access log'),
  handlers: [
    'access' => RecordsAccessControlHandler::class,
  ],
  base_table: 'ruby_records_log',
  admin_permission: 'view records access log',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'action',
  ],
)]
final class AccessLog extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['patient'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Patient'))
      ->setSetting('target_type', 'ruby_patient');
    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Staff member'))
      ->setSetting('target_type', 'user');
    $fields['actor'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Who, when not staff'))
      ->setDescription(t('For example the partner who opened a link.'))
      ->setSetting('max_length', 120);
    $fields['action'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Action'))
      ->setSetting('max_length', 40);
    $fields['details'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Details'))
      ->setSetting('max_length', 255);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('When'));
    return $fields;
  }

}
