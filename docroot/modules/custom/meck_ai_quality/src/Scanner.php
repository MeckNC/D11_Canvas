<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Drupal\meck_ai_core\Gate;
use Drupal\node\NodeInterface;

/**
 * Runs A10 (links) and A05 (accessibility) over published pages.
 */
final class Scanner {

  public function __construct(
    private readonly PageFetcher $pages,
    private readonly LinkChecker $links,
    private readonly LinkFixer $fixer,
    private readonly Monday $monday,
    private readonly A11yChecker $a11y,
    private readonly Findings $findings,
    private readonly Gate $gate,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Published node IDs to scan.
   *
   * @return int[]
   */
  public function nids(array $nids = [], array $types = [], int $limit = 0): array {
    $query = $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 1)
      ->sort('changed', 'DESC');
    if ($nids) {
      $query->condition('nid', $nids, 'IN');
    }
    if ($types) {
      $query->condition('type', $types, 'IN');
    }
    if ($limit > 0) {
      $query->range(0, $limit);
    }
    return array_map('intval', array_values($query->execute()));
  }

  /**
   * Scans one page.
   *
   * @param array $o
   *   links, a11y, fix, ticket (booleans).
   *
   * @return array{page: string, lines: string[], counts: array<string, int>}
   */
  public function page(NodeInterface $node, array $o, ?callable $log = NULL): array {
    $counts = ['a11y' => 0, 'broken' => 0, 'redirect' => 0, 'error' => 0, 'fixed' => 0, 'tickets' => 0];
    $fetched = $this->pages->node($node);
    $page = $fetched['path'];
    $dom = PageFetcher::dom($fetched['html']);
    $lines = [];
    $context = ['entity_type' => 'node', 'entity_id' => $node->id(), 'revision_id' => $node->getRevisionId()];

    if (!empty($o['a11y']) && $this->gate->check('A05', 'site.read', $context)[0]) {
      $keys = [];
      foreach ($this->a11y->check($dom) as $f) {
        $key = Findings::key('A05', $f['rule'], $page, $f['target']);
        $keys[] = $key;
        $this->findings->upsert([
          'issue_key' => $key, 'agent' => 'A05', 'rule' => $f['rule'], 'severity' => $f['severity'],
          'page_url' => $page, 'nid' => $node->id(), 'target' => $f['target'],
          'evidence' => ['wcag' => $f['wcag'], 'what' => $f['evidence'], 'source' => 'meck_ai_quality deterministic scan', 'human_check' => 'Confirm with a person; automated checks are not a compliance result.'],
        ]);
        $counts['a11y']++;
      }
      $this->findings->resolveMissing('A05', $page, $keys);
      $this->gate->record('A05', 'site.read', 'scanned', $context + ['detail' => count($keys) . ' finding(s) on ' . $page]);
    }

    if (!empty($o['links']) && $this->gate->check('A10', 'links.check', $context)[0]) {
      $xpath = new \DOMXPath($dom);
      $anchors = $xpath->query('//main//a[@href]');
      if (!$anchors->length) {
        $anchors = $xpath->query('//body//a[@href][not(ancestor::header or ancestor::footer or ancestor::nav)]');
      }
      $base = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();
      $pageUrl = rtrim($base, '/') . $page;
      $keys = [];
      $fixes = [];
      $found = [];
      foreach ($anchors as $a) {
        /** @var \DOMElement $a */
        $href = trim($a->getAttribute('href'));
        if (!LinkChecker::checkable($href) || isset($found[$href])) {
          continue;
        }
        $r = $this->links->check($href, $pageUrl);
        if ($r['status'] === 'ok' || ($r['status'] === 'redirect' && $r['replacement'] === '')) {
          continue;
        }
        $rule = ['broken' => 'link-broken', 'error' => 'link-error', 'redirect' => 'link-redirect'][$r['status']];
        $severity = match ($r['status']) {
          'broken' => $r['internal'] ? 'high' : 'medium',
          'redirect' => 'low',
          default => 'low',
        };
        $key = Findings::key('A10', $rule, $page, $r['url']);
        $keys[] = $key;
        $found[$href] = [
          'key' => $key, 'rule' => $rule, 'result' => $r,
          'text' => mb_strimwidth(trim(preg_replace('/\s+/', ' ', $a->textContent)), 0, 120, '…'),
        ];
        $this->findings->upsert([
          'issue_key' => $key, 'agent' => 'A10', 'rule' => $rule, 'severity' => $severity,
          'page_url' => $page, 'nid' => $node->id(), 'target' => $r['url'],
          'evidence' => [
            'link_text' => $found[$href]['text'], 'href' => $href, 'status' => $r['status'], 'http' => $r['code'],
            'error' => $r['error'], 'chain' => $r['chain'], 'replacement' => $r['replacement'], 'replacement_evidence' => $r['evidence'],
            'checked' => date('c'),
          ],
        ]);
        $counts[$r['status']]++;
        if ($r['replacement'] !== '') {
          $fixes[$href] = $r['replacement'];
        }
        $lines[] = sprintf('  %-8s %s%s', strtoupper($r['status']), $r['url'], $r['replacement'] ? ' → ' . $r['replacement'] : ($r['error'] ? ' (' . $r['error'] . ')' : ''));
      }

      $fix = NULL;
      if (!empty($o['fix']) && $fixes) {
        $fix = $this->fixer->fix($node, $fixes);
        $lines[] = '  FIX      ' . $fix['note'];
        foreach ($fixes as $href => $new) {
          $this->findings->set($found[$href]['key'], [
            'fix' => json_encode(['from' => $href, 'to' => $new, 'applied' => $fix['applied'], 'revision_id' => $fix['revision_id'], 'fields' => $fix['fields'], 'note' => $fix['note']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'status' => $fix['applied'] ? 'fixed_draft' : 'open',
          ]);
        }
        $counts['fixed'] += $fix['applied'] ? count($fixes) : 0;
      }

      if (!empty($o['ticket'])) {
        foreach ($found as $href => $f) {
          if ($f['rule'] === 'link-error') {
            // Timeouts and server errors: a finding, not a ticket, until
            // they repeat (v3.1: confirm transient errors).
            continue;
          }
          $row = $this->findings->get($f['key']);
          $justFixed = $fix && $fix['applied'] && isset($fixes[$href]);
          // One ticket per issue; later scans add to it only when something
          // changed (a fix was saved), not on every run.
          if (!$row || (ctype_digit((string) $row['ticket']) && !$justFixed)) {
            continue;
          }
          $fixInfo = $row['fix'] ? json_decode($row['fix'], TRUE) : NULL;
          $res = $this->monday->upsert((string) $row['ticket'], $this->ticketName($node, $f), $this->ticketBody($node, $pageUrl, $href, $f, $fixInfo), $context);
          $this->findings->set($f['key'], ['ticket' => $res['ok'] ? $res['item'] : mb_substr($res['note'], 0, 255)]);
          if ($res['ok']) {
            $counts['tickets']++;
          }
          elseif ($log && $counts['tickets'] === 0) {
            $lines[] = '  TICKET   ' . $res['note'];
          }
        }
      }
      $this->findings->resolveMissing('A10', $page, $keys);
      $this->gate->record('A10', 'links.check', 'scanned', $context + ['detail' => count($found) . ' problem link(s) on ' . $page]);
    }
    if ($log) {
      $log(sprintf('%s (node %d): %d accessibility, %d broken, %d redirect, %d error, %d fixed in draft, %d ticket(s)', $page, $node->id(), $counts['a11y'], $counts['broken'], $counts['redirect'], $counts['error'], $counts['fixed'], $counts['tickets']));
      foreach ($lines as $line) {
        $log($line);
      }
    }
    return ['page' => $page, 'lines' => $lines, 'counts' => $counts];
  }

  /**
   * Ticket title.
   */
  private function ticketName(NodeInterface $node, array $f): string {
    $kind = $f['rule'] === 'link-broken' ? 'Broken link' : 'Outdated link (redirects)';
    return sprintf('[%s] %s: %s', $kind, $node->label(), $f['result']['url']);
  }

  /**
   * Ticket text (Monday updates take simple HTML).
   */
  private function ticketBody(NodeInterface $node, string $pageUrl, string $href, array $f, ?array $fix): string {
    $r = $f['result'];
    $e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
    $site = (string) \Drupal::config('system.site')->get('name');
    $out = '<p><strong>' . ($f['rule'] === 'link-broken' ? 'Broken link' : 'Link that redirects') . '</strong> found by the County AI website QA agent (A10), ' . \Drupal\meck_component_base\ApDate::date(time()) . ', ' . \Drupal\meck_component_base\ApDate::time(time()) . '.</p><ul>';
    $out .= '<li>Site: ' . $e($site) . '</li>';
    $out .= '<li>Page: <a href="' . $e($pageUrl) . '">' . $e($node->label()) . '</a> (node ' . (int) $node->id() . ')</li>';
    $out .= '<li>Link text: "' . $e($f['text']) . '"</li>';
    $out .= '<li>Link: <a href="' . $e($r['url']) . '">' . $e($r['url']) . '</a></li>';
    $out .= '<li>Result: ' . $e($r['status'] === 'broken' ? 'not found' : $r['status']) . ($r['code'] ? ' (HTTP ' . (int) $r['code'] . ')' : '') . ($r['error'] ? ', ' . $e($r['error']) : '') . '</li>';
    if ($r['chain']) {
      $out .= '<li>Checked: ' . $e(implode(' → ', array_map(static fn($h) => $h['code'] . ' ' . $h['url'], $r['chain']))) . '</li>';
    }
    $out .= '</ul>';
    if ($fix && !empty($fix['applied'])) {
      $review = Url::fromRoute('entity.node.latest_version', ['node' => $node->id()], ['absolute' => TRUE])->toString();
      $out .= '<p><strong>What was changed:</strong> the link was replaced in a <strong>draft</strong> of the page (revision ' . (int) $fix['revision_id'] . ', field ' . $e(implode(', ', $fix['fields'])) . '):<br>' . $e($fix['from']) . '<br>→ ' . $e($fix['to']) . '</p>';
      $out .= '<p><strong>Why:</strong> ' . $e($r['evidence']) . '</p>';
      $out .= '<p><strong>Next step for a person:</strong> review the draft (<a href="' . $e($review) . '">latest version</a>) and publish it. The live page still has the old link until then.</p>';
    }
    elseif ($fix) {
      $out .= '<p><strong>Replacement found but not applied:</strong> ' . $e($fix['to']) . '. ' . $e($fix['note']) . '</p><p><strong>Why this replacement:</strong> ' . $e($r['evidence']) . '</p>';
    }
    elseif ($r['replacement'] !== '') {
      $out .= '<p><strong>Suggested replacement:</strong> ' . $e($r['replacement']) . ' (' . $e($r['evidence']) . '). Not applied: fixes were not turned on for this scan.</p>';
    }
    else {
      $out .= '<p><strong>No replacement:</strong> there is no redirect or other evidence for a new address, so nothing was changed. A person needs to find the right link or remove it.</p>';
    }
    $out .= '<p><small>Issue key ' . $e($f['key']) . '. A later scan adds to this item instead of making a new one.</small></p>';
    return $out;
  }

}
