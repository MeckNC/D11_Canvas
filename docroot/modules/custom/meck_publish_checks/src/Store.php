<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;

/**
 * What is kept about each page: its approvals, its run and its fixes.
 */
final class Store {

  public const WAITING = 'waiting';
  public const RUNNING = 'running';
  public const DONE = 'done';
  public const FAILED = 'failed';

  /**
   * A run that has said nothing for this long has died.
   */
  public const STALE = 600;

  private const KEEP = 180 * 86400;

  public const SKIPPED = 'Spelling and grammar were not checked: AI is off.';

  public function __construct(
    private readonly KeyValueFactoryInterface $keyValue,
    private readonly KeyValueExpirableFactoryInterface $expirable,
    private readonly TimeInterface $time,
  ) {}

  /**
   * The approval of one version of a page, or NULL when it was not checked.
   *
   * @return array{time: int, uid: int, accessibility: array, editorial: array, override?: array}|null
   */
  public function approval(int $nid, string $fingerprint): ?array {
    return $this->keyValue->get('meck_publish_checks_approval')->get((string) $nid, [])[$fingerprint] ?? NULL;
  }

  public function approve(int $nid, string $fingerprint, array $approval): void {
    $store = $this->keyValue->get('meck_publish_checks_approval');
    $all = (array) $store->get((string) $nid, []);
    unset($all[$fingerprint]);
    $all[$fingerprint] = $approval + ['time' => $this->time->getCurrentTime()];
    $store->set((string) $nid, array_slice($all, -10, NULL, TRUE));
  }

  /**
   * Both checks passed, or someone who may do so let the page through.
   */
  public static function passed(?array $approval): bool {
    return $approval !== NULL && (!empty($approval['override']) || (!empty($approval['accessibility']['pass']) && !empty($approval['editorial']['pass'])));
  }

  /**
   * Whether the version was checked without AI, because all AI was stopped.
   */
  public static function skipped(?array $approval): bool {
    return !empty($approval['editorial']['skipped']);
  }

  /**
   * Whether all that is missing is the answer of the AI service.
   */
  public static function waits(?array $approval): bool {
    return !self::passed($approval) && !empty($approval['editorial']['waiting'])
      && count($approval['editorial']['problems']) === 1 && !$approval['accessibility']['problems'];
  }

  /**
   * The page's run.
   *
   * @return array{status: string, canvas: bool, uid: int, time: int, message: string, tries: int, made: int}|null
   */
  public function run(int $nid): ?array {
    return $this->keyValue->get('meck_publish_checks_run')->get((string) $nid);
  }

  public function setRun(int $nid, array $values): void {
    $this->keyValue->get('meck_publish_checks_run')->set((string) $nid, ['time' => $this->time->getCurrentTime()] + $values + ($this->run($nid) ?? []) + [
      'status' => self::WAITING, 'canvas' => FALSE, 'uid' => 0, 'message' => '', 'tries' => 0, 'made' => 0,
    ]);
  }

  /**
   * Whether a run is on, or waiting to start.
   */
  public function busy(int $nid): bool {
    $run = $this->run($nid);
    return $run && in_array($run['status'], [self::WAITING, self::RUNNING], TRUE) && $this->time->getCurrentTime() - $run['time'] < self::STALE;
  }

  /**
   * The fixes made since the page was last published, by ID.
   */
  public function fixes(int $nid): array {
    return (array) $this->keyValue->get('meck_publish_checks_fixes')->get((string) $nid, []);
  }

  public function setFixes(int $nid, array $fixes): void {
    $this->keyValue->get('meck_publish_checks_fixes')->set((string) $nid, array_slice($fixes, -300, NULL, TRUE));
  }

  /**
   * Fixes that a person has undone are not made again on that page.
   */
  public static function mark(string $rule, string $before): string {
    return substr(sha1($rule . '|' . Fingerprint::clean($before)), 0, 16);
  }

  public function declined(int $nid): array {
    return (array) $this->keyValue->get('meck_publish_checks_declined')->get((string) $nid, []);
  }

  public function setDeclined(int $nid, array $marks): void {
    $this->keyValue->get('meck_publish_checks_declined')->set((string) $nid, array_slice(array_unique($marks), -300));
  }

  /**
   * What the editorial review said about a text, or NULL.
   *
   * The same text always gets the same answer, and is paid for once.
   *
   * @return array<int, array{what: string, how: string}>|null
   *   Mistakes that are still in the text; empty when there are none.
   */
  public function reviewed(string $text, string $role): ?array {
    return $this->expirable->get('meck_publish_checks_text')->get(self::textKey($text, $role));
  }

  public function setReviewed(string $text, string $role, array $left = []): void {
    $this->expirable->get('meck_publish_checks_text')->setWithExpire(self::textKey($text, $role), $left, self::KEEP);
  }

  private static function textKey(string $text, string $role): string {
    return sha1(Editor::VERSION . '|' . ($role === 'title' ? 'title' : 'text') . '|' . Fingerprint::clean($text));
  }

  /**
   * After a page is published: a new round starts with an empty list.
   */
  public function published(int $nid): void {
    $this->keyValue->get('meck_publish_checks_fixes')->delete((string) $nid);
  }

  /**
   * Mistakes that someone has put back, and that are still in a text.
   *
   * @return array<int, array{what: string, how: string}>
   */
  public function putBack(int $nid, string $key, string $text): array {
    $out = [];
    $plain = Rules::plain($text);
    foreach ($this->fixes($nid) as $fix) {
      if (empty($fix['undone']) || $fix['key'] !== $key || !in_array($fix['rule'], Editor::MISTAKES, TRUE)) {
        continue;
      }
      $before = Rules::plain((string) $fix['before']);
      if (mb_strlen($before) > 3 && preg_match('~(?<![\p{L}\p{N}])' . preg_quote($before, '~') . '(?![\p{L}\p{N}])~u', $plain)) {
        $out[] = self::mistake($fix);
      }
    }
    return $out;
  }

  /**
   * A mistake as a problem that stops the page.
   */
  public static function mistake(array $fix): array {
    return ['what' => sprintf('"%s" should be "%s"', Rules::plain($fix['before']), Rules::plain($fix['after'])), 'how' => $fix['reason']];
  }

  public function forget(int $nid): void {
    foreach (['approval', 'run', 'fixes', 'declined'] as $name) {
      $this->keyValue->get('meck_publish_checks_' . $name)->delete((string) $nid);
    }
  }

}
