<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_records\Access\RecordsAccessControlHandler;

/**
 * A lab test or X-ray order, and where it was shared with consent.
 */
#[ContentEntityType(
  id: 'ruby_lab_order',
  label: new TranslatableMarkup('Lab or X-ray order'),
  label_collection: new TranslatableMarkup('Lab and X-ray orders'),
  handlers: [
    'access' => RecordsAccessControlHandler::class,
  ],
  base_table: 'ruby_lab_order',
  admin_permission: 'administer ruby clinic',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'ref',
  ],
)]
final class LabOrder extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Kinds of order.
   */
  public const KINDS = ['lab' => 'Lab tests', 'xray' => 'X-ray or imaging'];

  /**
   * Order statuses.
   */
  public const STATUSES = [
    'ordered' => 'Ordered',
    'shared' => 'Shared with partner',
    'opened' => 'Opened by partner',
    'resulted' => 'Results received',
    'reviewed' => 'Results reviewed',
    'cancelled' => 'Cancelled',
  ];

  /**
   * The patient.
   */
  public function patient(): ?Patient {
    $patient = $this->get('patient')->entity;
    return $patient instanceof Patient ? $patient : NULL;
  }

  /**
   * The status key.
   */
  public function status(): string {
    return (string) $this->get('status')->value;
  }

  /**
   * The tests, one per line.
   *
   * @return string[]
   *   Test names.
   */
  public function tests(): array {
    return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->get('tests')->value) ?: [])));
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['ref'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Order number'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 16);
    $fields['patient'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Patient'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_patient');
    $fields['visit'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Visit'))
      ->setSetting('target_type', 'ruby_visit');
    $fields['doctor'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Ordered by'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'user');
    $fields['kind'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Kind'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::KINDS);
    $fields['tests'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Tests'))
      ->setRequired(TRUE);
    $fields['instructions'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Instructions for the lab and patient'))
      ->setDescription(t('Such as "fasting 10 to 12 hours". Shown to the partner, so no clinical notes.'));
    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setRequired(TRUE)
      ->setDefaultValue('ordered')
      ->setSetting('allowed_values', self::STATUSES);
    $fields['partner'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Shared with'))
      ->setSetting('target_type', 'ruby_partner');
    $fields['consent_at'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Patient agreed to share'));
    $fields['consent_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Consent recorded by'))
      ->setSetting('target_type', 'user');
    $fields['token'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Partner link key'))
      ->setSetting('max_length', 64);
    $fields['link_until'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Partner link works until'));
    $fields['shared_at'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Shared'));
    $fields['opened_at'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Opened by partner'));
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Ordered'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
