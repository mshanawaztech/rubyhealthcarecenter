<?php

declare(strict_types=1);

namespace Drupal\ruby_payroll\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * How one staff member is paid.
 *
 * A fixed monthly salary, plus for some doctors a share of the fees from
 * their visits above a monthly target. Staff without a login (a ward boy)
 * can still have a profile.
 */
#[ContentEntityType(
  id: 'ruby_pay_profile',
  label: new TranslatableMarkup('Pay profile'),
  label_collection: new TranslatableMarkup('Pay profiles'),
  base_table: 'ruby_pay_profile',
  admin_permission: 'manage payroll',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'name',
  ],
)]
final class PayProfile extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Whether the profile was removed (it can be restored).
   */
  public function isRemoved(): bool {
    return (bool) $this->get('removed')->value;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 100);
    $fields['job_title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Job title'))
      ->setSetting('max_length', 60);
    $fields['account'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Portal login'))
      ->setDescription(t('For attendance, leave and (doctors) visits. Empty for staff without a login.'))
      ->setSetting('target_type', 'user');
    $fields['employee_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Zoho Payroll employee ID'))
      ->setSetting('max_length', 40);
    $fields['monthly_salary'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Fixed monthly salary'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDefaultValue(0);
    $fields['share_target'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Monthly fee target'))
      ->setDescription(t('Fees from their visits above this amount earn the share.'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDefaultValue(0);
    $fields['share_percent'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Share above the target (%)'))
      ->setDescription(t('0 for no share.'))
      ->setSetting('precision', 5)
      ->setSetting('scale', 2)
      ->setDefaultValue(0);
    $fields['active'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('On the pay sheet'))
      ->setDefaultValue(TRUE);
    $fields['removed'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Removed'))
      ->setDescription(t('Removed profiles are kept so they can be restored.'));
    $fields['removed_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Removed by'))
      ->setSetting('target_type', 'user');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(t('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(t('Changed'));
    return $fields;
  }

}
