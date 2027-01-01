<?php

declare(strict_types=1);

namespace Drupal\ruby_alerts\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A notice shown at the top of every public page.
 */
#[ContentEntityType(
  id: 'ruby_alert',
  label: new TranslatableMarkup('Website alert'),
  label_collection: new TranslatableMarkup('Website alerts'),
  base_table: 'ruby_alert',
  admin_permission: 'manage website alerts',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'message',
  ],
)]
final class Alert extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Levels: how the alert looks, and whether visitors can close it.
   */
  public const LEVELS = [
    'info' => 'Information (visitors can close it)',
    'warning' => 'Important (visitors can close it)',
    'urgent' => 'Urgent (always shown)',
  ];

  /**
   * The other languages of the public site.
   */
  public const LANGUAGES = ['te', 'hi', 'ur'];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['message'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Message in English'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 300);
    foreach (self::LANGUAGES as $langcode) {
      $fields['message_' . $langcode] = BaseFieldDefinition::create('string')
        ->setLabel(t('Message (@langcode)', ['@langcode' => $langcode]))
        ->setSetting('max_length', 300);
    }
    $fields['level'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Level'))
      ->setRequired(TRUE)
      ->setDefaultValue('info')
      ->setSetting('allowed_values', self::LEVELS);
    $fields['link'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Link'))
      ->setDescription(t('Optional: a page on this site, such as /contact, or a full https:// address.'))
      ->setSetting('max_length', 255);
    $fields['starts'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Show from'))
      ->setDescription(t('Y-m-d; empty shows it at once.'))
      ->setSetting('max_length', 10);
    $fields['ends'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Show until'))
      ->setDescription(t('Y-m-d, last day shown; empty keeps it up.'))
      ->setSetting('max_length', 10);
    $fields['active'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('On'))
      ->setDefaultValue(TRUE);
    $fields['removed'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Removed'));
    $fields['changed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Changed by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

  /**
   * The message in a language, or English when that one is empty.
   */
  public function messageIn(string $langcode): string {
    $key = 'message_' . $langcode;
    $text = $this->hasField($key) ? trim((string) $this->get($key)->value) : '';
    return $text !== '' ? $text : (string) $this->get('message')->value;
  }

  /**
   * Whether the alert shows on a day (Y-m-d).
   */
  public function showsOn(string $day): bool {
    $starts = (string) $this->get('starts')->value;
    $ends = (string) $this->get('ends')->value;
    return $this->get('active')->value
      && !$this->get('removed')->value
      && ($starts === '' || $starts <= $day)
      && ($ends === '' || $ends >= $day);
  }

}
