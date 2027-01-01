<?php

declare(strict_types=1);

namespace Drupal\ruby_mail\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A pointer from a patient, booking or applicant to an email in the inbox.
 *
 * Only where the email is and who sent it: no subject, no text and no
 * attachments are copied. The email itself is read live from Zoho.
 */
#[ContentEntityType(
  id: 'ruby_mail_link',
  label: new TranslatableMarkup('Filed email'),
  label_collection: new TranslatableMarkup('Filed emails'),
  base_table: 'ruby_mail_link',
  admin_permission: 'use clinic mail',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class MailLink extends ContentEntityBase {

  /**
   * What an email can be filed against, with labels.
   */
  public const TARGETS = [
    'ruby_patient' => 'Patient',
    'ruby_booking' => 'Booking',
    'ruby_job_application' => 'Job applicant',
  ];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['uid_in_box'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Message number in the inbox'))
      ->setRequired(TRUE);
    $fields['message_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Message ID'))
      ->setSetting('max_length', 255);
    $fields['from_email'] = BaseFieldDefinition::create('email')
      ->setLabel(t('From'));
    $fields['received'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Received'));
    $fields['target_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Filed against'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::TARGETS);
    $fields['target_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Record'))
      ->setRequired(TRUE);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Filed'));
    return $fields;
  }

}
