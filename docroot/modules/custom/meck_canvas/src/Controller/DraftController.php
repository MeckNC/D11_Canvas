<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Controller;

use Drupal\canvas\AutoSave\AutoSaveManager;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * "Save draft" and "Undo changes" for Canvas (meck_canvas 0.18.0).
 *
 * Canvas stores every edit at once in its auto-save store (the working
 * copy), which its preview needs. Editors asked to choose what is kept:
 * "Save draft" copies the working copy to a saved draft (key-value
 * "meck_canvas_saved_draft"), and "Undo changes" puts the saved draft back
 * (or, with none, the published page). So moving things around and
 * deciding against it leaves nothing behind. Publishing works as before.
 */
final class DraftController implements ContainerInjectionInterface {

  use AutowireTrait;

  private const STORE = 'meck_canvas_saved_draft';

  public function __construct(
    #[Autowire(service: 'keyvalue')]
    private readonly KeyValueFactoryInterface $keyValue,
    private readonly AutoSaveManager $autoSaveManager,
    private readonly CacheTagsInvalidatorInterface $invalidator,
    private readonly TimeInterface $time,
  ) {}

  /**
   * The working copy's entries for an entity (every language), by key.
   */
  private function working(EntityInterface $entity): array {
    $prefix = $entity->getEntityTypeId() . ':' . $entity->id();
    $out = [];
    foreach ($this->keyValue->get(AutoSaveManager::AUTO_SAVE_STORE)->getAll() as $key => $entry) {
      if ($key === $prefix || str_starts_with((string) $key, $prefix . ':')) {
        $out[$key] = $entry;
      }
    }
    ksort($out);
    return $out;
  }

  /**
   * A hash of entries (their data only).
   */
  private static function hash(array $entries): string {
    return sha1(serialize(array_map(static fn($e) => is_array($e) ? ($e['data_hash'] ?? sha1(serialize($e['data'] ?? NULL))) : NULL, $entries)));
  }

  private function key(EntityInterface $entity): string {
    return $entity->getEntityTypeId() . ':' . $entity->id();
  }

  /**
   * GET: whether there are changes since the last saved draft.
   */
  public function status(EntityInterface $entity): JsonResponse {
    $working = $this->working($entity);
    $store = $this->keyValue->get(self::STORE);
    $saved = $store->get($this->key($entity));
    if (!$working && $saved !== NULL) {
      // Published or discarded in Canvas: nothing is waiting any more.
      $store->delete($this->key($entity));
      $saved = NULL;
    }
    $savedEntries = is_array($saved) ? ($saved['entries'] ?? []) : [];
    return new JsonResponse([
      'draft' => (bool) $working,
      'saved' => $saved !== NULL,
      'savedTime' => is_array($saved) ? (int) ($saved['time'] ?? 0) : 0,
      'unsaved' => self::hash($working) !== self::hash($savedEntries),
    ]);
  }

  /**
   * POST: the working copy becomes the saved draft.
   */
  public function save(EntityInterface $entity): JsonResponse {
    $working = $this->working($entity);
    $store = $this->keyValue->get(self::STORE);
    if (!$working) {
      $store->delete($this->key($entity));
      return new JsonResponse(['ok' => TRUE, 'draft' => FALSE]);
    }
    $now = $this->time->getCurrentTime();
    $store->set($this->key($entity), ['entries' => $working, 'time' => $now]);
    \Drupal::moduleHandler()->invokeAll('meck_canvas_draft_saved', [$entity]);
    return new JsonResponse(['ok' => TRUE, 'draft' => TRUE, 'savedTime' => $now]);
  }

  /**
   * POST: changes since the saved draft are dropped.
   */
  public function undo(EntityInterface $entity): JsonResponse {
    $saved = $this->keyValue->get(self::STORE)->get($this->key($entity));
    $autoSave = $this->keyValue->get(AutoSaveManager::AUTO_SAVE_STORE);
    $entries = is_array($saved) ? ($saved['entries'] ?? []) : [];
    if (!$entries) {
      // No saved draft: back to the published page.
      $this->autoSaveManager->delete($entity);
      foreach (array_keys($this->working($entity)) as $key) {
        $autoSave->delete($key);
      }
    }
    else {
      foreach (array_keys($this->working($entity)) as $key) {
        if (!isset($entries[$key])) {
          $autoSave->delete($key);
        }
      }
      foreach ($entries as $key => $entry) {
        $autoSave->set($key, $entry);
      }
    }
    $this->invalidator->invalidateTags([AutoSaveManager::CACHE_TAG]);
    return new JsonResponse(['ok' => TRUE, 'restored' => $entries ? 'draft' : 'published']);
  }

}
