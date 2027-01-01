<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks;

use Drupal\canvas\AutoSave\AutoSaveManager;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\Core\DestructableInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\meck_ai_core\Gate;
use Drupal\meck_ai_core\GateDeniedException;
use Drupal\meck_ai_core\Style;
use Drupal\meck_ai_quality\A11yChecker;
use Drupal\meck_ai_quality\LinkFixer;
use Drupal\meck_canvas\Controller\DraftController;
use Drupal\meck_canvas\Plugin\Validation\Constraint\PhotoAltConstraint;
use Drupal\node\NodeInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs the two publishing checks: fix, check, approve.
 *
 * It works on the version that is waiting to be published, never on the live
 * page. The work starts after the editor's page has been sent, so nobody waits
 * for a form. Cron picks up what was interrupted.
 */
class Runner implements DestructableInterface {

  public const QUEUE = 'meck_publish_checks';

  private array $pending = [];


  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Store $store,
    private readonly Rules $rules,
    private readonly Editor $editor,
    private readonly Photos $photos,
    private readonly Gate $gate,
    private readonly LockBackendInterface $lock,
    private readonly AccountProxyInterface $currentUser,
    private readonly LoggerInterface $logger,
    private readonly ?AutoSaveManager $autoSave = NULL,
  ) {}

  /**
   * Asks for the checks of a page, to run when this request is done.
   *
   * Changes that are open in Canvas are what the page will become, so they are
   * checked, whatever screen the checks are started from.
   */
  public function request(int $nid, bool $simplify = FALSE): void {
    $run = $this->store->run($nid);
    if (($run['status'] ?? '') === 'published') {
      $this->store->published($nid);
    }
    $this->store->setRun($nid, ['status' => Store::WAITING, 'canvas' => $this->workingCopy($nid) !== NULL, 'uid' => (int) $this->currentUser->id(), 'message' => '', 'tries' => 0, 'made' => 0, 'simplify' => $simplify, 'note' => '']);
    $this->pending[$nid] = TRUE;
    // In case the web server stops this request early.
    \Drupal::queue(self::QUEUE)->createItem(['nid' => $nid]);
  }

  /**
   * Starts a run that was asked for but did not start.
   */
  public function resume(int $nid): void {
    $run = $this->store->run($nid);
    if ($run && in_array($run['status'], [Store::WAITING, Store::RUNNING], TRUE)) {
      $this->pending[$nid] = TRUE;
    }
  }

  /**
   * Whether AI did not answer and the checks are tried again by themselves.
   */
  public function retries(int $nid): bool {
    $run = $this->store->run($nid);
    return $run && $run['status'] === Store::DONE && $run['message'] === 'retry';
  }

  /**
   * Tries again when it is time, for anyone who looks at the page.
   *
   * Cron does it too, but not every site runs cron often. Each try waits twice
   * as long as the one before.
   */
  public function retry(int $nid): void {
    $run = $this->retries($nid) ? $this->store->run($nid) : NULL;
    if ($run && \Drupal::time()->getCurrentTime() - $run['time'] >= 60 * 2 ** max(0, $run['tries'] - 1)) {
      $this->store->setRun($nid, ['status' => Store::WAITING, 'message' => '']);
      $this->pending[$nid] = TRUE;
    }
  }

  /**
   * Submits a page, with the changes that are open in Canvas.
   *
   * @return array|null
   *   What is still missing, nothing when it was submitted, or NULL when the
   *   person may not submit it now.
   */
  public function submit(int $nid, string $log = 'Submitted.'): ?array {
    $gate = $this->publishGate();
    $saved = $this->subject($nid, FALSE);
    if (!$saved || !$gate->applies($saved) || !$gate->maySubmit($saved) || $this->store->busy($nid)) {
      return NULL;
    }
    $copy = $this->workingCopy($nid);
    if (!$copy) {
      $gate->move($saved, $gate->submitState($saved), $log);
      return [];
    }
    $needs = $this->blockers($copy);
    if (!$needs) {
      $gate->saveCopy($copy, $gate->submitState($saved), $log);
      $this->closeCopy($saved);
    }
    return $needs;
  }

  /**
   * {@inheritdoc}
   */
  public function destruct(): void {
    foreach (array_keys($this->pending) as $nid) {
      unset($this->pending[$nid]);
      $this->process($nid);
    }
  }

  /**
   * Runs the checks that a page is waiting for.
   */
  public function process(int $nid): void {
    $run = $this->store->run($nid);
    if (!$run || !in_array($run['status'], [Store::WAITING, Store::RUNNING], TRUE)) {
      return;
    }
    if (!$this->lock->acquire("meck_publish_checks:$nid", Store::STALE)) {
      return;
    }
    if (function_exists('set_time_limit')) {
      @set_time_limit(Store::STALE);
    }
    ignore_user_abort(TRUE);
    $quiet = LinkFixer::$quiet;
    LinkFixer::$quiet = TRUE;
    try {
      $copy = $this->workingCopy($nid);
      $saved = $this->subject($nid, FALSE);
      // The editor opened the page that was just submitted. Nothing was changed
      // there, so the submitted version is the one that counts.
      if ($copy && $saved && $this->publishGate()->isSubmitted($saved) && Fingerprint::of($copy) === Fingerprint::of($saved)) {
        $this->closeCopy($saved);
        $copy = NULL;
      }
      $canvas = $copy !== NULL;
      if (!empty($run['simplify'])) {
        $this->simplify($nid, $canvas, (int) $run['uid']);
      }
      $this->store->setRun($nid, ['status' => Store::RUNNING, 'canvas' => $canvas, 'message' => '', 'tries' => $run['tries'] + 1]);
      $again = $this->work($nid, $canvas, TRUE, (int) $run['uid']);
      if ($canvas) {
        $this->markReady($nid, (int) $run['uid']);
      }
      else {
        $this->settle($nid, (int) $run['uid']);
      }
      $this->store->setRun($nid, ['status' => Store::DONE, 'message' => '']);
      if ($again && $run['tries'] < 5) {
        $this->store->setRun($nid, ['status' => Store::DONE, 'message' => 'retry']);
        \Drupal::queue(self::QUEUE)->createItem(['nid' => $nid, 'again' => TRUE]);
      }
    }
    catch (\Throwable $e) {
      $this->store->setRun($nid, ['status' => Store::FAILED, 'message' => mb_strimwidth($e->getMessage(), 0, 200, '…')]);
      $this->logger->error('The publishing checks of node @nid stopped: @m in @f line @l', ['@nid' => $nid, '@m' => $e->getMessage(), '@f' => basename($e->getFile()), '@l' => $e->getLine()]);
    }
    finally {
      LinkFixer::$quiet = $quiet;
      $this->lock->release("meck_publish_checks:$nid");
      $this->refreshList();
    }
  }

  private function publishGate(): PublishGate {
    return \Drupal::service('meck_publish_checks.gate');
  }

  /**
   * After the checks: "Ready to publish", or back to Draft with the list.
   *
   * A page stays Submitted when all that is missing is AI's answer: that is not
   * something that its writer can fix.
   */
  private function settle(int $nid, int $uid): void {
    $node = $this->subject($nid, FALSE);
    $gate = $this->publishGate();
    if (!$node || !$gate->isWaiting($node) || $gate->submitState($node) !== PublishGate::SUBMITTED) {
      return;
    }
    $approval = $this->store->approval($nid, Fingerprint::of($node));
    if (!$approval) {
      return;
    }
    $count = count($approval['accessibility']['problems']) + count($approval['editorial']['problems']) - (int) !empty($approval['editorial']['waiting']);
    $state = match (TRUE) {
      Store::passed($approval) => PublishGate::READY,
      // Nothing for the writer to fix.
      $count === 0 => PublishGate::SUBMITTED,
      default => 'draft',
    };
    if ($gate->state($node) === $state) {
      return;
    }
    $node->set('moderation_state', $state);
    $this->save($node, FALSE, $uid, 0, match ($state) {
      PublishGate::READY => 'Both publishing checks passed.' . (Store::skipped($approval) ? ' ' . Store::SKIPPED : ''),
      'draft' => $count === 1 ? 'Publishing checks: back to draft, 1 thing to fix.' : "Publishing checks: back to draft, $count things to fix.",
      default => 'Publishing checks: waiting for AI.',
    });
  }

  /**
   * After checks in Canvas: a version that passed is saved as "Ready to publish".
   *
   * Every screen then shows the same state, and any webmaster can publish it.
   */
  private function markReady(int $nid, int $uid): void {
    $gate = $this->publishGate();
    $copy = $this->workingCopy($nid);
    $saved = $this->subject($nid, FALSE);
    if (!$copy || !$saved || !$gate->applies($saved) || $gate->submitState($saved) !== PublishGate::SUBMITTED || $gate->isLive($copy)
      || !Store::passed($approval = $this->store->approval($nid, Fingerprint::of($copy)))
      || ($gate->state($saved) === PublishGate::READY && Fingerprint::of($copy) === Fingerprint::of($saved))) {
      return;
    }
    $now = \Drupal::time()->getCurrentTime();
    $copy->enforceIsNew(FALSE);
    $copy->setNewRevision(TRUE);
    $copy->set('moderation_state', PublishGate::READY);
    $copy->setRevisionLogMessage('Both publishing checks passed in Canvas.' . (Store::skipped($approval) ? ' ' . Store::SKIPPED : ''));
    $copy->setRevisionUserId($uid);
    $copy->setRevisionCreationTime($now);
    $copy->setChangedTime($now);
    $copy->meckPublishChecks = TRUE;
    $copy->save();
    // Nothing is waiting in Canvas any more: this is the version to publish.
    $this->closeCopy($copy);
    // Saving can bring components up to date: the same words, another
    // fingerprint.
    $now = $this->subject($nid, FALSE);
    if ($now && !Store::passed($this->store->approval($nid, Fingerprint::of($now)))) {
      $this->store->approve($nid, Fingerprint::of($now), $approval);
    }
  }

  /**
   * After "Save draft" in Canvas: the page's state is about the new draft.
   *
   * A page that was ready to publish and was changed is a draft again, until
   * the new version has passed.
   */
  public function draftSaved(int $nid): void {
    $gate = $this->publishGate();
    $saved = $this->subject($nid, FALSE);
    if (!$gate->enforce || !$saved || $this->store->busy($nid) || !$gate->applies($saved) || $gate->submitState($saved) !== PublishGate::SUBMITTED) {
      return;
    }
    $copy = $this->workingCopy($nid);
    if (!$copy) {
      return;
    }
    if (Store::passed($this->store->approval($nid, Fingerprint::of($copy)))) {
      $this->markReady($nid, (int) $this->currentUser->id());
    }
    elseif ($gate->state($saved) === PublishGate::READY && Fingerprint::of($copy) !== Fingerprint::of($saved)) {
      $gate->move($saved, 'draft', 'Changed in Canvas. The new version has to be checked.');
    }
  }

  /**
   * Makes hard sentences easier to read, when a person asks for it.
   */
  private function simplify(int $nid, bool $canvas, int $uid): void {
    $this->store->setRun($nid, ['simplify' => FALSE]);
    $node = $this->subject($nid, $canvas);
    if (!$node || Style::isOfficial($node)) {
      return;
    }
    try {
      $made = $this->editor->simplify(Texts::of($node), $this->store->declined($nid), ['entity_type' => 'node', 'entity_id' => $nid, 'revision_id' => $node->getRevisionId()]);
    }
    catch (\Exception $e) {
      $this->store->setRun($nid, ['note' => 'The text was not simplified: ' . self::reason($e)]);
      return;
    }
    $changed = [];
    foreach ($made['texts'] as $key => $text) {
      if (Texts::set($node, $key, $text)) {
        $changed[$key] = TRUE;
      }
    }
    $fixes = array_filter($made['fixes'], static fn(array $f): bool => isset($changed[$f['key']]));
    if (!$fixes) {
      $this->store->setRun($nid, ['note' => 'AI found nothing that it could safely make easier to read. You can publish the page as it is, or edit it.']);
      return;
    }
    $this->save($node, $canvas, $uid, count($fixes));
    $all = $this->store->fixes($nid);
    foreach ($fixes as $f) {
      $all[bin2hex(random_bytes(5))] = $f + ['time' => \Drupal::time()->getCurrentTime()];
    }
    $this->store->setFixes($nid, $all);
    $this->store->setRun($nid, ['made' => count($fixes), 'note' => count($fixes) === 1 ? 'AI made 1 sentence or paragraph easier to read.' : 'AI made ' . count($fixes) . ' sentences or paragraphs easier to read.']);
  }

  /**
   * The version that is checked: Canvas's working copy or the newest saved one.
   */
  public function subject(int $nid, bool $canvas): ?NodeInterface {
    $storage = $this->entityTypeManager->getStorage('node');
    if ($canvas) {
      $node = $this->workingCopy($nid);
      if ($node) {
        return $node;
      }
    }
    $vid = $storage->getLatestRevisionId($nid);
    $storage->resetCache([$nid]);
    $node = $vid ? $storage->loadRevision($vid) : NULL;
    return $node instanceof NodeInterface ? $node->getUntranslated() : NULL;
  }

  /**
   * What is open in Canvas and not published yet, or NULL.
   */
  public function workingCopy(int $nid): ?NodeInterface {
    $node = $this->autoSave ? $this->entityTypeManager->getStorage('node')->load($nid) : NULL;
    if (!$node instanceof NodeInterface) {
      return NULL;
    }
    $node = $node->getUntranslated();
    if ($this->autoSave->getAutoSaveEntity($node, TRUE)->isEmpty()) {
      return NULL;
    }
    $copy = $this->autoSave->getAutoSaveEntityForPreview($node)->entity;
    return $copy instanceof NodeInterface ? clone $copy->getUntranslated() : NULL;
  }

  /**
   * Whether what is open in Canvas reads differently from the saved version.
   *
   * Canvas makes a copy as soon as a page is opened, also without any change.
   */
  public function changedInCanvas(int $nid): bool {
    $copy = $this->workingCopy($nid);
    $saved = $copy ? $this->subject($nid, FALSE) : NULL;
    return $copy && (!$saved || Fingerprint::of($copy) !== Fingerprint::of($saved));
  }

  /**
   * The version that will go live next, and that the checks are about.
   *
   * Every screen that shows an approval asks this, so they all agree.
   */
  public function current(int $nid): ?NodeInterface {
    return $this->workingCopy($nid) ?? $this->subject($nid, FALSE);
  }

  /**
   * Opens the newest saved draft of a live page in Canvas.
   *
   * Canvas itself starts from the live version, and would hide a draft that
   * was saved in the edit form. The draft becomes the changes that are open.
   *
   * @return bool
   *   TRUE when a draft was opened.
   */
  public function openDraft(int $nid): bool {
    $storage = $this->entityTypeManager->getStorage('node');
    $live = $this->autoSave && $this->workingCopy($nid) === NULL ? $storage->loadUnchanged($nid) : NULL;
    if (!$live instanceof NodeInterface || !$live->isPublished()) {
      return FALSE;
    }
    $draft = $this->subject($nid, FALSE);
    if (!$draft || $draft->isDefaultRevision() || $draft->isPublished() || $draft->getRevisionId() <= $live->getRevisionId()
      || ($draft->hasField('moderation_state') && $draft->get('moderation_state')->value === 'archived')
      || Fingerprint::of($draft) === Fingerprint::of($live)) {
      return FALSE;
    }
    $draft = clone $draft;
    // "Publish" in Canvas replaces the live version.
    $draft->set('moderation_state', $live->getUntranslated()->get('moderation_state')->value);
    $draft->setChangedTime(max((int) $draft->getChangedTime(), (int) $live->getUntranslated()->getChangedTime()));
    $this->autoSave->saveEntity($draft);
    if (class_exists(DraftController::class)) {
      \Drupal::classResolver(DraftController::class)->save($live);
    }
    return TRUE;
  }

  /**
   * Makes Canvas ask again which pages have changes.
   */
  public function refreshList(): void {
    if ($this->autoSave) {
      \Drupal::service('cache_tags.invalidator')->resetChecksums();
      \Drupal::service('cache_tags.invalidator')->invalidateTags([AutoSaveManager::CACHE_TAG]);
    }
  }

  /**
   * What keeps Canvas from publishing, apart from the two checks.
   *
   * Such as a required setting that is empty. Canvas only says so after
   * "Publish", so it is listed with the checks.
   *
   * @return array<int, array{what: string, how: string}>
   */
  public function blockers(NodeInterface $copy): array {
    $copy = clone $copy->getUntranslated();
    $copy->enforceIsNew(FALSE);
    $violations = $copy->validate();
    if ($this->autoSave) {
      $violations->addAll($this->autoSave->getEntityFormViolations($copy));
    }
    $out = [];
    $names = $this->blockNames($copy);
    foreach ($violations as $violation) {
      $path = (string) $violation->getPropertyPath();
      // The photo's alt text is part of the accessibility check, and the state
      // is set when the page is published.
      if (str_starts_with($path, 'moderation_state') || $violation->getConstraint() instanceof PhotoAltConstraint) {
        continue;
      }
      $message = Rules::plain((string) $violation->getMessage());
      // "Summary field is required.", as everywhere else: "Summary is required."
      $message = (string) preg_replace('/ field is required\.$/', ' is required.', $message);
      [$name, $where] = explode('.', $path) + ['', ''];
      $items = $name !== '' && $copy->hasField($name) ? $copy->get($name) : NULL;
      $item = $items && is_numeric($where) ? $items->get((int) $where) : NULL;
      if ($item instanceof ComponentTreeItem) {
        $block = $names[$item->getUuid()] ?? (string) $item->getComponentId();
        $out[] = ['what' => "$block: $message", 'how' => 'Open the settings of this block in Canvas and correct it.'];
      }
      else {
        $label = $items ? (string) $items->getFieldDefinition()->getLabel() : '';
        // Drupal's own words for an empty field say nothing to an editor.
        if ($label !== '' && preg_match('/^This value should not be (null|blank)\.$/', $message)) {
          $message = "$label is required.";
        }
        $out[] = ['what' => $label !== '' && !str_contains($message, $label) ? "$label: $message" : $message, 'how' => $items ? 'Correct it under Page data in Canvas.' : ''];
      }
    }
    return array_values(array_combine(array_column($out, 'what'), $out));
  }

  /**
   * What to call each block, so that two of the same type can be told apart.
   *
   * @return array<string, string>
   *   By UUID: the block's name and, when the page has more than one of that
   *   type, its own words or else its position ("Image, 2 of 3").
   */
  private function blockNames(NodeInterface $node): array {
    $types = [];
    foreach ($node->getFieldDefinitions() as $field => $definition) {
      if ($definition->getType() !== ComponentTreeItem::PLUGIN_ID) {
        continue;
      }
      foreach ($node->get($field) as $item) {
        if ($item instanceof ComponentTreeItem) {
          $types[(string) ($item->getComponent()?->label() ?? $item->getComponentId())][(string) $item->getUuid()] = self::ownWords($item);
        }
      }
    }
    $names = [];
    foreach ($types as $type => $blocks) {
      $n = 0;
      foreach ($blocks as $uuid => $words) {
        $n++;
        $place = $n . ' of ' . count($blocks);
        $names[$uuid] = match (TRUE) {
          count($blocks) === 1 => $type,
          $words === '' => "$type, $place",
          default => "$type, $place (\"$words\")",
        };
      }
    }
    return $names;
  }

  /**
   * The start of a block's own text, or ''.
   */
  private static function ownWords(ComponentTreeItem $item): string {
    $inputs = $item->getInputs() ?? [];
    foreach (['caption', 'label', 'title', 'heading', 'text', 'body'] as $key) {
      $value = $inputs[$key] ?? '';
      while (is_array($value)) {
        $value = $value['value'] ?? '';
      }
      $words = trim(Rules::plain((string) $value));
      if ($words !== '') {
        return mb_strimwidth($words, 0, 40, '…');
      }
    }
    return '';
  }

  /**
   * Takes the open Canvas changes away, after they were published.
   */
  public function closeCopy(NodeInterface $node): void {
    foreach ($this->autoSave?->getTranslationGroupAutoSaves($node) ?? [] as $copy) {
      $this->autoSave->delete($copy);
    }
    if (class_exists(DraftController::class)) {
      \Drupal::classResolver(DraftController::class)->status($node);
    }
  }

  /**
   * After a save outside Canvas: takes it over in the open Canvas changes.
   *
   * Without this, Canvas would put the old values back when it publishes, and
   * would refuse to publish because the page is newer than its own copy.
   */
  public function carryOver(NodeInterface $saved): void {
    $nid = (int) $saved->id();
    $saved = $saved->getUntranslated();
    $before = $saved->getOriginal()?->getUntranslated();
    $copy = $before instanceof NodeInterface ? $this->workingCopy($nid) : NULL;
    if (!$copy) {
      return;
    }
    foreach ($saved->getFields(FALSE) as $name => $items) {
      if (in_array($name, Fingerprint::SKIP, TRUE)) {
        continue;
      }
      $new = serialize(Fingerprint::clean($items->getValue()));
      $old = serialize(Fingerprint::clean($before->get($name)->getValue()));
      if ($new === $old) {
        continue;
      }
      // Both sides changed the layout: that is for a person to settle, and
      // Canvas says so when it publishes.
      if (in_array($items->getFieldDefinition()->getType(), ['component_tree', 'layout_section'], TRUE)
        && !in_array(serialize(Fingerprint::clean($copy->get($name)->getValue())), [$new, $old], TRUE)) {
        return;
      }
      $copy->set($name, $items->getValue());
    }
    if ($saved->isDefaultRevision()) {
      $copy->set('moderation_state', $saved->get('moderation_state')->value);
      $copy->setChangedTime(max((int) $copy->getChangedTime(), (int) $saved->getChangedTime()));
    }
    $draft = class_exists(DraftController::class) ? \Drupal::classResolver(DraftController::class) : NULL;
    $kept = $draft && !json_decode((string) $draft->status($saved)->getContent(), TRUE)['unsaved'];
    // The same words: the tab that has the page open may go on.
    $open = $this->autoSave->getAutoSaveEntity($saved, TRUE);
    $same = $open->entity instanceof NodeInterface && Fingerprint::of($open->entity) === Fingerprint::of($copy);
    $this->autoSave->saveEntity($copy, $same ? $open->clientId : NULL);
    if ($kept) {
      $draft->save($saved);
    }
  }

  /**
   * Fixes, checks and approves.
   *
   * @return bool
   *   TRUE when the AI service was busy and a later try may pass.
   */
  private function work(int $nid, bool $canvas, bool $fix, int $uid): bool {
    $error = NULL;
    $notes = [];
    for ($round = 0; $round < 3; $round++) {
      $node = $this->subject($nid, $canvas);
      if (!$node) {
        return FALSE;
      }
      $from = $this->version($node, $canvas);
      $fixes = [];
      if ($fix && !Style::isRecord($node->bundle())) {
        [$fixes, $notes, $error] = $this->fix($node);
      }
      if (!$fixes) {
        break;
      }
      // Someone saved the page in the meantime: their version comes first.
      if ($from !== $this->version($this->subject($nid, $canvas), $canvas)) {
        if ($round === 2) {
          throw new \RuntimeException('The page is being edited. Check it again when that is done.');
        }
        continue;
      }
      $this->save($node, $canvas, $uid, count($fixes));
      $all = $this->store->fixes($nid);
      foreach ($fixes as $f) {
        $all[bin2hex(random_bytes(5))] = $f + ['time' => \Drupal::time()->getCurrentTime()];
      }
      $this->store->setFixes($nid, $all);
      $this->store->setRun($nid, ['made' => ($this->store->run($nid)['made'] ?? 0) + count($fixes)]);
      $node = $this->subject($nid, $canvas);
      break;
    }
    // The version that was checked is the saved draft: nothing to keep or undo.
    if ($canvas && class_exists(DraftController::class)) {
      \Drupal::classResolver(DraftController::class)->save($node);
    }
    $this->approve($node, $error, $notes, $uid, $canvas);
    return $error !== NULL && !$error instanceof GateDeniedException;
  }

  /**
   * Checks a version and keeps the result with its fingerprint.
   */
  private function approve(NodeInterface $node, ?\Throwable $error, array $notes, int $uid, bool $canvas = FALSE): void {
    $why = '';
    if (!Style::isOfficial($node) && str_starts_with($node->language()->getId(), 'en')) {
      foreach (Texts::of($node) as $row) {
        if ($this->store->reviewed($row['text'], $row['role']) === NULL) {
          $why = self::reason($error);
          break;
        }
      }
    }
    // With AI stopped the page does not wait for a review that will not come.
    // The people who publish it are told that nobody checked the spelling.
    $skipped = $why !== '' && $this->gate->stopped();
    if ($skipped) {
      $why = '';
      $notes[] = Store::SKIPPED;
    }
    $result = $this->rules->check($node, $why, $notes);
    $result['editorial']['waiting'] = $why !== '';
    $result['editorial']['skipped'] = $skipped;
    foreach ($canvas ? $this->blockers($node) : [] as $line) {
      $result['editorial']['problems'][] = $line;
      $result['editorial']['pass'] = FALSE;
    }
    $this->store->approve((int) $node->id(), Fingerprint::of($node), $result + ['uid' => $uid]);
    $this->gate->record(Editor::AGENT, 'site.read', Store::passed($result) ? 'approved' : 'not approved', [
      'entity_type' => 'node', 'entity_id' => $node->id(), 'revision_id' => $node->getRevisionId(),
      'detail' => sprintf('Accessibility: %d problem(s). Editorial: %d problem(s).', count($result['accessibility']['problems']), count($result['editorial']['problems'])) . ($skipped ? ' ' . Store::SKIPPED : ''),
    ]);
  }

  private static function reason(?\Throwable $error): string {
    if ($error === NULL) {
      return 'it has not run yet.';
    }
    $text = $error->getMessage();
    return match (TRUE) {
      $error instanceof GateDeniedException => rtrim($text, '.') . '.',
      (bool) preg_match('/rate limit|429/i', $text) => 'the AI service is busy.',
      (bool) preg_match('/bearer|authentication|api key|\b401\b/i', $text) => 'the site could not sign in to the AI service. A web administrator has to check the AI key.',
      default => 'the AI service did not answer.',
    };
  }

  /**
   * Makes the fixes on a version that is not saved yet.
   *
   * @return array{0: array, 1: string[], 2: ?\Throwable}
   */
  private function fix(NodeInterface $node): array {
    $nid = (int) $node->id();
    $declined = $this->store->declined($nid);
    $english = str_starts_with($node->language()->getId(), 'en');
    $context = ['entity_type' => 'node', 'entity_id' => $node->id(), 'revision_id' => $node->getRevisionId()];
    // Official text on an ordinary page: real headings and the like, and never
    // a word (Jan. 1, 2027).
    if (Style::isOfficial($node)) {
      return [$this->codeFixes($node, $declined, FALSE, self::NO_WORDS), [], NULL];
    }
    $fixes = $this->codeFixes($node, $declined, $english);
    $error = NULL;
    $ai = !$this->gate->stopped();
    try {
      array_push($fixes, ...$this->photos->fix($node, Photos::find($node, Texts::of($node)), $declined, $ai));
    }
    catch (\Exception $e) {
      $this->logger->warning('Alt text for node @nid was not written: @m', ['@nid' => $nid, '@m' => $e->getMessage()]);
    }
    // With AI stopped, only code makes fixes (Mike, Dec. 31, 2026).
    if (!$english || !$ai) {
      return [$fixes, [], NULL];
    }
    try {
      array_push($fixes, ...$this->links($node, $declined, $context));
    }
    catch (\Exception $e) {
      $error = $e;
    }
    // Only mistakes. Wording that is hard to read is a warning, and a webmaster
    // decides whether AI makes it easier (Mike, Dec. 28, 2026).
    $review = $this->editor->review(Texts::of($node), (string) $node->label(), FALSE, $declined, $context);
    $changed = [];
    $error = $review['error'] ?? $error;
    foreach ($review['texts'] as $key => $text) {
      if (Texts::set($node, $key, $text)) {
        $changed[$key] = TRUE;
      }
    }
    array_push($fixes, ...array_filter($review['fixes'], static fn(array $f): bool => isset($changed[$f['key']])));
    if ($changed && !$review['error']) {
      $second = $this->editor->review(array_intersect_key(Texts::of($node), $changed), (string) $node->label(), FALSE, $declined, $context);
      $error = $second['error'] ?? $error;
      foreach ($second['texts'] as $key => $text) {
        Texts::set($node, $key, $text);
      }
      array_push($fixes, ...$second['fixes']);
    }
    // Once more by code: new words follow the same rules.
    if ($changed) {
      $before = Texts::of($node);
      $more = $this->codeFixes($node, $declined, TRUE);
      foreach ($more ? Texts::of($node) : [] as $key => $row) {
        $left = isset($before[$key]) && $before[$key]['text'] !== $row['text'] ? $this->store->reviewed($before[$key]['text'], $row['role']) : NULL;
        if ($left !== NULL) {
          $this->store->setReviewed($row['text'], $row['role'], $left);
        }
      }
      array_push($fixes, ...$more);
    }
    return [$fixes, $review['notes'], $error];
  }

  /**
   * Fixes that change no word and no label.
   */
  private const NO_WORDS = ['img-empty', 'heading-empty', 'list-empty-item', 'empty-paragraphs', 'text-centered', 'heading-fake', 'heading-order', 'table-headers'];

  private function codeFixes(NodeInterface $node, array $declined, bool $english, ?array $only = NULL): array {
    $fixes = [];
    $allowed = static fn(string $rule, string $before): bool => ($only === NULL || in_array($rule, $only, TRUE)) && !in_array(Store::mark($rule, $before), $declined, TRUE);
    $levels = CodeFixes::levels($this->rules->dom($node));
    foreach (Texts::of($node) as $key => $row) {
      $text = $row['text'];
      $made = [];
      if ($row['html']) {
        [$text, $made] = CodeFixes::html($text, $allowed, $levels);
        $made = array_map(static fn(array $f): array => ['check' => 'accessibility'] + $f, $made);
      }
      if ($english) {
        [$text, $style] = CodeFixes::ap($text, $allowed);
        array_push($made, ...array_map(static fn(array $f): array => ['check' => 'editorial'] + $f, $style));
      }
      if ($made && Texts::set($node, $key, $text)) {
        array_push($fixes, ...array_map(static fn(array $f): array => ['key' => $key] + $f, $made));
      }
    }
    return $fixes;
  }

  /**
   * New words for "click here" and links that show a web address.
   */
  private function links(NodeInterface $node, array $declined, array $context): array {
    $bad = static fn(string $t): bool => A11yChecker::isVague($t) || preg_match('~^(https?://|www\.)\S{20,}$~i', $t);
    $found = [];
    $xpath = new \DOMXPath($this->rules->dom($node));
    foreach ($xpath->query('//main//a[@href]') as $a) {
      /** @var \DOMElement $a */
      $text = Rules::plain($a->textContent);
      if (!$bad($text) || trim($a->getAttribute('aria-label')) !== '') {
        continue;
      }
      $around = '';
      for ($up = $a->parentNode; $up instanceof \DOMElement && $up->nodeName !== 'main'; $up = $up->parentNode) {
        $around = Rules::plain($up->ownerDocument->saveHTML($up));
        if (mb_strlen($around) > mb_strlen($text) + 25) {
          break;
        }
      }
      $found[] = ['text' => $text, 'href' => $a->getAttribute('href'), 'target' => $this->title($a->getAttribute('href')), 'around' => $around];
    }
    $links = array_slice($found, 0, 40, TRUE);
    $words = $this->editor->linkWords($links, $context);
    $fixes = [];
    $used = [];
    foreach ($words as $place => $new) {
      $link = $links[$place];
      foreach (Texts::of($node) as $key => $row) {
        if (!$row['html']) {
          // A button's own label. Two of them are told apart by their order.
          if (Rules::plain($row['text']) !== $link['text'] || isset($used[$key])) {
            continue;
          }
          $used[$key] = TRUE;
          $before = $row['text'];
          $text = $after = $new;
        }
        else {
          $pattern = '~(<a\b[^>]*\bhref\s*=\s*"' . preg_quote(htmlspecialchars($link['href'], ENT_QUOTES), '~') . '"[^>]*>)((?:(?!</a>).)*)</a>~isu';
          if (!preg_match_all($pattern, str_replace('&#039;', "'", $row['text']), $m, PREG_SET_ORDER)) {
            continue;
          }
          $m = array_values(array_filter($m, static fn(array $x): bool => Rules::plain($x[2]) === $link['text']))[0] ?? NULL;
          if (!$m || !str_contains($row['text'], $m[0])) {
            continue;
          }
          $before = $m[0];
          $after = $m[1] . htmlspecialchars($new) . '</a>';
          $text = substr_replace($row['text'], $after, (int) strpos($row['text'], $before), strlen($before));
        }
        if (!in_array(Store::mark('link-words', $before), $declined, TRUE) && Texts::set($node, $key, $text)) {
          $fixes[] = ['check' => 'accessibility', 'rule' => 'link-words', 'key' => $key, 'before' => $before, 'after' => $after, 'reason' => 'The link now says where it goes.'];
        }
        break;
      }
    }
    return $this->sentences($node, $fixes, $context);
  }

  /**
   * Makes the sentences around new link words read well.
   *
   * A fix then holds the whole sentence, so that "Put back" does too.
   */
  private function sentences(NodeInterface $node, array $fixes, array $context): array {
    $texts = Texts::of($node);
    $passages = [];
    foreach ($fixes as $i => $fix) {
      $text = $texts[$fix['key']]['text'] ?? '';
      $at = empty($texts[$fix['key']]['html']) ? FALSE : strpos($text, $fix['after']);
      if ($at === FALSE) {
        continue;
      }
      [$start, $length] = Editor::passage($text, $at, strlen($fix['after']));
      $passage = substr($text, $start, $length);
      // Nothing but the link: there is no sentence to repair.
      if (Rules::plain($passage) !== Rules::plain($fix['after']) && !in_array($passage, $passages, TRUE)) {
        $passages[$i] = $passage;
      }
    }
    try {
      $better = $this->editor->smooth($passages, $context);
    }
    catch (\Exception $e) {
      // The link words are good, and the review reads the sentence as well.
      $this->logger->warning('Sentences around links of node @nid were not reviewed: @m', ['@nid' => $node->id(), '@m' => $e->getMessage()]);
      return $fixes;
    }
    foreach ($better as $i => $new) {
      $fix = $fixes[$i];
      $text = Texts::of($node)[$fix['key']]['text'] ?? '';
      $at = strpos($text, $passages[$i]);
      if ($at === FALSE || !Texts::set($node, $fix['key'], substr_replace($text, $new, $at, strlen($passages[$i])))) {
        continue;
      }
      $where = (int) strpos($passages[$i], $fix['after']);
      $fixes[$i] = [
        'mark' => Store::mark('link-words', $fix['before']),
        'before' => substr_replace($passages[$i], $fix['before'], $where, strlen($fix['after'])),
        'after' => $new,
        'reason' => 'The link now says where it goes, and the sentence reads well with it.',
      ] + $fix;
    }
    return $fixes;
  }

  /**
   * The title of the page a link opens, for pages on this site.
   */
  private function title(string $href): string {
    $path = (string) parse_url($href, PHP_URL_PATH);
    $host = parse_url($href, PHP_URL_HOST);
    if ($host && $host !== \Drupal::request()->getHost()) {
      return '';
    }
    if ($path === '/' || ($host && $path === '')) {
      return trim(\Drupal::config('system.site')->get('name') . ' home page');
    }
    if ($path === '') {
      return '';
    }
    try {
      $url = \Drupal::service('path.validator')->getUrlIfValidWithoutAccessCheck($path);
      $nid = $url && $url->isRouted() && $url->getRouteName() === 'entity.node.canonical' ? $url->getRouteParameters()['node'] ?? NULL : NULL;
      return $nid ? (string) $this->entityTypeManager->getStorage('node')->load($nid)?->label() : '';
    }
    catch (\Throwable) {
      return '';
    }
  }

  private function version(?NodeInterface $node, bool $canvas): string {
    return $node ? $node->getRevisionId() . ':' . ($canvas ? Fingerprint::of($node) : '') : '';
  }

  /**
   * Saves the fixes in the version that waits, and never publishes.
   */
  private function save(NodeInterface $node, bool $canvas, int $uid, int $count, string $log = ''): void {
    if ($canvas) {
      $this->autoSave->saveEntity($node);
      // The fixes are part of the saved draft, not changes to keep or undo.
      if (class_exists(DraftController::class)) {
        \Drupal::classResolver(DraftController::class)->save($node);
      }
      return;
    }
    $storage = $this->entityTypeManager->getStorage('node');
    $revision = $storage->createRevision($node, $node->isDefaultRevision());
    $revision->setRevisionLogMessage($log ?: \Drupal::translation()->formatPlural($count, 'Publishing checks: 1 fix.', 'Publishing checks: @count fixes.'));
    $revision->setRevisionUserId($uid);
    $revision->setRevisionCreationTime(\Drupal::time()->getCurrentTime());
    $revision->meckAiSkipCheck = TRUE;
    $revision->meckPublishChecks = TRUE;
    $revision->save();
  }

  /**
   * Puts back what was there before one fix, and checks the page again.
   *
   * @return string
   *   What went wrong, or ''.
   */
  public function undo(int $nid, string $id): string {
    $fixes = $this->store->fixes($nid);
    $fix = $fixes[$id] ?? NULL;
    if (!$fix || !empty($fix['undone'])) {
      return 'That change was already put back.';
    }
    if ($this->store->busy($nid) || !$this->lock->acquire("meck_publish_checks:$nid", 120)) {
      return 'The checks are still running. Try again when they are done.';
    }
    $quiet = LinkFixer::$quiet;
    LinkFixer::$quiet = TRUE;
    try {
      $canvas = $this->workingCopy($nid) !== NULL;
      $node = $this->subject($nid, $canvas);
      $row = NULL;
      if (is_array($fix['before'])) {
        $done = $node && Photos::choice($node, $fix['key']) === $fix['after'] && Photos::choose($node, $fix['key'], $fix['before']);
      }
      else {
        $texts = $node ? Texts::of($node) : [];
        $row = $texts[$fix['key']] ?? NULL;
        $at = $row && $fix['after'] !== '' ? strpos($row['text'], $fix['after']) : FALSE;
        if ($at === FALSE) {
          return $fix['after'] === '' ? 'There is nothing to put back: only empty lines were removed.' : 'The text has changed since then. Edit the page to change it.';
        }
        $text = substr_replace($row['text'], $fix['before'], $at, strlen($fix['after']));
        $left = $this->store->reviewed($row['text'], $row['role']);
        $done = Texts::set($node, $fix['key'], $text);
        if ($done && $left !== NULL) {
          if (in_array($fix['rule'], Editor::MISTAKES, TRUE)) {
            $left[] = Store::mistake($fix);
          }
          $this->store->setReviewed($text, $row['role'], $left);
        }
      }
      if (!$done) {
        return 'The page has changed since then. Edit the page to change it.';
      }
      $uid = (int) $this->currentUser->id();
      $this->save($node, $canvas, $uid, 1, 'Publishing checks: one fix put back.');
      $this->store->setDeclined($nid, [...$this->store->declined($nid), $fix['mark'] ?? Store::mark($fix['rule'], $fix['before'])]);
      $fixes[$id]['undone'] = TRUE;
      $this->store->setFixes($nid, $fixes);
      $this->work($nid, $canvas, FALSE, $uid);
      if ($canvas) {
        $this->markReady($nid, $uid);
      }
      else {
        $this->settle($nid, $uid);
      }
      return '';
    }
    finally {
      LinkFixer::$quiet = $quiet;
      $this->lock->release("meck_publish_checks:$nid");
    }
  }

}
