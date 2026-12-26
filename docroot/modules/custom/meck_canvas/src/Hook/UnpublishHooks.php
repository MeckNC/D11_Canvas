<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Hook;

use Drupal\content_moderation\Plugin\Action\ModerationOptOutUnpublish;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Url;
use Drupal\meck_canvas\UnpublishAction;
use Drupal\node\NodeInterface;

/**
 * Taking pages down (0.38.0): see Unpublisher.
 */
final class UnpublishHooks {

  #[Hook('node_update')]
  public function update(EntityInterface $node): void {
    if ($node instanceof NodeInterface) {
      \Drupal::service('meck_canvas.unpublisher')->follow($node);
    }
  }

  #[Hook('entity_operation')]
  public function operation(EntityInterface $entity): array {
    if (!$entity instanceof NodeInterface || $entity->isNew()) {
      return [];
    }
    $url = Url::fromRoute('meck_canvas.unpublish', ['node' => $entity->id()]);
    return $url->access() ? ['meck_unpublish' => ['title' => t('Unpublish'), 'url' => $url, 'weight' => 50]] : [];
  }

  #[Hook('action_info_alter')]
  public function actions(array &$definitions): void {
    if (is_a($definitions['entity:unpublish_action:node']['class'] ?? '', ModerationOptOutUnpublish::class, TRUE)) {
      $definitions['entity:unpublish_action:node']['class'] = UnpublishAction::class;
    }
  }

  /**
   * Says beside "Change to" what Draft does to a page that is live.
   */
  #[Hook('form_node_form_alter')]
  public function form(array &$form, FormStateInterface $form_state): void {
    $node = $form_state->getFormObject()->getEntity();
    if (!$node instanceof NodeInterface || $node->isNew() || !isset($form['moderation_state']['widget'][0]['state'])) {
      return;
    }
    $url = Url::fromRoute('meck_canvas.unpublish', ['node' => $node->id()]);
    if ($url->access()) {
      $form['moderation_state']['widget'][0]['state']['#description'] = t('This page is live. Saving as Draft keeps the live page up while you work. To take it down, <a href=":url">unpublish it</a>.', [':url' => $url->toString()]);
    }
  }

}
