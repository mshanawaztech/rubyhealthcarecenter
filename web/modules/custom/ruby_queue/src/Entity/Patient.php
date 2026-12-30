<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ruby_queue\Access\QueueEntityAccessControlHandler;

/**
 * A clinic patient: the minimum needed to identify and call them.
 *
 * Deliberately no address, ID numbers or clinical notes here (DPDP data
 * minimisation). Clinical details belong to visits and, later, records.
 */
#[ContentEntityType(
  id: 'ruby_patient',
  label: new TranslatableMarkup('Patient'),
  label_collection: new TranslatableMarkup('Patients'),
  handlers: [
    'access' => QueueEntityAccessControlHandler::class,
  ],
  base_table: 'ruby_patient',
  admin_permission: 'administer ruby queue',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'first_name',
  ],
)]
final class Patient extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return trim($this->get('first_name')->value . ' ' . $this->get('last_name')->value);
  }

  /**
   * First name plus surname initial, the only form shown on public screens.
   */
  public function displayName(): string {
    $last = (string) $this->get('last_name')->value;
    return trim($this->get('first_name')->value . ($last !== '' ? ' ' . mb_substr($last, 0, 1) . '.' : ''));
  }

  /**
   * The mobile number with all but the last four digits masked.
   */
  public function maskedMobile(): string {
    $digits = (string) $this->get('mobile')->value;
    return strlen($digits) > 4 ? str_repeat('•', strlen($digits) - 4) . substr($digits, -4) : $digits;
  }

  /**
   * Keeps the 10-digit Indian mobile number, dropping +91, spaces and dashes.
   */
  public static function normaliseMobile(string $input): string {
    $digits = preg_replace('/\D+/', '', $input) ?? '';
    if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
      $digits = substr($digits, -10);
    }
    return $digits;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['first_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('First name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 60);
    $fields['last_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Surname'))
      ->setSetting('max_length', 60);
    $fields['mobile'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Mobile number'))
      ->setDescription(t('10 digits, no country code.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 10);
    $fields['birth_year'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Year of birth'))
      ->setDescription(t('Stored instead of a full date of birth; enough to show the age.'))
      ->setSetting('unsigned', TRUE);
    $fields['sex'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Sex'))
      ->setSetting('allowed_values', ['f' => 'Female', 'm' => 'Male', 'o' => 'Other']);
    $fields['email'] = BaseFieldDefinition::create('email')
      ->setLabel(t('Email'))
      ->setDescription(t('Optional. Used only to send links to the patient, never medical details.'));
    $fields['privacy_consent'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Privacy notice accepted'))
      ->setDescription(t('When the patient was shown the privacy notice and agreed to their details being kept for their care.'));
    $fields['created_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Registered by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Registered'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
