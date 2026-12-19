<?php

declare(strict_types=1);

namespace Drupal\canvas_translate\Service;

use Drupal\canvas\Entity\Page;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;

/**
 * Tracks whether a translation's component strings match the source.
 *
 * For every content entity except pages. This module translates all of a
 * page's fields, so core's content_translation_outdated flag fits pages. On a
 * node it translates only the component trees, while core's flag also covers
 * the title and other fields translated through core, so sharing it would let
 * each side clear the other's reminder.
 *
 * One record per translation, keyed like the draft store
 * ("{entity type}:{id}:{langcode}"):
 * - no record: no component strings were published by this module yet, even
 *   if core created the translation with the source strings copied in;
 * - `outdated`: the source's component strings changed since;
 * - `source`: the source strings at that publish, keyed like the editor rows,
 *   for the editor's "what changed". A copy rather than a revision ID, because
 *   a node saved without a new revision overwrites its revision. Stored in a
 *   separate collection, so the dashboard only reads the flags.
 */
final class CanvasSyncStore {

  /**
   * The `outdated` flag of each record.
   */
  private readonly KeyValueStoreInterface $store;

  /**
   * The `source` snapshot of each record.
   */
  private readonly KeyValueStoreInterface $sources;

  public function __construct(KeyValueFactoryInterface $key_value) {
    $this->store = $key_value->get('canvas_translate.sync');
    $this->sources = $key_value->get('canvas_translate.sync_source');
  }

  /**
   * Whether an entity type's Canvas staleness is tracked here.
   *
   * Pages keep using core's content_translation_outdated flag.
   */
  public static function applies(string $entity_type_id): bool {
    return $entity_type_id !== Page::ENTITY_TYPE_ID;
  }

  /**
   * The record of one translation, NULL if never published by this module.
   *
   * @return array{outdated: bool, source: array<string, string>}|null
   *   The record.
   */
  public function get(string $key): ?array {
    $outdated = $this->store->get($key);
    return \is_bool($outdated) ? ['outdated' => $outdated, 'source' => (array) $this->sources->get($key, [])] : NULL;
  }

  /**
   * Records that a translation's Canvas strings are in sync with the source.
   *
   * @param string $key
   *   The translation's key.
   * @param array<string, string> $source
   *   The source strings as the translator saw them, keyed like the editor's
   *   rows.
   */
  public function markInSync(string $key, array $source): void {
    $this->sources->set($key, $source);
    $this->store->set($key, FALSE);
  }

  /**
   * Flags the given translations outdated, where they have a record.
   *
   * @param list<string> $keys
   *   Translation keys.
   */
  public function markOutdated(array $keys): void {
    foreach ($this->store->getMultiple($keys) as $key => $outdated) {
      if ($outdated === FALSE) {
        $this->store->set($key, TRUE);
      }
    }
  }

  /**
   * Deletes the records of the given translations.
   *
   * @param list<string> $keys
   *   Translation keys.
   */
  public function delete(array $keys): void {
    $this->store->deleteMultiple($keys);
    $this->sources->deleteMultiple($keys);
  }

  /**
   * Every record's `outdated` flag, for the dashboard's status queries.
   *
   * @return array<string, bool>
   *   Whether outdated, keyed by translation key.
   */
  public function all(): array {
    return \array_filter($this->store->getAll(), 'is_bool');
  }

}
