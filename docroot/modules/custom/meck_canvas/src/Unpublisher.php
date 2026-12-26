<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\DestructableInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;

/**
 * Takes a page down in every language (0.38.0).
 *
 * In the workflow, "Draft" on a published page starts a new draft and leaves
 * the published page live, and each language has its own state. Unpublishing
 * moves the page to the workflow's state that is live but not published
 * (Archived), language by language. Nothing is deleted: publishing the page
 * again restores it.
 */
final class Unpublisher implements DestructableInterface {

  /**
   * Pages whose source language was taken down in this request.
   *
   * @var array<int, true>
   */
  private array $pending = [];

  private bool $working = FALSE;

  public function __construct(private readonly EntityTypeManagerInterface $entityTypeManager) {}

  /**
   * The languages of a page that visitors can see: code => name.
   *
   * @return array<string, string>
   */
  public function live(NodeInterface $node): array {
    $page = $this->entityTypeManager->getStorage('node')->load($node->id());
    $out = [];
    foreach ($page instanceof NodeInterface ? $page->getTranslationLanguages() : [] as $code => $language) {
      if ($page->getTranslation($code)->isPublished()) {
        $out[$code] = (string) $language->getName();
      }
    }
    return $out;
  }

  /**
   * Whether the person may take the page down, and there is something to.
   */
  public function allowed(NodeInterface $node, AccountInterface $account): bool {
    if (!$this->live($node) || !$node->access('update', $account)) {
      return FALSE;
    }
    $workflow = $this->workflow($node);
    if (!$workflow) {
      return TRUE;
    }
    $state = $this->state($node);
    if ($state === NULL) {
      return FALSE;
    }
    foreach ($workflow->getTypePlugin()->getTransitionsForState('published') as $transition) {
      if ($transition->to()->id() === $state && $account->hasPermission('use ' . $workflow->id() . ' transition ' . $transition->id())) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Takes a page down: all languages, or only the given translation.
   *
   * @return string[]
   *   The names of the languages taken down.
   */
  public function unpublish(NodeInterface $node, string $log = 'Unpublished.'): array {
    $storage = $this->entityTypeManager->getStorage('node');
    $nid = (int) $node->id();
    $storage->resetCache([$nid]);
    $live = $this->live($node);
    if (!$node->isDefaultTranslation()) {
      $live = array_intersect_key($live, [$node->language()->getId() => TRUE]);
    }
    $state = $this->state($node);
    if ($this->workflow($node) && $state === NULL) {
      return [];
    }
    $this->working = TRUE;
    try {
      foreach (array_keys($live) as $code) {
        // The newest version in this language, so a draft someone started
        // is not lost behind the page that is taken down.
        $vid = $storage->getLatestTranslationAffectedRevisionId($nid, $code);
        $latest = $vid ? $storage->loadRevision($vid) : $storage->load($nid);
        $latest = $latest->hasTranslation($code) ? $latest->getTranslation($code) : $storage->load($nid)->getTranslation($code);
        $revision = $storage->createRevision($latest, TRUE);
        $revision->setUnpublished();
        if ($state !== NULL) {
          $revision->set('moderation_state', $state);
        }
        $revision->setRevisionLogMessage($log);
        $revision->setRevisionUserId((int) \Drupal::currentUser()->id());
        $revision->setRevisionCreationTime(\Drupal::time()->getRequestTime());
        $revision->save();
        $storage->resetCache([$nid]);
      }
    }
    finally {
      $this->working = FALSE;
    }
    unset($this->pending[$nid]);
    return array_values($live);
  }

  /**
   * After a save: when the source language came down, so do the others.
   */
  public function follow(NodeInterface $node): void {
    if (!$this->working && !$node->isSyncing() && $node->isDefaultTranslation() && $node->isDefaultRevision()
      && !$node->isPublished() && $node->getOriginal()?->isPublished() && count($node->getTranslationLanguages()) > 1) {
      $this->pending[(int) $node->id()] = TRUE;
    }
  }

  /**
   * Takes down the translations once the save that caused it is complete.
   */
  public function destruct(): void {
    $nids = array_keys($this->pending);
    $this->pending = [];
    foreach ($nids as $nid) {
      $this->entityTypeManager->getStorage('node')->resetCache([$nid]);
      $node = $this->entityTypeManager->getStorage('node')->load($nid);
      if ($node instanceof NodeInterface && !$node->getUntranslated()->isPublished()) {
        $this->unpublish($node->getUntranslated(), 'Unpublished with the page it is a translation of.');
      }
    }
  }

  private function workflow(NodeInterface $node): ?object {
    return \Drupal::hasService('content_moderation.moderation_information')
      ? \Drupal::service('content_moderation.moderation_information')->getWorkflowForEntity($node)
      : NULL;
  }

  /**
   * The workflow's state for a page that was taken down (Archived).
   */
  private function state(NodeInterface $node): ?string {
    foreach ($this->workflow($node)?->getTypePlugin()->getStates() ?? [] as $id => $state) {
      if (!$state->isPublishedState() && $state->isDefaultRevisionState()) {
        return (string) $id;
      }
    }
    return NULL;
  }

}
