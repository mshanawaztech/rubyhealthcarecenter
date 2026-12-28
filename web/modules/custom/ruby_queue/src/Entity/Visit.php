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
 * One patient's place in one day's OPD queue.
 */
#[ContentEntityType(
  id: 'ruby_visit',
  label: new TranslatableMarkup('Visit'),
  label_collection: new TranslatableMarkup('Visits'),
  handlers: [
    'access' => QueueEntityAccessControlHandler::class,
  ],
  base_table: 'ruby_visit',
  admin_permission: 'administer ruby queue',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'token',
  ],
)]
final class Visit extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Queue statuses, in the order a visit normally moves through them.
   */
  public const STATUSES = [
    'booked' => 'Booked',
    'arrived' => 'Arrived',
    'waiting' => 'Waiting',
    'called' => 'Called',
    'with_doctor' => 'With doctor',
    'completed' => 'Completed',
    'no_show' => 'No-show',
    'cancelled' => 'Cancelled',
  ];

  /**
   * Allowed status changes. Anything else is refused and not logged.
   */
  public const TRANSITIONS = [
    'booked' => ['arrived', 'no_show', 'cancelled'],
    'arrived' => ['waiting', 'called', 'cancelled'],
    'waiting' => ['called', 'no_show', 'cancelled'],
    'called' => ['with_doctor', 'waiting', 'no_show'],
    'with_doctor' => ['completed', 'waiting'],
    'completed' => [],
    'no_show' => ['arrived'],
    'cancelled' => [],
  ];

  /**
   * Statuses that still count as "in the queue" today.
   */
  public const ACTIVE = ['booked', 'arrived', 'waiting', 'called', 'with_doctor'];

  /**
   * The patient on this visit.
   */
  public function patient(): ?Patient {
    $patient = $this->get('patient')->entity;
    return $patient instanceof Patient ? $patient : NULL;
  }

  /**
   * The current status machine name.
   */
  public function status(): string {
    return (string) $this->get('status')->value;
  }

  /**
   * Whether the visit may move to the given status.
   */
  public function canMoveTo(string $status): bool {
    return in_array($status, self::TRANSITIONS[$this->status()] ?? [], TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['patient'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Patient'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'ruby_patient');
    $fields['visit_date'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Clinic day'))
      ->setDescription(t('Y-m-d in the clinic time zone.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 10);
    $fields['token_number'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Token number'))
      ->setRequired(TRUE)
      ->setSetting('unsigned', TRUE);
    $fields['token'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Token'))
      ->setSetting('max_length', 12);
    $fields['shift'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Shift'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', ['morning' => 'Morning OPD', 'evening' => 'Evening OPD']);
    $fields['visit_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Visit type'))
      ->setSetting('allowed_values', [
        'general' => 'General medicine',
        'pediatric' => 'Pediatric consultation',
        'chronic' => 'Diabetes or BP follow-up',
        'checkup' => 'Health check-up',
        'procedure' => 'Minor procedure',
        'follow_up' => 'Follow-up',
      ]);
    $fields['source'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Came through'))
      ->setSetting('allowed_values', ['walk_in' => 'Walk-in', 'phone' => 'Phone', 'online' => 'Online booking']);
    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setRequired(TRUE)
      ->setDefaultValue('arrived')
      ->setSetting('allowed_values', self::STATUSES);
    $fields['squeeze_in'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Squeeze-in'))
      ->setDescription(t('Added after the hourly pool was full.'))
      ->setDefaultValue(FALSE);

    // Vitals at check-in.
    $fields['bp_systolic'] = BaseFieldDefinition::create('integer')->setLabel(t('BP systolic (mmHg)'));
    $fields['bp_diastolic'] = BaseFieldDefinition::create('integer')->setLabel(t('BP diastolic (mmHg)'));
    $fields['pulse'] = BaseFieldDefinition::create('integer')->setLabel(t('Pulse (/min)'));
    $fields['temperature_c'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Temperature (°C)'))
      ->setSetting('precision', 4)->setSetting('scale', 1);
    $fields['weight_kg'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Weight (kg)'))
      ->setSetting('precision', 5)->setSetting('scale', 1);
    $fields['spo2'] = BaseFieldDefinition::create('integer')->setLabel(t('SpO₂ (%)'));
    $fields['vitals_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Vitals recorded by'))
      ->setSetting('target_type', 'user');

    // Desk payment.
    $fields['fee'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Fee (₹)'))
      ->setSetting('precision', 10)->setSetting('scale', 2);
    $fields['payment_method'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Paid by'))
      ->setSetting('allowed_values', [
        'cash' => 'Cash',
        'upi' => 'UPI at desk',
        'card' => 'Card at desk',
        'online' => 'Online',
        'free' => 'Free (camp / waived)',
      ]);
    $fields['payment_ref'] = BaseFieldDefinition::create('string')
      ->setLabel(t('UPI / card reference'))
      ->setSetting('max_length', 64);
    $fields['paid_at'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Paid at'));
    $fields['paid_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Payment recorded by'))
      ->setSetting('target_type', 'user');

    // Doctor desk.
    $fields['consultation_started'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Consultation started'));
    $fields['consultation_completed'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Consultation completed'));
    $fields['doctor_notes'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Private consultation notes'));
    $fields['prescription'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Prescription'));
    $fields['follow_up_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Follow-up date'))
      ->setSetting('datetime_type', 'date');
    $fields['treated_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Seen by'))
      ->setSetting('target_type', 'user');

    $fields['created_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Added by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Added'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
