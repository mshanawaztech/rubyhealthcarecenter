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
 * A job opening shown on the careers page while it is open.
 */
#[ContentEntityType(
  id: 'ruby_job',
  label: new TranslatableMarkup('Job post'),
  label_collection: new TranslatableMarkup('Job posts'),
  handlers: [
    'access' => HiringAccessControlHandler::class,
  ],
  base_table: 'ruby_job',
  admin_permission: 'manage hiring',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'title',
  ],
)]
final class JobPost extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Kinds of role, which also decide the staff login role at hiring.
   */
  public const ROLES = [
    'doctor' => 'Doctor',
    'nurse' => 'Nurse',
    'receptionist' => 'Receptionist',
    'pharmacist' => 'Pharmacist',
    'lab' => 'Lab technician',
    'other' => 'Other',
  ];

  /**
   * Employment types, using the values Google job search understands.
   */
  public const EMPLOYMENT = [
    'FULL_TIME' => 'Full time',
    'PART_TIME' => 'Part time',
    'CONTRACTOR' => 'Visiting or contract',
  ];

  /**
   * Post statuses.
   */
  public const STATUSES = [
    'draft' => 'Draft (not shown)',
    'open' => 'Open (shown on the careers page)',
    'closed' => 'Closed',
  ];

  /**
   * Whether the post takes applications today.
   */
  public function isOpen(string $today): bool {
    $closes = (string) $this->get('closes')->value;
    return $this->get('status')->value === 'open' && ($closes === '' || $closes >= $today);
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Job title'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 120);
    $fields['role_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Kind of role'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::ROLES);
    $fields['employment_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Employment type'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::EMPLOYMENT);
    $fields['shift'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Shift or hours'))
      ->setSetting('max_length', 120);
    $fields['description'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('About the job'));
    $fields['requirements'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('What we need'));
    $fields['salary_note'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Pay (optional, shown publicly)'))
      ->setSetting('max_length', 120);
    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setRequired(TRUE)
      ->setDefaultValue('draft')
      ->setSetting('allowed_values', self::STATUSES);
    $fields['closes'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Applications close'))
      ->setDescription(t('Y-m-d, or empty for no closing date.'))
      ->setSetting('max_length', 10);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
