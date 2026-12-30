<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ruby_careers\Access\HiringAccessControlHandler;

/**
 * A job application and where it is in the hiring pipeline.
 */
#[ContentEntityType(
  id: 'ruby_job_application',
  label: new TranslatableMarkup('Job application'),
  label_collection: new TranslatableMarkup('Job applications'),
  handlers: [
    'access' => HiringAccessControlHandler::class,
  ],
  base_table: 'ruby_job_application',
  admin_permission: 'manage hiring',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'first_name',
  ],
)]
final class Application extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Pipeline stages, in order.
   */
  public const STAGES = [
    'new' => 'New',
    'shortlisted' => 'Shortlisted',
    'interview' => 'Interview',
    'offered' => 'Offered',
    'hired' => 'Hired',
    'rejected' => 'Not selected',
    'withdrawn' => 'Withdrawn',
  ];

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return trim($this->get('first_name')->value . ' ' . $this->get('last_name')->value);
  }

  /**
   * The job applied for.
   */
  public function job(): ?JobPost {
    $job = $this->get('job')->entity;
    return $job instanceof JobPost ? $job : NULL;
  }

  /**
   * The stage key.
   */
  public function stage(): string {
    return (string) $this->get('stage')->value;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['job'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Job'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_job');
    $fields['first_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('First name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 60);
    $fields['last_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Surname'))
      ->setSetting('max_length', 60);
    $fields['mobile'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Mobile'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 10);
    $fields['email'] = BaseFieldDefinition::create('email')
      ->setLabel(t('Email'))
      ->setRequired(TRUE);
    $fields['qualifications'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Qualifications'))
      ->setSetting('max_length', 200);
    $fields['council'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Registration council'))
      ->setSetting('max_length', 120);
    $fields['registration_number'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Registration number'))
      ->setSetting('max_length', 60);
    $fields['experience_years'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Years of experience'))
      ->setSetting('unsigned', TRUE);
    $fields['cover_note'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Note from the applicant'));
    $fields['cv'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('CV'))
      ->setDescription(t('A private file, deleted automatically after the keep period.'))
      ->setSetting('target_type', 'file');
    $fields['consent'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Agreed to the privacy notice'));
    $fields['stage'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Stage'))
      ->setRequired(TRUE)
      ->setDefaultValue('new')
      ->setSetting('allowed_values', self::STAGES);
    $fields['interview_at'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Interview'));
    $fields['interview_place'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Interview place or link'))
      ->setSetting('max_length', 255);
    $fields['registration_checked'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Registration checked'));
    $fields['registration_checked_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Registration checked by'))
      ->setSetting('target_type', 'user');
    $fields['notes'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Hiring notes'))
      ->setDescription(t('Dated notes, newest last. Never shown to the applicant.'));
    $fields['staff_account'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Staff login'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Applied'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
