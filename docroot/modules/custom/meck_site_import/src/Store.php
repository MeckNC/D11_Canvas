<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Session\AccountInterface;

/**
 * Keeps what was brought over, and what the reviewer said.
 */
final class Store {

  public const NEW = 'new';
  public const APPROVED = 'approved';
  public const WORK = 'work';

  public const LABELS = [
    self::NEW => 'To review',
    self::APPROVED => 'Approved',
    self::WORK => 'Needs work',
  ];

  private const LISTS = ['map', 'notes', 'missing'];

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
  ) {}

  /**
   * The pages of a site, in order of address.
   *
   * @return array<int, array>
   *   Rows by the page's number on the live site.
   */
  public function pages(string $site): array {
    $out = [];
    foreach ($this->database->select('meck_site_import', 'm')->fields('m')->condition('site', $site)->orderBy('path')->execute() as $r) {
      $out[(int) $r->old_nid] = self::read((array) $r);
    }
    return $out;
  }

  public function page(string $site, int $old_nid): ?array {
    $r = $this->database->select('meck_site_import', 'm')->fields('m')->condition('site', $site)->condition('old_nid', $old_nid)->execute()->fetchAssoc();
    return $r ? self::read($r) : NULL;
  }

  /**
   * How many pages of each site are in each state.
   *
   * @return array<string, array<string, int>>
   *   Counts by site and state.
   */
  public function counts(): array {
    $out = [];
    foreach ($this->database->query('SELECT [site], [status], COUNT(*) AS [n] FROM {meck_site_import} GROUP BY [site], [status] ORDER BY [site]') as $r) {
      $out[$r->site][$r->status] = (int) $r->n;
    }
    return $out;
  }

  /**
   * Saves a page that was brought over. It is to be reviewed (again).
   */
  public function imported(string $site, int $old_nid, array $row): void {
    foreach (self::LISTS as $k) {
      $row[$k] = json_encode($row[$k] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
    $this->database->merge('meck_site_import')
      ->keys(['site' => $site, 'old_nid' => $old_nid])
      ->fields($row + ['status' => self::NEW, 'imported' => $this->time->getRequestTime()])
      ->execute();
  }

  /**
   * Saves what the reviewer said.
   */
  public function review(string $site, int $old_nid, string $status, string $comment, AccountInterface $account): void {
    if (!isset(self::LABELS[$status])) {
      throw new \InvalidArgumentException("Unknown state $status.");
    }
    $this->database->update('meck_site_import')
      ->condition('site', $site)->condition('old_nid', $old_nid)
      ->fields(['status' => $status, 'comment' => trim($comment), 'uid' => (int) $account->id(), 'reviewed' => $this->time->getRequestTime()])
      ->execute();
  }

  /**
   * Notes the newest version the tool itself saved.
   */
  public function saved(string $site, int $old_nid, int $vid): void {
    $this->database->update('meck_site_import')
      ->condition('site', $site)->condition('old_nid', $old_nid)
      ->fields(['vid' => $vid])
      ->execute();
  }

  public function forget(string $site, int $old_nid): void {
    $this->database->delete('meck_site_import')->condition('site', $site)->condition('old_nid', $old_nid)->execute();
  }

  private static function read(array $r): array {
    foreach (self::LISTS as $k) {
      $r[$k] = json_decode((string) $r[$k], TRUE) ?: [];
    }
    return $r;
  }

}
