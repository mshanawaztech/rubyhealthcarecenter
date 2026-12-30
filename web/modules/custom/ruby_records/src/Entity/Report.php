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
 * A lab or X-ray report file, kept private, waiting for a doctor's review.
 */
#[ContentEntityType(
  id: 'ruby_report',
  label: new TranslatableMarkup('Report'),
  label_collection: new TranslatableMarkup('Reports'),
  handlers: [
    'access' => RecordsAccessControlHandler::class,
  ],
  base_table: 'ruby_report',
  admin_permission: 'administer ruby clinic',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'title',
  ],
)]
final class Report extends ContentEntityBase {

  /**
   * Where a report came from.
   */
  public const SOURCES = [
    'partner' => 'Uploaded by the partner',
    'clinic' => 'Brought by the patient',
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
    $fields['lab_order'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Order'))
      ->setSetting('target_type', 'ruby_lab_order');
    $fields['title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Title'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 160);
    $fields['report_date'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Report date'))
      ->setSetting('max_length', 10);
    $fields['file'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('File'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'file');
    $fields['source'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Source'))
      ->setSetting('allowed_values', self::SOURCES);
    $fields['uploaded_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Uploaded by'))
      ->setSetting('target_type', 'user');
    $fields['reviewed'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Reviewed'));
    $fields['reviewed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Reviewed by'))
      ->setSetting('target_type', 'user');
    $fields['review_note'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Review note'));
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Added'));
    return $fields;
  }

}
