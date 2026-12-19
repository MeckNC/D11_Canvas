<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\meck_ai_core\Gate;
use Drupal\meck_component_base\ApDate;

/**
 * Monthly Monday.com tickets from Acquia Optimize (first Sunday).
 *
 * One Monday item per page and kind (broken links, accessibility errors),
 * never one per issue, so a link on 40 pages does not make 40 items in one
 * place and one page with 12 problems makes one item. Duplicates are
 * avoided with the findings store (issue key = agent, kind, page):
 * - a page with no item gets a new item;
 * - a page whose problems are the same as last month gets nothing;
 * - a page whose problems changed, or that came back, gets an update on
 *   its existing item;
 * - a page Optimize no longer reports is resolved, with a short update on
 *   its item.
 * Links that already have their own A10 ticket are left out.
 */
final class OptimizeSync {

  public function __construct(
    private readonly Optimize $optimize,
    private readonly Monday $monday,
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
   * Reads Optimize and (with $tickets) writes Monday items.
   *
   * @param bool $tickets
   *   FALSE: report only (nothing is written to Monday or the findings).
   *
   * @return array{summary: string, lines: string[]}
   */
  public function run(bool $tickets, ?callable $log = NULL): array {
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
    $budget = (int) $this->optimize->setting('max_tickets', 100);
    $stats = ['pages_links' => 0, 'pages_a11y' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'resolved' => 0, 'skipped_ticketed' => 0, 'failed' => 0];

    $groups = ['links' => [], 'a11y' => []];
    if ($this->gate->check('A10', 'optimize.read', [])[0]) {
      foreach ($this->optimize->deadLinks() as $link) {
        foreach ($this->optimize->linkPages($link['id']) as $page) {
          $path = $this->path((string) ($page['url'] ?? ''));
          if ($path === '') {
            continue;
          }
          $url = (string) ($link['url'] ?? '');
          if ($this->hasOwnTicket($path, $url)) {
            $stats['skipped_ticketed']++;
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
      // Pages with the most problems first, so the ticket limit keeps the
      // worst ones.
      uasort($groups[$kind], static fn($a, $b) => count($b['issues']) <=> count($a['issues']));
      $seen = [];
      foreach ($groups[$kind] as $path => $g) {
        ksort($g['issues']);
        $key = Findings::key($agent, $rule, $path, '');
        $seen[] = $key;
        $signature = sha1(json_encode(array_keys($g['issues'])));
        $before = $this->findings->get($key);
        $old = $before ? (json_decode((string) $before['evidence'], TRUE) ?: []) : [];
        $item = $before && ctype_digit((string) $before['ticket']) ? (string) $before['ticket'] : '';
        $action = match (TRUE) {
          $item === '' => 'create',
          ($old['signature'] ?? '') !== $signature || $before['status'] === 'resolved' => 'update',
          default => 'none',
        };
        if (!$tickets) {
          $say(sprintf('  %-7s %-6s %s (%d)', $action === 'none' ? 'same' : $action, $kind, $path, count($g['issues'])));
          continue;
        }
        $this->findings->upsert([
          'issue_key' => $key, 'agent' => $agent, 'rule' => $rule, 'severity' => $kind === 'links' ? 'high' : 'serious',
          'page_url' => $path, 'nid' => $this->nid($path), 'target' => '',
          'evidence' => ['source' => 'Acquia Optimize', 'signature' => $signature, 'issues' => array_values($g['issues']), 'checked' => date('c')],
        ]);
        if ($action === 'none') {
          $stats['unchanged']++;
          continue;
        }
        if ($budget <= 0) {
          continue;
        }
        $res = $this->monday->upsert($item, $this->name($kind, $g, $path), $this->body($kind, $g, $path, $action, $old), ['detail' => 'Acquia Optimize ' . $kind], $agent);
        $budget--;
        if ($res['ok']) {
          $this->findings->set($key, ['ticket' => $res['item']]);
          $stats[$action === 'create' ? 'created' : 'updated']++;
        }
        else {
          $stats['failed']++;
          $say('  Monday: ' . $res['note']);
        }
      }
      // Pages Optimize no longer reports.
      if ($tickets) {
        $query = $this->database->select('meck_ai_finding', 'f')->fields('f')
          ->condition('agent', $agent)->condition('rule', $rule)->condition('status', 'open');
        if ($seen) {
          $query->condition('issue_key', $seen, 'NOT IN');
        }
        foreach ($query->execute()->fetchAllAssoc('issue_key') as $key => $row) {
          $row = (array) $row;
          $this->findings->set($key, ['status' => 'resolved', 'last_seen' => $this->time->getCurrentTime()]);
          $stats['resolved']++;
          if (ctype_digit((string) $row['ticket']) && $budget > 0) {
            $this->monday->upsert((string) $row['ticket'], '', '<p><strong>No longer reported</strong> by Acquia Optimize as of ' . ApDate::date($this->time->getCurrentTime()) . ' (' . htmlspecialchars($row['page_url']) . '). Close this item if a person agrees.</p>', ['detail' => 'Acquia Optimize resolved'], $agent);
            $budget--;
          }
        }
      }
    }
    if ($tickets) {
      $this->state->set('meck_ai_quality.optimize_month', (new \DateTimeImmutable('@' . $this->time->getCurrentTime()))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m'));
    }
    $summary = sprintf('%d page(s) with broken links, %d with accessibility errors; %d item(s) created, %d updated, %d unchanged (no duplicate), %d resolved, %d link(s) left out (own ticket), %d failed.', $stats['pages_links'], $stats['pages_a11y'], $stats['created'], $stats['updated'], $stats['unchanged'], $stats['resolved'], $stats['skipped_ticketed'], $stats['failed']);
    if ($budget <= 0 && $tickets) {
      $summary .= ' Ticket limit reached; the rest come next month or with drush meck-ai:optimize --ticket.';
    }
    $say($summary);
    return ['summary' => $summary, 'lines' => $lines];
  }

  /**
   * Monday item name.
   */
  private function name(string $kind, array $g, string $path): string {
    $what = $kind === 'links' ? 'Broken links' : 'Accessibility errors';
    $title = $g['title'] !== '' ? $g['title'] : $path;
    return sprintf('[%s] %s (%d)', $what, $title, count($g['issues']));
  }

  /**
   * Monday update text (AP style).
   */
  private function body(string $kind, array $g, string $path, string $action, array $old): string {
    $e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
    $site = (string) \Drupal::config('system.site')->get('name');
    $now = $this->time->getCurrentTime();
    $intro = match ($action) {
      'create' => 'found by Acquia Optimize',
      default => 'changed since the last report',
    };
    $out = '<p><strong>' . ($kind === 'links' ? 'Broken links' : 'Accessibility errors') . '</strong> ' . $intro . ', monthly report of ' . $e(ApDate::date($now)) . '.</p><ul>';
    $out .= '<li>Site: ' . $e($site) . '</li>';
    $out .= '<li>Page: <a href="' . $e($g['url']) . '">' . $e($g['title'] !== '' ? $g['title'] : $path) . '</a></li>';
    $nid = $this->nid($path);
    if ($nid) {
      $edit = Url::fromRoute('entity.node.edit_form', ['node' => $nid], ['absolute' => TRUE])->toString();
      $out .= '<li>Edit: <a href="' . $e($edit) . '">' . $e($edit) . '</a> (see "Page check" on the form)</li>';
    }
    $out .= '</ul><p><strong>' . count($g['issues']) . ' problem(s):</strong></p><ul>';
    $oldLabels = array_column($old['issues'] ?? [], 'label');
    foreach ($g['issues'] as $issue) {
      $new = $action !== 'create' && !in_array($issue['label'], $oldLabels, TRUE);
      $out .= '<li>' . ($new ? '<strong>New:</strong> ' : '') . $e($issue['label']) . ($issue['detail'] !== '' ? ' (' . $e($issue['detail']) . ')' : '') . '</li>';
    }
    $out .= '</ul>';
    $gone = array_diff($oldLabels, array_column($g['issues'], 'label'));
    if ($action !== 'create' && $gone) {
      $out .= '<p><strong>Fixed since last time:</strong> ' . $e(implode('; ', $gone)) . '</p>';
    }
    $out .= $kind === 'links'
      ? '<p><strong>Next step:</strong> replace or remove each link and publish. A10 may already have saved a draft with a fix; check the latest version first.</p>'
      : '<p><strong>Next step:</strong> fix each problem in the page content, or send theme problems (headers, menus, footers on every page) to Web Services.</p>';
    $out .= '<p><small>One item per page; next month adds to this item only if something changed.</small></p>';
    return $out;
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
   * Whether A10's own scan already ticketed this link on this page.
   */
  private function hasOwnTicket(string $path, string $url): bool {
    foreach (['link-broken', 'link-redirect'] as $rule) {
      $row = $this->findings->get(Findings::key('A10', $rule, $path, $url));
      if ($row && ctype_digit((string) $row['ticket']) && $row['status'] !== 'resolved') {
        return TRUE;
      }
    }
    return FALSE;
  }

}
