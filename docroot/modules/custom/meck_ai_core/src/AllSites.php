<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\State\StateInterface;

/**
 * One switch on the parent site for the AI of every County site (0.8.0).
 *
 * Mike's rule, Dec. 31, 2026: the button is on the parent site only (the Meck
 * regions County site, www). The parent publishes on or off at PATH. Every
 * other site reads it before an AI call, after a page view of someone who is
 * signed in, and on cron, at most once a minute. If the parent cannot be read,
 * the last answer stays in force. A site's own "Enable AI Features" is separate:
 * turning AI on for all sites leaves it as it is.
 *
 * Kept in state, not configuration, so that a deployment cannot undo it.
 */
final class AllSites {

  public const PATH = '/meck-ai/all-sites.json';
  public const FORMAT = 'meck_ai_all_sites/1';
  public const TAG = 'config:meck_ai_core.settings';
  private const STATE = 'meck_ai_core.all_sites';
  private const TTL = 60;

  public function __construct(
    private readonly StateInterface $state,
    private readonly TimeInterface $time,
    private readonly LockBackendInterface $lock,
    private readonly CacheTagsInvalidatorInterface $tags,
  ) {}

  /**
   * TRUE on the parent site, the only one with the button.
   */
  public function isParent(): bool {
    return $this->source()?->role() === 'county';
  }

  /**
   * The parent site's address ('' when unknown).
   */
  public function parentUrl(): string {
    return rtrim((string) $this->source()?->baseUrl(), '/');
  }

  /**
   * Whether AI is stopped on every site (on a child: as last read).
   */
  public function stopped(): bool {
    return !empty($this->status()['stopped']);
  }

  /**
   * The switch, when it last changed here and when the parent last answered.
   *
   * @return array{stopped: bool, changed: int, read: int}
   */
  public function status(): array {
    $saved = (array) $this->state->get(self::STATE, []);
    return [
      'stopped' => !empty($saved['stopped']),
      'changed' => (int) ($saved['changed'] ?? 0),
      'read' => (int) ($saved['read'] ?? 0),
    ];
  }

  /**
   * Stops or turns on AI for every site (parent only).
   */
  public function set(bool $stop): void {
    if (!$this->isParent()) {
      throw new \LogicException('AI for all sites is stopped and turned on from the parent site only.');
    }
    $this->save($stop, 0);
  }

  /**
   * What the parent publishes: on or off, nothing else.
   */
  public function feed(): array {
    return ['format' => self::FORMAT, 'stopped' => $this->stopped()];
  }

  /**
   * Reads the parent's switch, at most once a minute (child sites only).
   */
  public function refresh(): void {
    $source = $this->source();
    if ($source === NULL || $source->role() === 'county') {
      return;
    }
    $key = self::STATE . '_checked';
    $now = $this->time->getCurrentTime();
    if ((int) $this->state->get($key, 0) > $now - self::TTL || !$this->lock->acquire($key, 15.0)) {
      return;
    }
    try {
      $this->state->set($key, $now);
      $data = $source->fetch(self::PATH, self::TTL, TRUE, 1024);
      if (is_array($data) && ($data['format'] ?? '') === self::FORMAT && is_bool($data['stopped'] ?? NULL)) {
        $this->save($data['stopped'], $now);
      }
    }
    finally {
      $this->lock->release($key);
    }
  }

  private function save(bool $stopped, int $read): void {
    $before = $this->status();
    $changed = $before['stopped'] !== $stopped;
    $this->state->set(self::STATE, [
      'stopped' => $stopped,
      'changed' => $changed ? $this->time->getCurrentTime() : $before['changed'],
      'read' => $read,
    ]);
    if ($changed) {
      // Pages remember whether AI buttons are gray under this tag.
      $this->tags->invalidateTags([self::TAG]);
    }
  }

  /**
   * Meck regions' parent site reader, or NULL without that module.
   */
  private function source(): ?object {
    return \Drupal::hasService('meck_regions.county_source') ? \Drupal::service('meck_regions.county_source') : NULL;
  }

}
