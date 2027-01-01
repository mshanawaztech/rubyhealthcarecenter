<?php

declare(strict_types=1);

namespace Drupal\ruby_booking\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ruby_queue\Access\QueueEntityAccessControlHandler;

/**
 * An online booking for a clinic day and shift.
 *
 * Holds only what is needed to find and call the patient: no reason for the
 * visit, no symptoms. The patient record and the daily token are created at
 * check-in, when the booking joins the reception queue.
 */
#[ContentEntityType(
  id: 'ruby_booking',
  label: new TranslatableMarkup('Booking'),
  label_collection: new TranslatableMarkup('Bookings'),
  handlers: [
    'access' => QueueEntityAccessControlHandler::class,
  ],
  base_table: 'ruby_booking',
  admin_permission: 'administer ruby queue',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'ref',
  ],
)]
final class Booking extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Booking statuses.
   */
  public const STATUSES = [
    'booked' => 'Booked',
    'checked_in' => 'Checked in',
    'cancelled' => 'Cancelled',
    'no_show' => 'Did not come',
  ];

  /**
   * How a booking was made.
   */
  public const CHANNELS = [
    'online' => 'Online',
    'phone' => 'By phone',
  ];

  /**
   * Visit types patients can choose online.
   */
  public const VISIT_TYPES = [
    'general' => 'General medicine',
    'pediatric' => 'Child consultation',
    'chronic' => 'Diabetes or BP follow-up',
    'checkup' => 'Health check-up',
    'follow_up' => 'Follow-up visit',
  ];

  /**
   * The statuses in the page's language, same keys as STATUSES.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   *   Labels by key.
   */
  public static function statusLabels(): array {
    return [
      'booked' => new TranslatableMarkup('Booked'),
      'checked_in' => new TranslatableMarkup('Checked in'),
      'cancelled' => new TranslatableMarkup('Cancelled'),
      'no_show' => new TranslatableMarkup('Did not come'),
    ];
  }

  /**
   * The visit types in the page's language, same keys as VISIT_TYPES.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   *   Labels by key.
   */
  public static function visitTypeLabels(): array {
    return [
      'general' => new TranslatableMarkup('General medicine'),
      'pediatric' => new TranslatableMarkup('Child consultation'),
      'chronic' => new TranslatableMarkup('Diabetes or BP follow-up'),
      'checkup' => new TranslatableMarkup('Health check-up'),
      'follow_up' => new TranslatableMarkup('Follow-up visit'),
    ];
  }

  /**
   * Whether reception booked it for a caller.
   */
  public function isPhone(): bool {
    return $this->get('channel')->value === 'phone';
  }

  /**
   * The patient's full name.
   */
  public function fullName(): string {
    return trim($this->get('first_name')->value . ' ' . $this->get('last_name')->value);
  }

  /**
   * The booking status key.
   */
  public function status(): string {
    return (string) $this->get('status')->value;
  }

  /**
   * Whether the patient can still cancel or change it.
   */
  public function isOpen(): bool {
    return $this->status() === 'booked';
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['ref'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Booking reference'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 12);
    $fields['token'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Manage link key'))
      ->setDescription(t('The random part of the private link to view, change or cancel.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 64);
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
      ->setLabel(t('Email'));
    $fields['visit_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Visit type'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::VISIT_TYPES);
    $fields['booking_date'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Clinic day'))
      ->setDescription(t('Y-m-d in the clinic time zone.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 10);
    $fields['shift'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Shift'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', ['morning' => 'Morning OPD', 'evening' => 'Evening OPD']);
    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setRequired(TRUE)
      ->setDefaultValue('booked')
      ->setSetting('allowed_values', self::STATUSES);
    $fields['privacy_consent'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Agreed to the privacy notice'));
    $fields['visit'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Queue visit'))
      ->setDescription(t('Set at check-in.'))
      ->setSetting('target_type', 'ruby_visit');
    $fields['checked_in_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Checked in by'))
      ->setSetting('target_type', 'user');
    $fields['channel'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Booked'))
      ->setDefaultValue('online')
      ->setSetting('allowed_values', self::CHANNELS);
    $fields['booked_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Booked by staff'))
      ->setDescription(t('Set for phone bookings.'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Booked'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
