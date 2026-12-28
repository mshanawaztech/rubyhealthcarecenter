<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Staff-only access to patients, visits and the audit log.
 *
 * Patients never reach these records through Drupal's entity routes; staff
 * work through the reception screens. Log entries can't be edited or deleted
 * by anyone except site administrators, so the audit trail stays intact.
 */
final class QueueEntityAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if ($entity->getEntityTypeId() === 'ruby_visit_log') {
      return $operation === 'view'
        ? AccessResult::allowedIfHasPermission($account, 'view queue audit log')
        : AccessResult::allowedIfHasPermission($account, 'administer ruby queue');
    }
    if ($entity->getEntityTypeId() === 'ruby_visit') {
      return match ($operation) {
        'view', 'update' => AccessResult::allowedIfHasPermissions($account, [
          'access reception desk',
          'access doctor desk',
          'administer ruby queue',
        ], 'OR'),
        default => AccessResult::allowedIfHasPermission($account, 'administer ruby queue'),
      };
    }
    return match ($operation) {
      'view' => AccessResult::allowedIfHasPermissions($account, [
        'access reception desk',
        'administer ruby queue',
      ], 'OR'),
      'update' => AccessResult::allowedIfHasPermissions($account, [
        'access reception desk',
        'administer ruby queue',
      ], 'OR'),
      default => AccessResult::allowedIfHasPermission($account, 'administer ruby queue'),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::allowedIfHasPermissions($account, ['access reception desk', 'administer ruby queue'], 'OR');
  }

}
