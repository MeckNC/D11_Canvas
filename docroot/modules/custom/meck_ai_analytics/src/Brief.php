<?php

declare(strict_types=1);

namespace Drupal\meck_ai_analytics;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\meck_ai_core\Gate;
use Drupal\meck_ai_quality\Speed;
use Drupal\meck_page_feedback\FeedbackStorage;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;

/**
 * Makes and keeps the monthly brief (A11).
 */
class Brief {

  public const AGENT = Writer::AGENT;
  public const TABLE = 'meck_ai_brief';

  /**
   * Pages for each department.
   */
  public const PAGES = 3;

  /**
   * Google's numbers for a month are final about two days after it ends.
   */
  private const DAY = 3;

  public function __construct(
    private readonly Connection $database,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AliasManagerInterface $aliasManager,
    private readonly TimeInterface $time,
    private readonly Gate $gate,
    private readonly Speed $speed,
    private readonly Google $google,
    private readonly Writer $writer,
  ) {}

  /**
   * A path the way briefs compare them: lower case, no last slash.
   */
  public static function path(string $path): string {
    $path = rawurldecode((string) strtok($path === '' ? '/' : $path, '?#'));
    return '/' . mb_strtolower(trim($path, '/'));
  }

  /**
   * Last month, "2026-11".
   */
  public function lastMonth(): string {
    return date('Y-m', strtotime(date('Y-m-01', $this->time->getCurrentTime()) . ' -1 month'));
  }

  /**
   * Saved months, newest first.
   *
   * @return string[]
   */
  public function months(): array {
    return $this->database->select(self::TABLE, 'b')->fields('b', ['month'])->orderBy('month', 'DESC')->execute()->fetchCol();
  }

  /**
   * One saved brief, or NULL.
   */
  public function load(string $month): ?array {
    $data = $this->database->select(self::TABLE, 'b')->fields('b', ['data'])->condition('month', $month)->execute()->fetchField();
    return $data ? json_decode((string) $data, TRUE) : NULL;
  }

  /**
   * Whether last month's brief is due.
   */
  public function due(): bool {
    $now = $this->time->getCurrentTime();
    return (int) date('j', $now) >= self::DAY && (int) date('G', $now) >= 5 && $this->load($this->lastMonth()) === NULL;
  }

  /**
   * Makes and saves a month's brief.
   *
   * @param bool $wait
   *   In the first week, throw when Google does not answer, so the next run
   *   tries again. Otherwise the brief is made without its numbers.
   *
   * @throws \RuntimeException
   */
  public function make(string $month = '', bool $wait = FALSE): array {
    foreach (['analytics.read', 'findings.write'] as $tool) {
      $this->gate->require(self::AGENT, $tool);
    }
    $month = $month !== '' ? $month : $this->lastMonth();
    $host = $this->speed->host();
    $brief = ['month' => $month, 'made' => $this->time->getCurrentTime(), 'host' => $host, 'google' => '', 'people' => [], 'tasks' => [], 'departments' => [], 'said' => [], 'comments' => 0, 'changed' => [], 'ai' => FALSE];
    $pages = [];

    // Google Analytics totals.
    try {
      if ($host === '') {
        throw new \RuntimeException('This site has no live address yet.');
      }
      foreach ($this->google->pages($host, $month) as $path => $p) {
        $pages[$path] = ['users' => $p['users']['month'], 'before' => $p['users']['before'], 'year' => $p['users']['year'], 'bounce' => $p['bounce']];
      }
      foreach ($this->google->searches($host, $month) as $path => $terms) {
        if (isset($pages[$path])) {
          $pages[$path]['searches'] = $terms;
        }
      }
      foreach ($this->tasks() as $task) {
        $result = $this->google->task($task, $host, $month);
        $row = ['label' => $task['label'], 'department' => $task['department'], 'start' => $task['start']] + $result;
        $brief['tasks'][] = $row;
        [$at, $path] = Google::address($task['start'], $host);
        // A task that starts on another County site has its own page entry.
        $id = $at === $host ? $path : "https://$at$path";
        $pages[$id]['tasks'][] = $row;
        $pages[$id]['users'] ??= $result['starts']['month'];
        $pages[$id]['department'] = $task['department'];
      }
    }
    catch (\Throwable $e) {
      if ($wait && (int) date('j', $this->time->getCurrentTime()) < 7) {
        throw new \RuntimeException('Google Analytics: ' . $e->getMessage(), 0, $e);
      }
      $brief['google'] = $e->getMessage();
      // No half set of numbers.
      $pages = [];
      $brief['tasks'] = [];
    }

    $from = strtotime("$month-01 00:00:00");
    $to = strtotime("$month-01 00:00:00 +1 month");
    $comments = $this->feedback($pages, $from, $to);
    $this->broken($pages, $from, $to, $host);

    // Pages with two signs or more, most people first.
    $listed = [];
    foreach ($pages as $path => $p) {
      $signs = Signals::of($p);
      if (count($signs) >= 2) {
        $listed[$path] = ['signs' => $signs, 'people' => max(array_column($signs, 'people'))] + $p;
      }
    }
    uasort($listed, static fn($a, $b) => $b['people'] <=> $a['people']);
    $ai = $this->writer->ready();
    $brief['ai'] = $ai;
    foreach ($listed as $path => $p) {
      $node = str_starts_with($path, '/') ? $this->node($path) : NULL;
      $department = ($p['department'] ?? '') ?: $this->department($node);
      if (count($brief['departments'][$department] ?? []) >= self::PAGES) {
        continue;
      }
      $title = $node ? (string) $node->label() : ($p['tasks'][0]['label'] ?? $path);
      $facts = array_values(array_column($p['signs'], 'text'));
      if ($p['users'] ?? 0) {
        array_unshift($facts, sprintf('%s people visited this page.', number_format($p['users'])));
      }
      $words = $ai ? $this->writer->page($title, $facts, $comments[$path] ?? []) : ['themes' => [], 'reason' => '', 'try' => '', 'tell' => ''];
      $brief['departments'][$department][] = [
        'path' => $path,
        'nid' => $node ? (int) $node->id() : 0,
        'title' => $title,
        'users' => (int) ($p['users'] ?? 0),
        'facts' => $facts,
        'no' => (int) ($p['no'] ?? 0),
        'answers' => (int) ($p['yes'] ?? 0) + (int) ($p['no'] ?? 0),
        'comments' => count($comments[$path] ?? []),
        'themes' => $words['themes'],
        'reason' => $words['reason'],
        // The advice always stands, with or without AI.
        'try' => $words['try'] !== '' ? $words['try'] : reset($p['signs'])['try'],
        'tell' => $words['tell'],
      ];
    }
    ksort($brief['departments']);
    $all = array_merge([], ...array_values($comments));
    $brief['comments'] = count($all);
    $brief['said'] = $ai ? $this->writer->themes($all) : [];
    foreach (['month' => 'users', 'before' => 'before', 'year' => 'year'] as $when => $column) {
      $brief['people'][$when] = array_sum(array_column($pages, $column));
    }
    $brief['changed'] = $this->changed($brief, $pages);

    $this->database->merge(self::TABLE)->key('month', $month)->fields([
      'made' => $brief['made'],
      'data' => json_encode($brief, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
    ])->execute();
    $this->gate->record(self::AGENT, 'findings.write', 'made', ['detail' => "Brief for $month: " . array_sum(array_map('count', $brief['departments'])) . ' page(s)']);
    return $brief;
  }

  /**
   * The tasks that are turned on.
   */
  public function tasks(): array {
    return array_values(array_filter((array) $this->configFactory->get('meck_ai_analytics.settings')->get('tasks'), static fn($t) => !empty($t['on']) && !empty($t['start']) && !empty($t['finish'])));
  }

  /**
   * Adds the month's answers to the pages; returns the comments by path.
   */
  private function feedback(array &$pages, int $from, int $to): array {
    $comments = [];
    if (!$this->database->schema()->tableExists('meck_page_feedback')) {
      return $comments;
    }
    foreach ($this->database->query('SELECT path, helpful, reasons, comment FROM {meck_page_feedback} WHERE created >= :a AND created < :b', [':a' => $from, ':b' => $to]) as $row) {
      $path = self::path((string) $row->path);
      $pages[$path] ??= [];
      $pages[$path]['yes'] = ($pages[$path]['yes'] ?? 0) + (int) $row->helpful;
      $pages[$path]['no'] = ($pages[$path]['no'] ?? 0) + 1 - (int) $row->helpful;
      foreach (FeedbackStorage::reasonLabels((string) $row->reasons) as $label) {
        $pages[$path]['reasons'][$label] = ($pages[$path]['reasons'][$label] ?? 0) + 1;
      }
      if (trim((string) $row->comment) !== '') {
        $comments[$path][] = (string) $row->comment;
      }
    }
    return $comments;
  }

  /**
   * Adds the missing pages that this site's own pages linked to.
   */
  private function broken(array &$pages, int $from, int $to, string $host): void {
    if (!$this->database->schema()->tableExists('meck_404_hit')) {
      return;
    }
    foreach ($this->database->query('SELECT referrer, path, COUNT(*) AS n FROM {meck_404_hit} WHERE created >= :a AND created < :b AND ref_type = 1 GROUP BY referrer, path', [':a' => $from, ':b' => $to]) as $row) {
      $path = self::path((string) parse_url((string) $row->referrer, PHP_URL_PATH));
      $pages[$path]['broken'][$row->path] = ($pages[$path]['broken'][$row->path] ?? 0) + (int) $row->n;
    }
  }

  /**
   * The page at a path, when it is on this site.
   */
  private function node(string $path): ?NodeInterface {
    $internal = $path === '/' ? (string) $this->configFactory->get('system.site')->get('page.front') : $this->aliasManager->getPathByAlias($path);
    $node = preg_match('~^/node/(\d+)$~', $internal, $m) ? $this->entityTypeManager->getStorage('node')->load($m[1]) : NULL;
    return $node instanceof NodeInterface ? $node : NULL;
  }

  /**
   * A page's department, or this site's name.
   */
  private function department(?NodeInterface $node): string {
    foreach (['field_department', 'field_departments'] as $field) {
      if ($node?->hasField($field) && !$node->get($field)->isEmpty()) {
        $label = $node->get($field)->entity?->label();
        if ($label) {
          return (string) $label;
        }
      }
    }
    return (string) $this->configFactory->get('system.site')->get('name') ?: 'This site';
  }

  /**
   * What happened to the pages and tasks in the brief before this one.
   *
   * @return string[]
   */
  private function changed(array $brief, array $pages): array {
    $before = $this->load(date('Y-m', strtotime($brief['month'] . '-01 -1 month')));
    if (!$before) {
      return [];
    }
    $out = [];
    $rate = static fn(array $t): ?float => $t['starts']['month'] >= Signals::MIN_PEOPLE ? $t['finishes']['month'] / $t['starts']['month'] : NULL;
    $old = array_column($before['tasks'], NULL, 'label');
    foreach ($brief['tasks'] as $task) {
      $now = $rate($task);
      $then = isset($old[$task['label']]) ? $rate($old[$task['label']]) : NULL;
      if ($now !== NULL && $then !== NULL && abs($now - $then) >= 0.05) {
        $out[] = sprintf('%s: %d%% clicked through, %s from %d%%.', $task['label'], round(100 * $now), $now > $then ? 'up' : 'down', round(100 * $then));
      }
    }
    foreach ($before['departments'] as $list) {
      foreach ($list as $page) {
        $p = $pages[$page['path']] ?? [];
        $answers = ($p['yes'] ?? 0) + ($p['no'] ?? 0);
        if ($page['answers'] >= Signals::MIN_ANSWERS && $answers >= Signals::MIN_ANSWERS) {
          $now = round(100 * $p['no'] / $answers);
          $then = round(100 * $page['no'] / $page['answers']);
          if (abs($now - $then) >= 5) {
            $out[] = sprintf('%s: %d%% said the page did not help, %s from %d%%.', $page['title'], $now, $now > $then ? 'up' : 'down', $then);
          }
        }
      }
    }
    return $out;
  }

}
