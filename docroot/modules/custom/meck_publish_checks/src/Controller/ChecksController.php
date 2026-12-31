<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Url;
use Drupal\meck_canvas\Controller\DraftController;
use Drupal\meck_component_base\ApDate;
use Drupal\meck_publish_checks\Fingerprint;
use Drupal\meck_publish_checks\Form\ChecksForm;
use Drupal\meck_publish_checks\PublishGate;
use Drupal\meck_publish_checks\Runner;
use Drupal\meck_publish_checks\Store;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The list of waiting pages, and the state of a run for the page's script.
 */
final class ChecksController extends ControllerBase {

  use AutowireTrait;

  public function __construct(
    #[Autowire(service: 'meck_publish_checks.store')]
    private readonly Store $store,
    #[Autowire(service: 'meck_publish_checks.runner')]
    private readonly Runner $runner,
    #[Autowire(service: 'meck_publish_checks.gate')]
    private readonly PublishGate $gate,
  ) {}

  public function status(NodeInterface $node): JsonResponse {
    $nid = (int) $node->id();
    $run = $this->store->run($nid);
    // Waiting for some time already: this request starts it when it is done.
    if ($run && $run['status'] === Store::WAITING && \Drupal::time()->getCurrentTime() - $run['time'] > 8) {
      $this->runner->resume($nid);
    }
    $this->runner->retry($nid);
    return new JsonResponse(['busy' => $this->store->busy($nid), 'retry' => $this->runner->retries($nid), 'status' => $run['status'] ?? '']);
  }

  /**
   * Where the page that is open in Canvas stands.
   */
  public function canvas(NodeInterface $node): JsonResponse {
    $nid = (int) $node->id();
    if (!$this->gate->applies($node)) {
      return new JsonResponse(['on' => FALSE]);
    }
    $copy = $this->runner->workingCopy($nid);
    $subject = $copy ?? $this->runner->subject($nid, FALSE);
    $run = $this->store->run($nid);
    if ($run && $run['status'] === Store::WAITING && \Drupal::time()->getCurrentTime() - $run['time'] > 8) {
      $this->runner->resume($nid);
    }
    $this->runner->retry($nid);
    $approval = $this->store->approval($nid, Fingerprint::of($subject));
    // Settings can become wrong without a change to the words.
    if ($copy && $approval && empty($approval['override'])) {
      $known = array_column($approval['editorial']['problems'], 'what');
      foreach ($this->runner->blockers($copy) as $line) {
        if (!in_array($line['what'], $known, TRUE)) {
          $approval['editorial']['problems'][] = $line;
        }
        $approval['editorial']['pass'] = FALSE;
      }
    }
    // What Canvas would refuse apart from the checks, such as an empty Summary.
    $needs = $copy && !$approval ? $this->runner->blockers($copy) : [];
    $saved = $this->runner->subject($nid, FALSE);
    $same = $this->gate->goesLive($subject) && $this->gate->isLive($subject);
    $checks = [];
    foreach (ChecksForm::names() as $id => $name) {
      $checks[$id] = [
        'name' => (string) $name,
        'pass' => $approval ? !empty($approval[$id]['pass']) : NULL,
        'problems' => $approval[$id]['problems'] ?? [],
        // AI has not answered yet: not a fault of the page.
        'waits' => $id === 'editorial' && !empty($approval[$id]['waiting']) && count($approval[$id]['problems']) === 1,
      ];
    }
    return new JsonResponse([
      'on' => TRUE,
      'busy' => $this->store->busy($nid),
      'retry' => $this->runner->retries($nid),
      'waits' => Store::waits($approval),
      // Checked by rules only, because all AI is stopped.
      'skipped' => Store::skipped($approval),
      'ai' => !\Drupal::service('meck_ai_core.gate')->stopped(),
      'failed' => ($run['status'] ?? '') === Store::FAILED ? $run['message'] : '',
      // Nothing was changed since the page went live.
      'live' => $same && !$copy,
      // A draft is open that reads the same as the live page.
      'same' => $same && $copy && !$approval,
      'needs' => $needs,
      'draft' => $copy && $this->runner->changedInCanvas($nid) ? $this->draft($node) : NULL,
      // Submitted, or passed and waiting for a webmaster.
      'waiting' => $saved && $this->gate->isWaiting($saved) && Fingerprint::of($saved) === Fingerprint::of($subject) ? $this->gate->state($saved) : '',
      'submits' => $saved && $this->gate->maySubmit($saved),
      'grade' => $approval ? max([0, ...array_map(static fn(array $a): int => (int) ($a['grade'] ?? 0), $approval['editorial']['advice'] ?? [])]) : 0,
      'note' => (string) ($run['note'] ?? ''),
      'publisher' => $saved && $this->gate->mayPublish($saved),
      'online' => $node->getUntranslated()->isPublished(),
      'override' => !empty($approval['override']),
      'checks' => $checks,
      'saved' => $saved ? $this->gate->stateLabel($saved) : '',
      // How many the last run made: with any, the editor opens again.
      'made' => (int) ($run['made'] ?? 0),
      'changes' => $this->fixes($nid),
      'url' => Url::fromRoute('meck_publish_checks.page', ['node' => $nid])->toString(),
    ]);
  }

  /**
   * When the changes open in Canvas were last saved as a draft.
   *
   * @return array{time: int, unsaved: bool}
   */
  private function draft(NodeInterface $node): array {
    $status = [];
    if (class_exists(DraftController::class)) {
      $status = json_decode((string) \Drupal::classResolver(DraftController::class)->status($node)->getContent(), TRUE) ?: [];
    }
    return ['time' => (int) ($status['savedTime'] ?? 0), 'unsaved' => !empty($status['unsaved'])];
  }

  /**
   * What the checks changed and nobody put back, for the panel in Canvas.
   */
  private function fixes(int $nid): array {
    $out = [];
    foreach ($this->store->fixes($nid) as $id => $fix) {
      if (empty($fix['undone'])) {
        [$before, $after] = ChecksForm::words($fix);
        $out[] = [
          'id' => (string) $id,
          'before' => mb_strimwidth($before, 0, 300, '…'),
          'after' => mb_strimwidth($after, 0, 300, '…'),
          'why' => (string) $fix['reason'],
          'undo' => $fix['after'] !== '',
        ];
      }
    }
    return $out;
  }

  /**
   * Puts one change back, from the panel in Canvas.
   */
  public function undo(NodeInterface $node, string $fix): JsonResponse {
    if (!$this->gate->applies($node)) {
      return new JsonResponse(['ok' => FALSE, 'message' => ''], 400);
    }
    $problem = $this->runner->undo((int) $node->id(), $fix);
    return new JsonResponse(['ok' => $problem === '', 'message' => $problem]);
  }

  /**
   * Checks the working copy in Canvas.
   */
  public function start(NodeInterface $node, Request $request): JsonResponse {
    $nid = (int) $node->id();
    if (!$this->gate->applies($node)) {
      return new JsonResponse(['ok' => FALSE], 400);
    }
    if (!$this->store->busy($nid)) {
      $this->runner->request($nid, $request->query->getBoolean('simplify') && $this->gate->mayPublish($this->runner->subject($nid, FALSE) ?? $node));
    }
    return new JsonResponse(['ok' => TRUE, 'url' => Url::fromRoute('meck_publish_checks.page', ['node' => $nid])->toString()]);
  }

  /**
   * Submits what is open in Canvas: it is saved, and the checks start.
   */
  public function submit(NodeInterface $node): JsonResponse {
    $nid = (int) $node->id();
    $needs = $this->runner->submit($nid, 'Submitted in Canvas.');
    if ($needs || $needs === NULL) {
      return new JsonResponse(['ok' => FALSE, 'needs' => $needs ?? []], $needs ? 422 : 400);
    }
    // The messages of a form do not belong on the next page.
    $this->messenger()->deleteAll();
    return new JsonResponse(['ok' => TRUE]);
  }

  /**
   * Publishes the saved version that passed, when Canvas has nothing open.
   *
   * With changes open in Canvas, its own Review list publishes them.
   */
  public function publish(NodeInterface $node): JsonResponse {
    $nid = (int) $node->id();
    $saved = $this->runner->subject($nid, FALSE);
    if (!$saved || $this->store->busy($nid) || $this->runner->workingCopy($nid) || $this->gate->goesLive($saved) || !$this->gate->mayPublish($saved) || !$this->gate->allowed($saved)) {
      return new JsonResponse(['ok' => FALSE, 'message' => 'The page has changed since it was checked, so it was not published.'], 409);
    }
    $this->gate->move($saved, 'published', 'Published after both publishing checks passed.');
    $this->messenger()->deleteAll();
    return new JsonResponse(['ok' => TRUE]);
  }

  public function list(): array {
    $rows = [];
    foreach ($this->waiting() as $node) {
      $nid = (int) $node->id();
      $approval = $this->store->approval($nid, Fingerprint::of($this->runner->current($nid) ?? $node));
      $busy = $this->store->busy($nid);
      $rows[] = [
        ['data' => ['#type' => 'link', '#title' => $node->label(), '#url' => Url::fromRoute('meck_publish_checks.page', ['node' => $nid])]],
        $node->type->entity?->label() ?? '',
        $this->gate->stateLabel($node),
        ['data' => ChecksForm::badge($approval, 'accessibility', $busy)],
        ['data' => ChecksForm::badge($approval, 'editorial', $busy)],
        $node->getRevisionUser()?->getDisplayName() ?? '',
        ApDate::dateTime((int) $node->getRevisionCreationTime()),
      ];
    }
    return [
      'intro' => ['#markup' => '<p>' . $this->t('Submitted pages are being checked. A page is ready to publish when both checks are approved. Open it to see what was changed and to publish it.') . '</p>'],
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Page'), $this->t('Type'), $this->t('Status'), $this->t('Accessibility'), $this->t('Editorial'), $this->t('Last saved by'), $this->t('Last saved')],
        '#rows' => $rows,
        '#empty' => $this->t('No pages are waiting.'),
      ],
      'pager' => ['#type' => 'pager'],
      '#attached' => ['library' => ['meck_publish_checks/checks']],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Pages that are submitted or ready to publish, oldest first.
   *
   * @return \Drupal\node\NodeInterface[]
   */
  private function waiting(): array {
    $ids = $this->entityTypeManager()->getStorage('content_moderation_state')->getQuery()
      ->accessCheck(FALSE)
      ->latestRevision()
      ->condition('content_entity_type_id', 'node')
      ->condition('moderation_state', [PublishGate::READY, PublishGate::SUBMITTED], 'IN')
      ->sort('revision_id')
      ->pager(50)
      ->execute();
    $out = [];
    foreach ($this->entityTypeManager()->getStorage('content_moderation_state')->loadMultipleRevisions(array_keys($ids)) as $state) {
      $node = $this->runner->subject((int) $state->get('content_entity_id')->value, FALSE);
      if ($node && $node->access('view') && $this->gate->isWaiting($node)) {
        $out[$node->id()] = $node;
      }
    }
    return $out;
  }

}
