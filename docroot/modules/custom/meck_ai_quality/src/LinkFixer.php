<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\layout_builder\Section;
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

  /**
   * TRUE while a draft that already existed is saved again.
   */
  public static bool $quiet = FALSE;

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
    [$out['fields'], $out['count']] = self::replaceAll($draft, $replacements);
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
    $out['note'] = sprintf('Draft revision %d saved (%d change(s) in %s). The published page is unchanged until a person publishes.', $out['revision_id'], $out['count'], implode(', ', $out['fields']));
    $this->gate->record('A10', 'content.draft', 'saved draft', $context + ['revision_id' => $out['revision_id'], 'detail' => $lines]);
    return $out;
  }

  /**
   * Replaces links and publishes at once, because a person asked for it (Mike,
   * Dec. 28, 2026: many links, without opening each page). No agent calls this.
   *
   * Only the links change. An unpublished draft of the page stays a draft on
   * top of the published version, with the same links corrected.
   *
   * @param array<string, string> $replacements
   *   href as written on the page => replacement URL.
   *
   * @return array{applied: bool, note: string, count: int, draft: bool}
   */
  public function fixAndPublish(NodeInterface $node, array $replacements, AccountInterface $account): array {
    $out = ['applied' => FALSE, 'note' => '', 'count' => 0, 'draft' => FALSE];
    $storage = $this->entityTypeManager->getStorage('node');
    $node = $storage->loadUnchanged($node->id());
    if (!$node || !$node->isPublished()) {
      $out['note'] = 'Not changed: the page is not published.';
      return $out;
    }
    if (!$node->access('update', $account) || !$this->mayPublish($node, $account)) {
      $out['note'] = 'Not changed: you may not publish this page.';
      return $out;
    }
    $latest = (int) $storage->getLatestRevisionId($node->id());
    $pending = $latest !== (int) $node->getRevisionId() ? $storage->loadRevision($latest) : NULL;
    $live = $storage->createRevision($node, TRUE);
    foreach ($live->getTranslationLanguages() as $langcode => $language) {
      $out['count'] += self::replaceAll($live->getTranslation($langcode), $replacements)[1];
    }
    if (!$out['count']) {
      $out['note'] = 'Not changed: the link is not in this page\'s own content (it may come from a menu, a block or a template).';
      return $out;
    }
    $lines = [];
    foreach ($replacements as $old => $new) {
      $lines[] = "$old → $new";
    }
    $time = \Drupal::time()->getRequestTime();
    $live->setRevisionLogMessage('Links corrected: ' . implode('; ', $lines));
    $live->setRevisionCreationTime($time);
    $live->setRevisionUserId((int) $account->id());
    $live->meckAiSkipCheck = TRUE;
    // Every language is corrected here, so none is translated again.
    $live->meckLinksOnly = TRUE;
    $live->save();
    $out['applied'] = TRUE;
    $out['note'] = 'Published with the right link.';
    if ($pending) {
      $draft = $storage->createRevision($pending, FALSE);
      foreach ($draft->getTranslationLanguages() as $langcode => $language) {
        self::replaceAll($draft->getTranslation($langcode), $replacements);
      }
      $draft->setRevisionLogMessage(trim($pending->getRevisionLogMessage() . ' (Links corrected.)'));
      $draft->setRevisionCreationTime($time);
      $draft->meckAiSkipCheck = TRUE;
      // The draft is not new, so nobody gets an email about it.
      self::$quiet = TRUE;
      try {
        $draft->save();
      }
      finally {
        self::$quiet = FALSE;
      }
      $out['draft'] = TRUE;
    }
    return $out;
  }

  private function mayPublish(NodeInterface $node, AccountInterface $account): bool {
    if (!$node->hasField('moderation_state') || !\Drupal::hasService('content_moderation.state_transition_validation')) {
      return TRUE;
    }
    $workflow = \Drupal::service('content_moderation.moderation_information')->getWorkflowForEntity($node);
    if (!$workflow) {
      return TRUE;
    }
    $state = $workflow->getTypePlugin()->getState($node->get('moderation_state')->value);
    return \Drupal::service('content_moderation.state_transition_validation')->isTransitionValid($workflow, $state, $state, $account, $node);
  }

  /**
   * Replaces links in every field of one translation. Does not save.
   *
   * @return array{0: string[], 1: int}
   *   The fields that changed and how many links.
   */
  private static function replaceAll(NodeInterface $node, array $replacements): array {
    $fields = [];
    $count = 0;
    foreach ($node->getFieldDefinitions() as $name => $definition) {
      if ($definition->isComputed() || $definition->isReadOnly() || in_array($name, ['moderation_state', 'revision_log', 'path'], TRUE) || $node->get($name)->isEmpty()) {
        continue;
      }
      $values = $node->get($name)->getValue();
      $changed = 0;
      foreach ($replacements as $old => $new) {
        foreach ($values as &$item) {
          foreach ($item as $prop => &$value) {
            if ($value instanceof Section) {
              // Layout Builder: the settings of its blocks.
              [$section, $n] = self::replaceInArray($value->toArray(), $old, $new);
              if ($n) {
                $value = Section::fromArray($section);
                $changed += $n;
              }
            }
            elseif (is_array($value) && $value) {
              // Canvas can give a component's inputs as an array.
              [$value, $n] = self::replaceInArray($value, $old, $new);
              $changed += $n;
            }
            elseif (is_string($value) && $value !== '') {
              [$value, $n] = self::replaceIn($definition->getType(), (string) $prop, $value, $old, $new);
              $changed += $n;
            }
          }
          unset($value);
        }
        unset($item);
      }
      if ($changed) {
        $node->get($name)->setValue($values);
        $fields[] = $name;
        $count += $changed;
      }
    }
    return [$fields, $count];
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
      // JSON (Canvas inputs), read as data: quotes, slashes and tags may be
      // escaped in more than one way. Objects stay objects.
      $data = json_decode($value);
      if (is_object($data) || is_array($data)) {
        $n = self::walk($data, $old, $new);
        return $n ? [json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), $n] : [$value, 0];
      }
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

  /**
   * Replaces one URL in every string of decoded JSON.
   */
  private static function walk(mixed &$data, string $old, string $new): int {
    $n = 0;
    if (is_string($data)) {
      if ($data === $old) {
        $data = $new;
        return 1;
      }
      [$data, $n] = self::replaceIn('text_long', 'value', $data, $old, $new);
      return $n;
    }
    if (is_object($data) || is_array($data)) {
      foreach ($data as &$item) {
        $n += self::walk($item, $old, $new);
      }
    }
    return $n;
  }

}
