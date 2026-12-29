<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks;

use Drupal\content_moderation\ModerationInformationInterface;
use Drupal\content_moderation\StateTransitionValidationInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\meck_ai_core\Gate;
use Drupal\node\NodeInterface;
use Psr\Log\LoggerInterface;

/**
 * No page goes live before both checks have passed.
 *
 * Every way to publish ends in a save, and the save asks this. A page that may
 * not go live is kept as "Ready to publish", so no work is lost, and the live
 * version stays as it is.
 */
class PublishGate {

  public const READY = 'ready_to_publish';

  /**
   * Command line work (imports, upgrades) is not stopped.
   */
  public bool $enforce = PHP_SAPI !== 'cli';

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModerationInformationInterface $moderation,
    private readonly StateTransitionValidationInterface $transitions,
    private readonly Store $store,
    private readonly Gate $gate,
    private readonly AccountProxyInterface $currentUser,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Fingerprints of the pages that Canvas may save in this request, by ID.
   *
   * Kept here and not on the page: Canvas checks a copy of a page that has
   * translations, and saves another object.
   */
  private array $cleared = [];

  /**
   * Remembers what was let through, or not, right before Canvas saves it.
   */
  public function clear(NodeInterface $node, bool $allowed): void {
    unset($this->cleared[(int) $node->id()]);
    if ($allowed) {
      $this->cleared[(int) $node->id()] = Fingerprint::of($node);
    }
  }

  /**
   * Whether Canvas is saving a page that has just been let through.
   */
  public function isCleared(NodeInterface $node): bool {
    return !$node->isNew() && isset($this->cleared[(int) $node->id()]);
  }

  /**
   * Whether the checks are on. "Stop all AI" does not turn them off.
   */
  public function on(): bool {
    return !empty(($this->configFactory->get('meck_ai_core.settings')->get('enabled') ?? [])[Editor::AGENT]);
  }

  /**
   * Whether this kind of page has the "Ready to publish" step.
   */
  public function applies(NodeInterface $node): bool {
    return $this->on() && $node->hasField('moderation_state') && (bool) $this->moderation->getWorkflowForEntity($node)?->getTypePlugin()->hasState(self::READY);
  }

  public function state(NodeInterface $node): string {
    return $node->hasField('moderation_state') ? (string) $node->get('moderation_state')->value : '';
  }

  public function stateLabel(NodeInterface $node): string {
    $type = $this->moderation->getWorkflowForEntity($node)?->getTypePlugin();
    $state = $this->state($node);
    return $type && $type->hasState($state) ? (string) $type->getState($state)->label() : '';
  }

  /**
   * Whether saving puts this version in public.
   */
  public function goesLive(NodeInterface $node): bool {
    $type = $this->moderation->getWorkflowForEntity($node)?->getTypePlugin();
    $state = $this->state($node);
    return $type && $type->hasState($state) && $type->getState($state)->isPublishedState();
  }

  /**
   * Whether "Publish" in Canvas asks for this page to go live.
   *
   * That is what the button says, also when the page is a draft and nobody
   * chose another state in Page data. For someone who may not publish, it
   * saves the page in the state it has.
   */
  public function publishesInCanvas(NodeInterface $node): bool {
    if (\Drupal::routeMatch()->getRouteName() !== 'canvas.api.auto-save.post' || $node->isNew() || !$this->applies($node) || $this->goesLive($node)) {
      return FALSE;
    }
    $saved = $this->entityTypeManager->getStorage('node')->loadUnchanged($node->id());
    return $saved instanceof NodeInterface && in_array($this->state($node), ['draft', self::READY], TRUE)
      && $this->state($node) === $this->state($saved->getUntranslated()) && $this->mayPublish($saved);
  }

  /**
   * Gives the version that Canvas saves the approval of what it checked.
   *
   * Canvas brings components up to date between its check and the save. The
   * words are the same, but the fingerprint can be another one.
   */
  public function keepApproval(NodeInterface $node): void {
    $checked = $this->cleared[(int) $node->id()] ?? '';
    $now = $checked === '' ? '' : Fingerprint::of($node);
    if ($checked === $now) {
      return;
    }
    $approval = $this->store->approval((int) $node->id(), $checked);
    if (Store::passed($approval) && !Store::passed($this->store->approval((int) $node->id(), $now))) {
      $this->store->approve((int) $node->id(), $now, $approval);
    }
  }

  /**
   * Publishes the changes that are open in Canvas, as Canvas itself does.
   */
  public function publishCopy(NodeInterface $copy): void {
    $copy = $copy->getUntranslated();
    $copy->enforceIsNew(FALSE);
    $copy->setNewRevision(TRUE);
    $copy->set('moderation_state', 'published');
    $copy->setRevisionLogMessage('Published after both publishing checks passed.');
    $copy->setRevisionUserId((int) $this->currentUser->id());
    $copy->setRevisionCreationTime(\Drupal::time()->getRequestTime());
    $copy->setChangedTime(\Drupal::time()->getRequestTime());
    $copy->save();
  }

  /**
   * Whether this content may be live: approved, or live already.
   */
  public function allowed(NodeInterface $node): bool {
    if (!$this->applies($node)) {
      return TRUE;
    }
    $fingerprint = Fingerprint::of($node);
    if ($node->isNew()) {
      return FALSE;
    }
    if (Store::passed($this->store->approval((int) $node->id(), $fingerprint))) {
      return TRUE;
    }
    return $this->isLive($node);
  }

  /**
   * Whether this is what visitors see now, with no change waiting.
   */
  public function isLive(NodeInterface $node): bool {
    $live = $node->isNew() ? NULL : $this->entityTypeManager->getStorage('node')->loadUnchanged($node->id());
    return $live instanceof NodeInterface && $live->getUntranslated()->isPublished() && Fingerprint::of($live) === Fingerprint::of($node);
  }

  /**
   * Before a save: keeps a page that has not passed from going live.
   *
   * @return bool
   *   TRUE when it was held back.
   */
  public function hold(NodeInterface $node): bool {
    $cleared = $this->isCleared($node);
    unset($this->cleared[(int) $node->id()]);
    // Links that moved are corrected on live pages by "Fix and publish" in
    // PDF Check: only addresses change there, and a person starts it.
    if (!$this->enforce || $node->isSyncing() || !empty($node->meckAiSkipCheck)) {
      return FALSE;
    }
    $main = $node->getUntranslated();
    if (!$this->applies($main) || (!$this->goesLive($node) && !$this->goesLive($main)) || $cleared || $this->allowed($main)) {
      return FALSE;
    }
    foreach ([$main, $node] as $translation) {
      $translation->setUnpublished();
      $translation->set('moderation_state', self::READY);
    }
    return TRUE;
  }

  /**
   * Whether a person may publish this version by the workflow.
   */
  public function mayPublish(NodeInterface $node): bool {
    foreach ($this->transitions->getValidTransitions($node, $this->currentUser) as $transition) {
      if ($transition->to()->id() === 'published') {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Whether a person may ask for the checks by the workflow.
   */
  public function maySubmit(NodeInterface $node): bool {
    foreach ($this->transitions->getValidTransitions($node, $this->currentUser) as $transition) {
      if ($transition->to()->id() === self::READY) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Lets one version through without passing. Always with a reason.
   */
  public function override(NodeInterface $node, string $reason): void {
    $nid = (int) $node->id();
    $fingerprint = Fingerprint::of($node);
    $empty = ['pass' => FALSE, 'problems' => [], 'advice' => []];
    $approval = $this->store->approval($nid, $fingerprint) ?? ['accessibility' => $empty, 'editorial' => $empty, 'uid' => (int) $this->currentUser->id()];
    $this->store->approve($nid, $fingerprint, ['override' => [
      'uid' => (int) $this->currentUser->id(), 'time' => \Drupal::time()->getCurrentTime(), 'reason' => $reason,
    ]] + $approval);
    $this->gate->record(Editor::AGENT, 'override', 'let through', [
      'entity_type' => 'node', 'entity_id' => $nid, 'revision_id' => $node->getRevisionId(), 'detail' => 'Reason: ' . $reason,
    ]);
    $this->logger->warning('@user let "@title" (node @nid) through without passing the publishing checks. Reason: @reason', [
      '@user' => $this->currentUser->getDisplayName(), '@title' => $node->label(), '@nid' => $nid, '@reason' => $reason,
    ]);
  }

  /**
   * Moves the newest version to a state, as the person who asked.
   */
  public function move(NodeInterface $node, string $state, string $log): NodeInterface {
    $storage = $this->entityTypeManager->getStorage('node');
    $revision = $storage->createRevision($node, $node->isDefaultRevision());
    $revision->set('moderation_state', $state);
    $revision->setRevisionLogMessage($log);
    $revision->setRevisionUserId((int) $this->currentUser->id());
    $revision->setRevisionCreationTime(\Drupal::time()->getRequestTime());
    $revision->save();
    return $revision;
  }

}
