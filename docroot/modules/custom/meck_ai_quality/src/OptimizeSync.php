<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\State\StateInterface;
use Drupal\meck_ai_core\Gate;

/**
 * Monthly findings from Acquia Optimize (first Sunday).
 *
 * One finding per page and kind (broken links, accessibility errors), never
 * one per issue, in the County AI Center (issue key = agent, kind, page). A
 * page Optimize no longer reports is resolved. Links that A10's own scan
 * already lists as open are left out. Nothing leaves Drupal.
 */
final class OptimizeSync {

  public function __construct(
    private readonly Optimize $optimize,
    private readonly Findings $findings,
    private readonly Gate $gate,
    private readonly Connection $database,
    private readonly StateInterface $state,
    private readonly PathValidatorInterface $pathValidator,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Whether the monthly run is due: the first Sunday of the month (site
   * time zone), not yet run this month, and Optimize is set up.
   */
  public function due(): bool {
    $now = (new \DateTimeImmutable('@' . $this->time->getCurrentTime()))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    return $now->format('w') === '0' && (int) $now->format('j') <= 7
      && $this->state->get('meck_ai_quality.optimize_month') !== $now->format('Y-m')
      && $this->optimize->configured();
  }

  /**
   * Reads Optimize and (with $save) saves the findings.
   *
   * @param bool $save
   *   FALSE: report only (nothing is saved).
   *
   * @return array{summary: string, lines: string[]}
   */
  public function run(bool $save, ?callable $log = NULL): array {
    $lines = [];
    $say = static function (string $l) use (&$lines, $log): void {
      $lines[] = $l;
      if ($log) {
        $log($l);
      }
    };
    if (!$this->optimize->configured()) {
      $say('Acquia Optimize is not set up: add $settings[\'meck_ai_optimize\'] (token, domain_id) to the secrets file.');
      return ['summary' => 'not set up', 'lines' => $lines];
    }
    $stats = ['pages_links' => 0, 'pages_a11y' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'resolved' => 0, 'already_listed' => 0];

    $groups = ['links' => [], 'a11y' => []];
    if ($this->gate->check('A10', 'optimize.read', [])[0]) {
      foreach ($this->optimize->deadLinks() as $link) {
        foreach ($this->optimize->linkPages($link['id']) as $page) {
          $path = $this->path((string) ($page['url'] ?? ''));
          if ($path === '') {
            continue;
          }
          $url = (string) ($link['url'] ?? '');
          if ($this->hasOwnFinding($path, $url)) {
            $stats['already_listed']++;
            continue;
          }
          $groups['links'][$path]['title'] = (string) ($page['title'] ?? '');
          $groups['links'][$path]['url'] = (string) $page['url'];
          $groups['links'][$path]['issues'][$url] = ['label' => $url, 'detail' => 'HTTP ' . ($link['status_code'] ?? '?')];
        }
      }
      $say(sprintf('Broken links: %d page(s).', count($groups['links'])));
    }
    else {
      $say('Broken links: skipped (A10 is off or may not read Optimize).');
    }
    if ($this->gate->check('A05', 'optimize.read', [])[0]) {
      foreach ($this->optimize->accessibilityChecks() as $check) {
        $name = (string) ($check['name'] ?? $check['title'] ?? ('Check ' . $check['id']));
        $wcag = trim(implode(' ', array_filter([(string) ($check['success_criteria'] ?? $check['criteria'] ?? ''), (string) ($check['abbr'] ?? '')])));
        foreach ($this->optimize->checkPages($check['id']) as $page) {
          $path = $this->path((string) ($page['url'] ?? ''));
          if ($path === '') {
            continue;
          }
          $groups['a11y'][$path]['title'] = (string) ($page['title'] ?? '');
          $groups['a11y'][$path]['url'] = (string) $page['url'];
          $groups['a11y'][$path]['issues'][(string) $check['id']] = ['label' => $name, 'detail' => $wcag];
        }
      }
      $say(sprintf('Accessibility errors: %d page(s).', count($groups['a11y'])));
    }
    else {
      $say('Accessibility: skipped (A05 is off or may not read Optimize).');
    }
    $stats['pages_links'] = count($groups['links']);
    $stats['pages_a11y'] = count($groups['a11y']);

    foreach (['links' => 'A10', 'a11y' => 'A05'] as $kind => $agent) {
      $rule = "optimize-$kind";
      // Pages with the most problems first.
      uasort($groups[$kind], static fn($a, $b) => count($b['issues']) <=> count($a['issues']));
      $seen = [];
      foreach ($groups[$kind] as $path => $g) {
        ksort($g['issues']);
        $key = Findings::key($agent, $rule, $path, '');
        $seen[] = $key;
        $signature = sha1(json_encode(array_keys($g['issues'])));
        $before = $this->findings->get($key);
        $old = $before ? (json_decode((string) $before['evidence'], TRUE) ?: []) : [];
        $action = match (TRUE) {
          !$before => 'new',
          ($old['signature'] ?? '') !== $signature || $before['status'] === 'resolved' => 'changed',
          default => 'same',
        };
        if (!$save) {
          $say(sprintf('  %-7s %-6s %s (%d)', $action, $kind, $path, count($g['issues'])));
          continue;
        }
        $this->findings->upsert([
          'issue_key' => $key, 'agent' => $agent, 'rule' => $rule, 'severity' => $kind === 'links' ? 'high' : 'serious',
          'page_url' => $path, 'nid' => $this->nid($path), 'target' => '',
          'evidence' => ['source' => 'Acquia Optimize', 'signature' => $signature, 'issues' => array_values($g['issues']), 'checked' => date('c')],
        ]);
        $stats[['new' => 'created', 'changed' => 'updated', 'same' => 'unchanged'][$action]]++;
      }
      // Pages Optimize no longer reports.
      if ($save) {
        $query = $this->database->select('meck_ai_finding', 'f')->fields('f', ['issue_key'])
          ->condition('agent', $agent)->condition('rule', $rule)->condition('status', 'open');
        if ($seen) {
          $query->condition('issue_key', $seen, 'NOT IN');
        }
        foreach ($query->execute()->fetchCol() as $key) {
          $this->findings->set($key, ['status' => 'resolved', 'last_seen' => $this->time->getCurrentTime()]);
          $stats['resolved']++;
        }
      }
    }
    if ($save) {
      $this->state->set('meck_ai_quality.optimize_month', (new \DateTimeImmutable('@' . $this->time->getCurrentTime()))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m'));
    }
    $summary = sprintf('%d page(s) with broken links, %d with accessibility errors; %d new, %d changed, %d unchanged, %d resolved, %d link(s) already listed by A10.', $stats['pages_links'], $stats['pages_a11y'], $stats['created'], $stats['updated'], $stats['unchanged'], $stats['resolved'], $stats['already_listed']);
    $say($summary);
    return ['summary' => $summary, 'lines' => $lines];
  }

  /**
   * Site path of a URL ('' for another site).
   */
  private function path(string $url): string {
    $parts = parse_url($url);
    if (!$parts || empty($parts['path'])) {
      return $url === '' ? '' : '/';
    }
    return rtrim($parts['path'], '/') ?: '/';
  }

  /**
   * Node ID for a path, or 0.
   */
  private function nid(string $path): int {
    try {
      $url = $this->pathValidator->getUrlIfValidWithoutAccessCheck($path);
      if ($url && $url->isRouted() && $url->getRouteName() === 'entity.node.canonical') {
        return (int) ($url->getRouteParameters()['node'] ?? 0);
      }
    }
    catch (\Throwable) {
    }
    return 0;
  }

  /**
   * Whether A10's own scan already lists this link on this page.
   */
  private function hasOwnFinding(string $path, string $url): bool {
    foreach (['link-broken', 'link-redirect'] as $rule) {
      $row = $this->findings->get(Findings::key('A10', $rule, $path, $url));
      if ($row && $row['status'] !== 'resolved') {
        return TRUE;
      }
    }
    return FALSE;
  }

}
