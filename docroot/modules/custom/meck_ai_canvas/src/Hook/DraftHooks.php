<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\meck_ai_canvas\Placeholders;
use Drupal\node\NodeInterface;

/**
 * Keeps an AI draft with missing facts from going live.
 */
final class DraftHooks {

  #[Hook('entity_type_alter')]
  public function constraint(array &$entity_types): void {
    if (isset($entity_types['node'])) {
      $entity_types['node']->addConstraint('MeckAiNoPlaceholders');
    }
  }

  /**
   * Quick publish buttons save without checking the page first, so a draft
   * with missing facts goes back to being a draft.
   */
  #[Hook('node_presave')]
  public function presave(NodeInterface $node): void {
    $problem = Placeholders::problem($node);
    if ($problem === NULL) {
      return;
    }
    $node->setUnpublished();
    if ($node->hasField('moderation_state')) {
      $node->set('moderation_state', 'draft');
    }
    \Drupal::messenger()->addError($problem);
  }

  #[Hook('node_update')]
  public function published(NodeInterface $node): void {
    if ($node->isPublished() && $node->isDefaultRevision()) {
      \Drupal::keyValue(Placeholders::DRAFTS)->delete((string) $node->id());
    }
  }

  #[Hook('node_delete')]
  public function deleted(NodeInterface $node): void {
    \Drupal::keyValue(Placeholders::DRAFTS)->delete((string) $node->id());
  }

}
