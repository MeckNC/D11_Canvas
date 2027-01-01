<?php

declare(strict_types=1);

namespace Drupal\meck_waste_search;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The items of the CheckMeck Waste Search.
 *
 * The list starts as data/items.json. Once someone saves a change it is kept
 * in the key-value store, so a deploy or a config import never undoes an
 * editor's change. The last versions are kept for Undo.
 */
final class WasteList {

  /**
   * Who may change the list.
   */
  public const PERMISSION = 'edit waste search items';

  /**
   * The cache tag of every page that shows the list.
   */
  public const TAG = 'meck_waste_search:items';

  /**
   * How many changes can be undone.
   */
  public const KEEP = 20;

  /**
   * The Solid Waste site, by its site key or the first part of its address.
   */
  private const HOME = ['recycle', 'wipeoutwaste'];

  public function __construct(
    private readonly KeyValueFactoryInterface $keyValue,
    private readonly CacheTagsInvalidatorInterface $tags,
    private readonly AccountInterface $user,
    private readonly TimeInterface $time,
    private readonly RequestStack $requests,
  ) {}

  /**
   * Whether the list is changed on this site: Solid Waste, or a sandbox.
   *
   * Every site has the component, but one list must be the right one.
   */
  public function isHome(): bool {
    $host = (string) $this->requests->getCurrentRequest()?->getHost();
    if (!str_contains($host, '-mecklenburgmeo') && !str_ends_with($host, '.mecknc.gov')) {
      return TRUE;
    }
    $key = function_exists('meck_meo_site_key') ? (string) meck_meo_site_key($host) : '';
    return array_intersect([$key, preg_replace('/(-mecklenburgmeo.*|\..*)$/', '', $host)], self::HOME) !== [];
  }

  /**
   * The items, A to Z, by ID.
   *
   * @return array<string, array{name: string, ways: string[], note: string, link: array{text: string, url: string}|array{}, words: string[]}>
   *   The items.
   */
  public function items(): array {
    return $this->saved()['items'];
  }

  /**
   * Who changed the list last, when, and what was done.
   *
   * @return array{uid: int, time: int, what: string, name: string}|null
   *   The change, or NULL if nobody has changed the list.
   */
  public function lastChange(): ?array {
    return $this->saved()['change'] ?? NULL;
  }

  /**
   * Adds or changes an item.
   */
  public function save(array $item, ?string $id = NULL): void {
    $items = $this->items();
    $what = $id === NULL ? 'added' : 'changed';
    $id ??= self::newId($item['name'], $items);
    $items[$id] = self::clean($item);
    $this->write($items, $what, $item['name']);
  }

  /**
   * Takes an item off the list.
   */
  public function delete(string $id): void {
    $items = $this->items();
    if (isset($items[$id])) {
      $name = $items[$id]['name'];
      unset($items[$id]);
      $this->write($items, 'deleted', $name);
    }
  }

  /**
   * Takes back the last change.
   *
   * @return array|null
   *   The change that was taken back, as in lastChange().
   */
  public function undo(): ?array {
    $history = (array) $this->store()->get('history', []);
    $change = $this->lastChange();
    if (!$history || !$change) {
      return NULL;
    }
    $before = array_pop($history);
    $this->store()->setMultiple(['list' => $before, 'history' => $history]);
    $this->tags->invalidateTags([self::TAG]);
    return $change;
  }

  /**
   * Whether there is a change to undo.
   */
  public function canUndo(): bool {
    return (bool) $this->store()->get('history', []);
  }

  /**
   * The ID of another item with this name, if any.
   */
  public function named(string $name, ?string $except = NULL): ?string {
    foreach ($this->items() as $id => $item) {
      if ((string) $id !== $except && mb_strtolower($item['name']) === mb_strtolower(trim($name))) {
        return (string) $id;
      }
    }
    return NULL;
  }

  /**
   * The list and its last change.
   */
  private function saved(): array {
    $saved = $this->store()->get('list');
    if (is_array($saved) && isset($saved['items'])) {
      return $saved;
    }
    $raw = json_decode((string) file_get_contents(dirname(__DIR__) . '/data/items.json'), TRUE);
    $items = [];
    foreach ($raw['items'] ?? [] as $item) {
      $items[self::newId($item['name'], $items)] = self::clean($item);
    }
    return ['items' => $items];
  }

  /**
   * Saves the list, and the one before it for Undo.
   */
  private function write(array $items, string $what, string $name): void {
    $history = (array) $this->store()->get('history', []);
    $history[] = $this->saved();
    uasort($items, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
    $this->store()->setMultiple([
      'list' => [
        'items' => $items,
        'change' => ['uid' => (int) $this->user->id(), 'time' => $this->time->getRequestTime(), 'what' => $what, 'name' => $name],
      ],
      'history' => array_slice($history, -self::KEEP),
    ]);
    $this->tags->invalidateTags([self::TAG]);
  }

  /**
   * An item with every part, as text.
   */
  private static function clean(array $item): array {
    return [
      'name' => trim((string) $item['name']),
      'ways' => array_values($item['ways'] ?? []),
      'note' => trim((string) ($item['note'] ?? '')),
      'link' => empty($item['link']['url']) ? [] : ['text' => (string) $item['link']['text'], 'url' => (string) $item['link']['url']],
      'words' => array_values($item['words'] ?? []),
    ];
  }

  /**
   * A new item's ID, made from its name.
   */
  private static function newId(string $name, array $items): string {
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($name)), '-') ?: 'item';
    $base = 'i-' . mb_substr($base, 0, 60);
    for ($id = $base, $n = 2; isset($items[$id]); $n++) {
      $id = "$base-$n";
    }
    return $id;
  }

  private function store(): KeyValueStoreInterface {
    return $this->keyValue->get('meck_waste_search');
  }

}
