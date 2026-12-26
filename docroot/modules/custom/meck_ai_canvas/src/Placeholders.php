<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas;

use Drupal\node\NodeInterface;

/**
 * Drafts from A03 and the facts still missing from them.
 */
final class Placeholders {

  /**
   * Pages drafted by A03 and not published yet: node ID => time (key-value).
   */
  public const DRAFTS = 'meck_ai_canvas_drafts';

  public static function isDraft(NodeInterface $node): bool {
    return !$node->isNew() && \Drupal::keyValue(self::DRAFTS)->has((string) $node->id());
  }

  /**
   * Placeholders in the title or any text of a page.
   *
   * @return string[]
   */
  public static function in(NodeInterface $node): array {
    $found = [];
    $values = $node->toArray();
    // A Canvas component's name in the Layers panel is copied from its first
    // words and is not page text.
    foreach ($values as $field => $items) {
      foreach (is_array($items) ? $items : [] as $delta => $item) {
        if (is_array($item) && isset($item['component_id'])) {
          unset($values[$field][$delta]['label']);
        }
      }
    }
    array_walk_recursive($values, static function (mixed $value) use (&$found): void {
      if (is_string($value) && str_contains($value, '[Add ')) {
        preg_match_all(Facts::PLACEHOLDER, $value, $m);
        array_push($found, ...$m[0]);
      }
    });
    return $found;
  }

  /**
   * Whether saving would put the page (or this version) in public.
   */
  public static function goingLive(NodeInterface $node): bool {
    if ($node->hasField('moderation_state') && \Drupal::hasService('content_moderation.moderation_information')) {
      $workflow = \Drupal::service('content_moderation.moderation_information')->getWorkflowForEntity($node);
      $state = (string) $node->get('moderation_state')->value;
      if ($workflow && $state !== '' && $workflow->getTypePlugin()->hasState($state)) {
        return $workflow->getTypePlugin()->getState($state)->isPublishedState();
      }
    }
    return $node->isPublished();
  }

  /**
   * The message for a page that is not ready, or NULL.
   */
  public static function problem(NodeInterface $node): ?string {
    $found = self::isDraft($node) && self::goingLive($node) ? self::in($node) : [];
    return $found ? (string) t('Fill in the missing facts before publishing: @list', ['@list' => implode(', ', array_unique($found))]) : NULL;
  }

}
