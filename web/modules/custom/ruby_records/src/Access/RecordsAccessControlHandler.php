<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Access to orders, reports, partners, requests and the access log.
 *
 * Orders and reports are clinical: doctors and nurses only. Partners are
 * managed by administrators; the access log by those who may read it.
 */
final class RecordsAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    return match ($entity->getEntityTypeId()) {
      'ruby_partner' => AccessResult::allowedIfHasPermission($account, 'manage partners'),
      'ruby_records_log' => AccessResult::allowedIfHasPermission($account, 'view records access log'),
      'ruby_data_request' => $operation === 'view'
        ? AccessResult::allowedIfHasPermissions($account, ['record data requests', 'handle data requests'], 'OR')
        : AccessResult::allowedIfHasPermission($account, 'handle data requests'),
      'ruby_family_link' => AccessResult::allowedIfHasPermission($account, 'access reception desk'),
      default => $operation === 'view'
        ? AccessResult::allowedIfHasPermission($account, 'view clinical records')
        : AccessResult::forbidden('Records change only through the records screens.'),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::allowedIfHasPermissions($account, ['order tests', 'upload reports', 'manage partners'], 'OR');
  }

}
