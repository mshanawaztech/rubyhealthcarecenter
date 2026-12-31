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
 * A patient's request to see, correct or delete their data (DPDP).
 */
#[ContentEntityType(
  id: 'ruby_data_request',
  label: new TranslatableMarkup('Patient data request'),
  label_collection: new TranslatableMarkup('Patient data requests'),
  handlers: [
    'access' => RecordsAccessControlHandler::class,
  ],
  base_table: 'ruby_data_request',
  admin_permission: 'handle data requests',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'kind',
  ],
)]
final class DataRequest extends ContentEntityBase {

  /**
   * Kinds of request.
   */
  public const KINDS = [
    'access' => 'A copy of their data',
    'correction' => 'Correct their details',
    'deletion' => 'Delete their data',
    'other' => 'Other privacy request',
  ];

  /**
   * Request statuses.
   */
  public const STATUSES = [
    'open' => 'Open',
    'done' => 'Done',
    'refused' => 'Refused',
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
      ->setLabel(t('Request'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::KINDS);
    $fields['details'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('What the patient asked for'));
    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setRequired(TRUE)
      ->setDefaultValue('open')
      ->setSetting('allowed_values', self::STATUSES);
    $fields['due'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Reply due by'));
    $fields['outcome'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('What was done'));
    $fields['recorded_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Recorded by'))
      ->setSetting('target_type', 'user');
    $fields['handled_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Handled by'))
      ->setSetting('target_type', 'user');
    $fields['closed'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Closed'));
    $fields['erased'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Personal details erased'));
    $fields['erase_backup'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Encrypted copy of the erased details'))
      ->setDescription(t('Kept only until the erasure becomes final, so a mistake can be undone.'));
    $fields['final_after'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Erasure becomes final'));
    $fields['restored'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Erasure undone'));
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Received'));
    return $fields;
  }

}
