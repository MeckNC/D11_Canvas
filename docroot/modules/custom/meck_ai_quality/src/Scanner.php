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
   *   links, a11y, fix (booleans).
   *
   * @return array{page: string, lines: string[], counts: array<string, int>}
   */
  public function page(NodeInterface $node, array $o, ?callable $log = NULL): array {
    $counts = ['a11y' => 0, 'broken' => 0, 'redirect' => 0, 'error' => 0, 'fixed' => 0];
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

      $this->findings->resolveMissing('A10', $page, $keys);
      $this->gate->record('A10', 'links.check', 'scanned', $context + ['detail' => count($found) . ' problem link(s) on ' . $page]);
    }
    if ($log) {
      $log(sprintf('%s (node %d): %d accessibility, %d broken, %d redirect, %d error, %d fixed in draft', $page, $node->id(), $counts['a11y'], $counts['broken'], $counts['redirect'], $counts['error'], $counts['fixed']));
      foreach ($lines as $line) {
        $log($line);
      }
    }
    return ['page' => $page, 'lines' => $lines, 'counts' => $counts];
  }

}
