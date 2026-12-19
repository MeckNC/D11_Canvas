<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\DestructableInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Url;
use Drupal\meck_ai_core\Gate;
use Drupal\node\NodeInterface;

/**
 * Checks a page when it is saved (Dec. 19, 2026).
 *
 * Accessibility (A05) runs during the save: it needs no network, takes a
 * fraction of a second, and the editor sees the result right away. Links
 * (A10) are checked after the response has gone to the browser, so saving
 * stays fast. Results are kept per node (key-value "meck_ai_quality_check")
 * and shown in "Page check" on the edit form. Nothing here changes content
 * or makes tickets; the scheduled scans do that.
 */
final class SaveCheck implements DestructableInterface {

  /**
   * Most links checked per save.
   */
  private const MAX_LINKS = 60;

  /**
   * Nodes waiting for a link check after this request.
   *
   * @var array<int, int>
   *   Revision IDs by node ID.
   */
  private array $pending = [];

  public function __construct(
    private readonly PageFetcher $pages,
    private readonly LinkChecker $links,
    private readonly A11yChecker $a11y,
    private readonly Gate $gate,
    private readonly KeyValueFactoryInterface $keyValue,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TimeInterface $time,
  ) {}

  /**
   * After a node is saved: accessibility now, links after the response.
   *
   * @return array|null
   *   The stored result, or NULL when A05 is off.
   */
  public function onSave(NodeInterface $node): ?array {
    $result = $this->run($node, FALSE);
    if ($this->gate->check('A10', 'links.check', $this->context($node))[0]) {
      $this->pending[(int) $node->id()] = (int) $node->getRevisionId();
      $result['links_pending'] = TRUE;
    }
    $this->store($node, $result);
    return $result;
  }

  /**
   * Runs the checks on a node (saved or not).
   *
   * @return array{time: int, vid: int, a11y: array|null, links: array|null, links_pending: bool, notes: string[]}
   */
  public function run(NodeInterface $node, bool $withLinks): array {
    $context = $this->context($node);
    $result = ['time' => $this->time->getCurrentTime(), 'vid' => (int) $node->getRevisionId(), 'a11y' => NULL, 'links' => NULL, 'links_pending' => FALSE, 'notes' => []];
    try {
      $dom = PageFetcher::dom($this->pages->render($node));
    }
    catch (\Throwable $e) {
      $result['notes'][] = 'The page could not be rendered for checking: ' . mb_strimwidth($e->getMessage(), 0, 150, '…');
      return $result;
    }
    if ($this->gate->check('A05', 'site.read', $context)[0]) {
      // Page-level rules (h1, lang) belong to the full page, not this
      // render of the content alone.
      $result['a11y'] = array_values(array_filter($this->a11y->check($dom), static fn($f) => !in_array($f['rule'], ['page-h1', 'page-h1-multiple', 'html-lang', 'duplicate-id'], TRUE)));
    }
    if ($withLinks && $this->gate->check('A10', 'links.check', $context)[0]) {
      $result['links'] = $this->checkLinks($dom, $node);
    }
    return $result;
  }

  /**
   * The last stored result for a node, or NULL.
   */
  public function last(int $nid): ?array {
    return $this->keyValue->get('meck_ai_quality_check')->get((string) $nid);
  }

  /**
   * Stores a result for a node.
   */
  public function store(NodeInterface $node, array $result): void {
    $this->keyValue->get('meck_ai_quality_check')->set((string) $node->id(), $result);
  }

  /**
   * {@inheritdoc}
   *
   * Link checks after the response (kernel.terminate).
   */
  public function destruct(): void {
    foreach ($this->pending as $nid => $vid) {
      try {
        $node = $this->entityTypeManager->getStorage('node')->loadRevision($vid);
        if (!$node instanceof NodeInterface) {
          continue;
        }
        $result = $this->last($nid) ?? $this->run($node, FALSE);
        $result['links'] = $this->checkLinks(PageFetcher::dom($this->pages->render($node)), $node);
        $result['links_pending'] = FALSE;
        $this->store($node, $result);
        $problems = count(array_filter($result['links'], static fn($l) => $l['status'] !== 'error'));
        $this->gate->record('A10', 'links.check', 'checked on save', $this->context($node) + ['detail' => $problems . ' problem link(s)']);
      }
      catch (\Throwable $e) {
        \Drupal::logger('meck_ai_quality')->warning('Link check after save failed for node @nid: @m', ['@nid' => $nid, '@m' => $e->getMessage()]);
      }
    }
    $this->pending = [];
  }

  /**
   * Problem links in rendered content.
   *
   * @return array<int, array{url: string, text: string, status: string, code: int, error: string, replacement: string}>
   */
  private function checkLinks(\DOMDocument $dom, NodeInterface $node): array {
    $xpath = new \DOMXPath($dom);
    $base = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();
    $pageUrl = rtrim($base, '/') . ($node->isNew() ? '/' : $node->toUrl()->toString());
    $out = [];
    $seen = [];
    foreach ($xpath->query('//main//a[@href]') as $a) {
      /** @var \DOMElement $a */
      $href = trim($a->getAttribute('href'));
      if (!LinkChecker::checkable($href) || isset($seen[$href])) {
        continue;
      }
      $seen[$href] = TRUE;
      if (count($seen) > self::MAX_LINKS) {
        break;
      }
      $r = $this->links->check($href, $pageUrl);
      if ($r['status'] === 'ok' || ($r['status'] === 'redirect' && $r['replacement'] === '')) {
        continue;
      }
      $out[] = [
        'url' => $r['url'],
        'text' => mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $a->textContent)), 0, 100, '…'),
        'status' => $r['status'],
        'code' => (int) $r['code'],
        'error' => (string) $r['error'],
        'replacement' => (string) $r['replacement'],
      ];
    }
    return $out;
  }

  /**
   * Counts for a result: errors, warnings, broken links.
   *
   * @return array{errors: int, warnings: int, broken: int, redirect: int}
   */
  public static function counts(array $result): array {
    $c = ['errors' => 0, 'warnings' => 0, 'broken' => 0, 'redirect' => 0];
    foreach ($result['a11y'] ?? [] as $f) {
      in_array($f['severity'], ['critical', 'serious'], TRUE) ? $c['errors']++ : $c['warnings']++;
    }
    foreach ($result['links'] ?? [] as $l) {
      if ($l['status'] === 'broken') {
        $c['broken']++;
      }
      elseif ($l['status'] === 'redirect') {
        $c['redirect']++;
      }
    }
    return $c;
  }

  /**
   * Audit context.
   */
  private function context(NodeInterface $node): array {
    return ['entity_type' => 'node', 'entity_id' => $node->id(), 'revision_id' => $node->getRevisionId()];
  }

}
