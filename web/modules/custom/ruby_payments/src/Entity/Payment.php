<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ruby_queue\Access\QueueEntityAccessControlHandler;

/**
 * One online payment attempt through a gateway's hosted page.
 *
 * Card and bank details never reach the clinic: only the amount, the
 * gateway's reference and the outcome are kept.
 */
#[ContentEntityType(
  id: 'ruby_payment',
  label: new TranslatableMarkup('Payment'),
  label_collection: new TranslatableMarkup('Payments'),
  handlers: [
    'access' => QueueEntityAccessControlHandler::class,
  ],
  base_table: 'ruby_payment',
  admin_permission: 'administer payments',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'ref',
  ],
)]
final class Payment extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Payment statuses.
   */
  public const STATUSES = [
    'created' => 'Started',
    'pending' => 'Waiting for the gateway',
    'paid' => 'Paid',
    'failed' => 'Failed or expired',
    'refunded' => 'Refunded',
    'partially_refunded' => 'Partly refunded',
  ];

  /**
   * The status key.
   */
  public function status(): string {
    return (string) $this->get('status')->value;
  }

  /**
   * The amount in rupees.
   */
  public function amount(): float {
    return (float) $this->get('amount')->value;
  }

  /**
   * The amount in paise, as gateways expect.
   */
  public function paise(): int {
    return (int) round($this->amount() * 100);
  }

  /**
   * Whether the payment went through (even if later refunded).
   */
  public function wasPaid(): bool {
    return in_array($this->status(), ['paid', 'refunded', 'partially_refunded'], TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['ref'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Our reference'))
      ->setDescription(t('Sent to the gateway as the order or link id.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 40);
    $fields['token'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Patient link key'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 64);
    $fields['booking'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Booking'))
      ->setSetting('target_type', 'ruby_booking');
    $fields['visit'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Visit'))
      ->setSetting('target_type', 'ruby_visit');
    $fields['purpose'] = BaseFieldDefinition::create('string')
      ->setLabel(t('For'))
      ->setSetting('max_length', 120);
    $fields['payer_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Payer'))
      ->setSetting('max_length', 120);
    $fields['payer_mobile'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Mobile'))
      ->setSetting('max_length', 10);
    $fields['payer_email'] = BaseFieldDefinition::create('email')
      ->setLabel(t('Email'));
    $fields['amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Amount (₹)'))
      ->setRequired(TRUE)
      ->setSetting('precision', 10)->setSetting('scale', 2);
    $fields['gateway'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Gateway'))
      ->setSetting('max_length', 20);
    $fields['mode'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Mode'))
      ->setDescription(t('test or live.'))
      ->setSetting('max_length', 8);
    $fields['gateway_ref'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Gateway link or order id'))
      ->setSetting('max_length', 64);
    $fields['gateway_payment'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Gateway payment or transaction id'))
      ->setSetting('max_length', 64);
    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setRequired(TRUE)
      ->setDefaultValue('created')
      ->setSetting('allowed_values', self::STATUSES);
    $fields['receipt'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Receipt number'))
      ->setSetting('max_length', 24);
    $fields['paid_at'] = BaseFieldDefinition::create('timestamp')->setLabel(t('Paid at'));
    $fields['refunded'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Refunded (₹)'))
      ->setSetting('precision', 10)->setSetting('scale', 2);
    $fields['history'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('History'))
      ->setDescription(t('Dated steps: started, confirmed, refunds. No card or bank details.'));
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Started'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
