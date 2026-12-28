<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\meck_ai_core\Gate;
use Drupal\node\NodeInterface;

/**
 * Saves an evidence-backed link replacement as a draft revision (A10, A2).
 *
 * Dec. 19, 2026 (Mike): A10 makes the update and a person publishes. So the change goes into a new draft revision through
 * the editorial workflow; the published page does not change. It is not
 * applied when the page already has an unpublished draft (someone is
 * working on it) or has no draft workflow; the finding says so.
 */
final class LinkFixer {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Gate $gate,
  ) {}

  /**
   * Replaces links on a node in a new draft revision.
   *
   * @param array<string, string> $replacements
   *   href as written on the page => replacement URL.
   *
   * @return array{applied: bool, note: string, revision_id: int, fields: string[], count: int}
   */
  public function fix(NodeInterface $node, array $replacements): array {
    $out = ['applied' => FALSE, 'note' => '', 'revision_id' => 0, 'fields' => [], 'count' => 0];
    $context = ['entity_type' => 'node', 'entity_id' => $node->id(), 'revision_id' => $node->getRevisionId()];
    [$ok, $reason] = $this->gate->check('A10', 'content.draft', $context);
    if (!$ok) {
      $out['note'] = "Not changed: $reason.";
      return $out;
    }
    if (!$node->hasField('moderation_state')) {
      $out['note'] = 'Not changed: this content type has no draft workflow, so a fix would go live at once.';
      return $out;
    }
    $storage = $this->entityTypeManager->getStorage('node');
    $latest = (int) $storage->getLatestRevisionId($node->id());
    if ($latest !== (int) $node->getRevisionId()) {
      $out['note'] = 'Not changed: the page already has an unpublished draft (revision ' . $latest . '); fix it there.';
      return $out;
    }
    /** @var \Drupal\node\NodeInterface $draft */
    $draft = $storage->createRevision($node, TRUE);
    foreach ($replacements as $old => $new) {
      foreach ($draft->getFieldDefinitions() as $name => $definition) {
        if ($definition->isComputed() || $definition->isReadOnly() || in_array($name, ['moderation_state', 'revision_log', 'path'], TRUE)) {
          continue;
        }
        $type = $definition->getType();
        $field = $draft->get($name);
        if ($field->isEmpty()) {
          continue;
        }
        $values = $field->getValue();
        $changed = 0;
        foreach ($values as &$item) {
          foreach ($item as $prop => &$value) {
            if (is_array($value) && $value) {
              // Canvas can give a component's inputs as an array.
              [$value, $n] = self::replaceInArray($value, $old, $new);
              $changed += $n;
              continue;
            }
            if (!is_string($value) || $value === '' || (!str_contains($value, $old) && !str_contains($value, str_replace('/', '\\/', $old)) && !str_contains($value, htmlspecialchars($old, ENT_QUOTES)))) {
              continue;
            }
            [$value, $n] = self::replaceIn($type, $prop, $value, $old, $new);
            $changed += $n;
          }
          unset($value);
        }
        unset($item);
        if ($changed) {
          $field->setValue($values);
          $out['fields'][] = $name;
          $out['count'] += $changed;
        }
      }
    }
    if (!$out['count']) {
      $out['note'] = 'Not changed: the link is not in this page\'s own content (it may come from a menu, a block or a template).';
      return $out;
    }
    $lines = [];
    foreach ($replacements as $old => $new) {
      $lines[] = "$old → $new";
    }
    $draft->set('moderation_state', 'draft');
    $draft->setRevisionLogMessage('A10 link fix (County AI, evidence-backed; needs review and publishing): ' . implode('; ', $lines));
    $draft->setRevisionCreationTime(\Drupal::time()->getRequestTime());
    $draft->setRevisionTranslationAffected(TRUE);
    $draft->meckAiSkipCheck = TRUE;
    $draft->save();
    $out['applied'] = TRUE;
    $out['revision_id'] = (int) $draft->getRevisionId();
    $out['fields'] = array_values(array_unique($out['fields']));
    $out['note'] = sprintf('Draft revision %d saved (%d change(s) in %s). The published page is unchanged until a person publishes.', $out['revision_id'], $out['count'], implode(', ', $out['fields']));
    $this->gate->record('A10', 'content.draft', 'saved draft', $context + ['revision_id' => $out['revision_id'], 'detail' => $lines]);
    return $out;
  }

  /**
   * Replaces one URL in unpacked Canvas inputs, at any depth.
   *
   * @return array{0: array, 1: int}
   */
  public static function replaceInArray(array $value, string $old, string $new): array {
    $n = 0;
    array_walk_recursive($value, static function (&$v) use ($old, $new, &$n): void {
      if ($v === $old) {
        $v = $new;
        $n++;
      }
      elseif (is_string($v) && $v !== '') {
        [$v, $c] = self::replaceIn('text_long', 'value', $v, $old, $new);
        $n += $c;
      }
    });
    return [$value, $n];
  }

  /**
   * Replaces one URL in one field property value.
   *
   * Text: only inside href="..." attributes. Link fields: the whole uri.
   * Canvas trees (JSON inputs): exact JSON string values.
   *
   * @return array{0: string, 1: int}
   *   The new value and how many replacements were made.
   */
  public static function replaceIn(string $type, string $prop, string $value, string $old, string $new): array {
    if ($type === 'link' && $prop === 'uri') {
      foreach ([$old, 'internal:' . $old, 'base:' . ltrim($old, '/')] as $form) {
        if ($value === $form) {
          return [str_starts_with($new, '/') ? 'internal:' . $new : $new, 1];
        }
      }
      return [$value, 0];
    }
    if (str_starts_with(ltrim($value), '{') || str_starts_with(ltrim($value), '[')) {
      // JSON (Canvas inputs): the URL as a JSON string, with / escaped or not.
      $n = 0;
      foreach ([json_encode($old), json_encode($old, JSON_UNESCAPED_SLASHES)] as $j) {
        $value = str_replace($j, json_encode($new, JSON_UNESCAPED_SLASHES), $value, $c);
        $n += $c;
        // Also inside HTML stored in a JSON string: href=\"OLD\".
        $inner = substr($j, 1, -1);
        $value = str_replace('href=\\"' . $inner . '\\"', 'href=\\"' . substr(json_encode($new, JSON_UNESCAPED_SLASHES), 1, -1) . '\\"', $value, $c);
        $n += $c;
      }
      return [$value, $n];
    }
    $n = 0;
    foreach (['"', "'"] as $q) {
      foreach ([$old, htmlspecialchars($old, ENT_QUOTES)] as $form) {
        $value = str_replace('href=' . $q . $form . $q, 'href=' . $q . htmlspecialchars($new, ENT_QUOTES) . $q, $value, $c);
        $n += $c;
      }
    }
    return [$value, $n];
  }

}
