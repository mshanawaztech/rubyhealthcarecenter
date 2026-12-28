<?php

declare(strict_types=1);

namespace Drupal\ruby_clinic\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\ruby_clinic\Entity\Consultation;

/**
 * Clinical records: doctors write, doctors and nurses read, nobody deletes.
 *
 * A finished consultation can no longer be updated; corrections go through
 * ClinicalRecords::addCorrection(), which only appends.
 */
final class ConsultationAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    return match ($operation) {
      'view' => AccessResult::allowedIfHasPermission($account, 'view clinical records'),
      'update' => AccessResult::allowedIf($entity instanceof Consultation && !$entity->isFinal())
        ->andIf(AccessResult::allowedIfHasPermission($account, 'record consultations'))
        ->addCacheableDependency($entity),
      default => AccessResult::forbidden('Clinical records are never deleted.'),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::allowedIfHasPermission($account, 'record consultations');
  }

}
