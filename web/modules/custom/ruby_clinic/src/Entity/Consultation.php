<?php

declare(strict_types=1);

namespace Drupal\ruby_clinic\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItem;
use Drupal\ruby_clinic\Access\ConsultationAccessControlHandler;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\user\UserInterface;

/**
 * The doctor's record of one visit: notes, diagnosis and prescription.
 *
 * Once finished it is locked. Corrections are appended as dated notes, so
 * what was printed for the patient always stays on record.
 */
#[ContentEntityType(
  id: 'ruby_consultation',
  label: new TranslatableMarkup('Consultation'),
  label_collection: new TranslatableMarkup('Consultations'),
  handlers: [
    'access' => ConsultationAccessControlHandler::class,
  ],
  base_table: 'ruby_consultation',
  admin_permission: 'administer ruby clinic',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class Consultation extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * The visit this consultation belongs to.
   */
  public function visit(): ?Visit {
    $visit = $this->get('visit')->entity;
    return $visit instanceof Visit ? $visit : NULL;
  }

  /**
   * The patient.
   */
  public function patient(): ?Patient {
    $patient = $this->get('patient')->entity;
    return $patient instanceof Patient ? $patient : NULL;
  }

  /**
   * The doctor who wrote it.
   */
  public function doctor(): ?UserInterface {
    $doctor = $this->get('doctor')->entity;
    return $doctor instanceof UserInterface ? $doctor : NULL;
  }

  /**
   * Whether it has been finished (and is therefore locked).
   */
  public function isFinal(): bool {
    return $this->get('status')->value === 'final';
  }

  /**
   * The prescribed medicines.
   *
   * @return array[]
   *   Each with name, dose, when, days and note.
   */
  public function medicines(): array {
    $items = json_decode((string) $this->get('medicines')->value, TRUE);
    return is_array($items) ? $items : [];
  }

  /**
   * The patient's prescription link: token, 6-digit code and expiry.
   *
   * Kept in one place so the update hook installs exactly these fields.
   *
   * @return \Drupal\Core\Field\BaseFieldDefinition[]
   *   Keyed by field name.
   */
  public static function linkFields(): array {
    return [
      'link_token' => BaseFieldDefinition::create('string')
        ->setLabel(t('Patient link token'))
        ->setSetting('max_length', 64),
      'link_code' => BaseFieldDefinition::create('string')
        ->setLabel(t('Patient link code'))
        ->setDescription(t('6 digits, printed on the prescription; needed with the link.'))
        ->setSetting('max_length', 6),
      'link_until' => BaseFieldDefinition::create('timestamp')
        ->setLabel(t('Patient link expires')),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['visit'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Visit'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_visit');
    $fields['patient'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Patient'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_patient');
    $fields['doctor'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Doctor'))
      ->setSetting('target_type', 'user');
    foreach ([
      'complaint' => t('Complaint'),
      'findings' => t('Examination findings'),
      'diagnosis' => t('Diagnosis'),
      'advice' => t('Advice'),
    ] as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('string_long')->setLabel($label);
    }
    $fields['medicines'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Medicines'))
      ->setDescription(t('JSON list of name, dose, when, days and note.'));
    $fields['follow_up'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Follow-up date'))
      ->setSetting('datetime_type', DateTimeItem::DATETIME_TYPE_DATE);
    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setRequired(TRUE)
      ->setDefaultValue('draft')
      ->setSetting('allowed_values', ['draft' => 'Draft', 'final' => 'Finished']);
    $fields['finished'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Finished'));
    $fields['corrections'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Correction notes'))
      ->setDescription(t('Dated notes added after the consultation was finished. Never edited.'));
    $fields += self::linkFields();
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Started'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
