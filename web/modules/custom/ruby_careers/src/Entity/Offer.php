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
 * An offer letter: the terms, the exact text sent, and the reply.
 */
#[ContentEntityType(
  id: 'ruby_job_offer',
  label: new TranslatableMarkup('Offer letter'),
  label_collection: new TranslatableMarkup('Offer letters'),
  handlers: [
    'access' => HiringAccessControlHandler::class,
  ],
  base_table: 'ruby_job_offer',
  admin_permission: 'manage hiring',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'position',
  ],
)]
final class Offer extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Offer statuses.
   */
  public const STATUSES = [
    'draft' => 'Draft',
    'sent' => 'Sent',
    'accepted' => 'Accepted',
    'declined' => 'Declined',
    'withdrawn' => 'Withdrawn',
  ];

  /**
   * The application this offer is for.
   */
  public function application(): ?Application {
    $application = $this->get('application')->entity;
    return $application instanceof Application ? $application : NULL;
  }

  /**
   * The status key.
   */
  public function status(): string {
    return (string) $this->get('status')->value;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['application'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Application'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_job_application');
    $fields['position'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Position'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 120);
    $fields['start_date'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Start date'))
      ->setSetting('max_length', 10);
    $fields['pay'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Pay'))
      ->setSetting('max_length', 255);
    $fields['hours'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Working hours'))
      ->setSetting('max_length', 255);
    $fields['probation'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Probation'))
      ->setSetting('max_length', 120);
    $fields['notice'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Notice period'))
      ->setSetting('max_length', 120);
    $fields['respond_by'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Reply by'))
      ->setSetting('max_length', 10);
    $fields['extra_terms'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Other terms'));
    $fields['letter'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Letter text'))
      ->setDescription(t('The exact text, fixed when the offer is sent.'));
    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setRequired(TRUE)
      ->setDefaultValue('draft')
      ->setSetting('allowed_values', self::STATUSES);
    $fields['token'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Link key'))
      ->setSetting('max_length', 64);
    $fields['sent_at'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Sent'));
    $fields['responded_at'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Replied'));
    $fields['response_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Name typed on reply'))
      ->setSetting('max_length', 120);
    $fields['response_ip'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Reply from address'))
      ->setSetting('max_length', 45);
    $fields['created_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Prepared by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
