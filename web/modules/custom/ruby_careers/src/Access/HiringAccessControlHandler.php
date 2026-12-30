<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Hiring records are for managers only; open job posts can be viewed.
 */
final class HiringAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if ($operation === 'view' && $entity->getEntityTypeId() === 'ruby_job' && $entity->get('status')->value === 'open') {
      return AccessResult::allowed()->addCacheableDependency($entity);
    }
    return AccessResult::allowedIfHasPermission($account, 'manage hiring')->addCacheableDependency($entity);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::allowedIfHasPermission($account, 'manage hiring');
  }

}
