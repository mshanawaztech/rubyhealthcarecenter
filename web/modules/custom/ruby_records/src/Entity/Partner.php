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
 * A lab, X-ray centre or pharmacy the patient can choose to share with.
 *
 * The directory is neutral: sorted by distance only, with no paid ranking,
 * no default partner, and no referral fees.
 */
#[ContentEntityType(
  id: 'ruby_partner',
  label: new TranslatableMarkup('Partner'),
  label_collection: new TranslatableMarkup('Partners'),
  handlers: [
    'access' => RecordsAccessControlHandler::class,
  ],
  base_table: 'ruby_partner',
  admin_permission: 'manage partners',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'name',
  ],
)]
final class Partner extends ContentEntityBase {

  /**
   * Kinds of partner.
   */
  public const KINDS = [
    'lab' => 'Laboratory',
    'xray' => 'X-ray and imaging centre',
    'pharmacy' => 'Pharmacy',
  ];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 120);
    $fields['kind'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Kind'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::KINDS);
    $fields['address'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Address'))
      ->setSetting('max_length', 255);
    $fields['phone'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Phone'))
      ->setSetting('max_length', 20);
    $fields['email'] = BaseFieldDefinition::create('email')
      ->setLabel(t('Email for order links'));
    $fields['distance_km'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Distance from the clinic (km)'))
      ->setSetting('precision', 5)->setSetting('scale', 1);
    $fields['active'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Active'))
      ->setDefaultValue(TRUE);
    return $fields;
  }

}
