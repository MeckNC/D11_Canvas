<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;

/**
 * Findings store, one row per issue key (repeat scans update, not add).
 */
final class Findings {

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
  ) {}

  /**
   * The stable issue key (v3.1 dedup key).
   */
  public static function key(string $agent, string $rule, string $page, string $target): string {
    return sha1(implode('|', [$agent, $rule, $page, $target]));
  }

  /**
   * Adds or refreshes a finding; returns the stored row (as an array).
   */
  public function upsert(array $f): array {
    $now = $this->time->getCurrentTime();
    $key = $f['issue_key'];
    $row = $this->database->select('meck_ai_finding', 'f')->fields('f')->condition('issue_key', $key)->execute()->fetchAssoc();
    $fields = [
      'agent' => $f['agent'],
      'rule' => $f['rule'],
      'severity' => $f['severity'],
      'page_url' => mb_substr($f['page_url'], 0, 2048),
      'nid' => (int) ($f['nid'] ?? 0),
      'target' => mb_substr((string) ($f['target'] ?? ''), 0, 2048),
      'evidence' => is_string($f['evidence'] ?? NULL) ? $f['evidence'] : json_encode($f['evidence'] ?? NULL, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
      'last_seen' => $now,
    ];
    if ($row) {
      // A finding seen again after it was resolved opens again; a fix
      // waiting in a draft stays as it is.
      if ($row['status'] === 'resolved') {
        $fields['status'] = 'open';
      }
      $this->database->update('meck_ai_finding')->fields($fields)->condition('issue_key', $key)->execute();
    }
    else {
      $fields += ['issue_key' => $key, 'status' => 'open', 'first_seen' => $now, 'fix' => NULL, 'ticket' => ''];
      $this->database->insert('meck_ai_finding')->fields($fields)->execute();
    }
    return $this->database->select('meck_ai_finding', 'f')->fields('f')->condition('issue_key', $key)->execute()->fetchAssoc();
  }

  /**
   * A finding by issue key, or NULL.
   */
  public function get(string $key): ?array {
    return $this->database->select('meck_ai_finding', 'f')->fields('f')->condition('issue_key', $key)->execute()->fetchAssoc() ?: NULL;
  }

  /**
   * Updates fields of a finding.
   */
  public function set(string $key, array $fields): void {
    $this->database->update('meck_ai_finding')->fields($fields)->condition('issue_key', $key)->execute();
  }

  /**
   * Marks an agent's open findings (and fixes waiting in drafts) on a page
   * resolved when not seen now (fixed, or the draft was published).
   *
   * @param string[] $seen
   *   Issue keys found on this scan of the page.
   *
   * @return int
   *   How many were resolved.
   */
  public function resolveMissing(string $agent, string $page, array $seen): int {
    $query = $this->database->update('meck_ai_finding')
      ->fields(['status' => 'resolved', 'last_seen' => $this->time->getCurrentTime()])
      ->condition('agent', $agent)
      ->condition('page_url', $page)
      ->condition('status', ['open', 'fixed_draft'], 'IN');
    if ($seen) {
      $query->condition('issue_key', $seen, 'NOT IN');
    }
    return (int) $query->execute();
  }

}
