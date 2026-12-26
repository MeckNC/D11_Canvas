<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\content_moderation\Plugin\Action\ModerationOptOutUnpublish;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;

/**
 * "Unpublish content" that also works for pages in the workflow (0.38.0).
 *
 * Core skips them. An English row takes the page down in every language; a
 * translation's row takes down that language.
 */
final class UnpublishAction extends ModerationOptOutUnpublish {

  public function access($entity, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    if ($entity instanceof NodeInterface && $this->moderationInfo->isModeratedEntity($entity)) {
      // A page that is already down needs nothing: not an error.
      $unpublisher = \Drupal::service('meck_canvas.unpublisher');
      $account ??= \Drupal::currentUser();
      $result = AccessResult::allowedIf($unpublisher->allowed($entity, $account) || (!$unpublisher->live($entity) && $entity->access('update', $account)));
      return $return_as_object ? $result : $result->isAllowed();
    }
    return parent::access($entity, $account, $return_as_object);
  }

  public function execute($entity = NULL): void {
    if ($entity instanceof NodeInterface && $this->moderationInfo->isModeratedEntity($entity)) {
      \Drupal::service('meck_canvas.unpublisher')->unpublish($entity);
      return;
    }
    parent::execute($entity);
  }

}
