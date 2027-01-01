<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A fixed-price health check-up package.
 */
#[ContentEntityType(
  id: 'ruby_package',
  label: new TranslatableMarkup('Check-up package'),
  label_collection: new TranslatableMarkup('Check-up packages'),
  base_table: 'ruby_package',
  admin_permission: 'manage check-up packages',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'label',
  ],
)]
final class Package extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 80);
    $fields['summary'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Who it is for'))
      ->setSetting('max_length', 200);
    $fields['includes'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('What is included'))
      ->setDescription(t('One item per line.'));
    $fields['price'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Price'))
      ->setRequired(TRUE)
      ->setSetting('precision', 10)
      ->setSetting('scale', 2);
    $fields['weight'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Order'))
      ->setDefaultValue(0);
    $fields['active'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Shown to patients'))
      ->setDefaultValue(TRUE);
    $fields['removed'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Removed'));
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
