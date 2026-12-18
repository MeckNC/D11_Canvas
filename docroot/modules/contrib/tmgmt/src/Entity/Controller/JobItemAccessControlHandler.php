<?php

namespace Drupal\tmgmt\Entity\Controller;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Access\AccessResult;

/**
 * Access control handler for the job item entity.
 *
 * @see \Drupal\tmgmt\Entity\Job.
 */
class JobItemAccessControlHandler extends JobAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    if (!$job = $entity->getJob()) {
      // Access result for a job item missing a job should always be neutral.
      return AccessResult::neutral();
    }

    if ($operation === 'delete') {
      return AccessResult::allowedIf($entity->isInactive())
        ->andIf(AccessResult::allowedIfHasPermissions($account, [
          'administer tmgmt',
          'delete translation jobs',
        ], 'OR'));
    }
    elseif ($operation == 'abort') {
      return AccessResult::allowedIf($entity->isActive() || $entity->isNeedsReview())
        ->andIf(AccessResult::allowedIfHasPermissions($account, [
          'administer tmgmt',
          'submit translation jobs',
        ], 'OR'));
    }

    return $job->access($operation, $account, TRUE);
  }

}
