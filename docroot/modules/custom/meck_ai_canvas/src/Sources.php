<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\meck_canvas\ContentHealth;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;
use GuzzleHttp\ClientInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Reads source pages and finds real pages a draft may link to (A03).
 */
final class Sources {

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AliasManagerInterface $aliases,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * The words of an existing County page.
   *
   * @param string $address
   *   A path on this site, or an address on mecknc.gov.
   *
   * @throws \InvalidArgumentException
   *   With a message for the editor.
   */
  public function read(string $address): string {
    $address = trim($address);
    $host = strtolower((string) parse_url($address, PHP_URL_HOST));
    $path = '/' . ltrim((string) parse_url($address, PHP_URL_PATH), '/');
    if ($host === '' || $host === $this->requestStack->getCurrentRequest()?->getHost()) {
      $internal = $this->aliases->getPathByAlias($path);
      $node = preg_match('~^/node/(\d+)$~', $internal, $m) ? $this->entityTypeManager->getStorage('node')->load($m[1]) : NULL;
      if (!$node instanceof NodeInterface || !$node->access('view')) {
        throw new \InvalidArgumentException((string) t('No page was found at @address on this site.', ['@address' => $address]));
      }
      $text = trim($node->label() . "\n" . ContentHealth::text($node));
    }
    elseif (preg_match('~^https?$~i', (string) parse_url($address, PHP_URL_SCHEME)) && ($host === 'mecknc.gov' || str_ends_with($host, '.mecknc.gov'))) {
      try {
        // No redirects: they could lead off the County's sites.
        $response = $this->httpClient->request('GET', 'https://' . $host . $path, ['timeout' => 15, 'connect_timeout' => 8, 'allow_redirects' => FALSE, 'http_errors' => FALSE, 'stream' => TRUE]);
        $html = $response->getStatusCode() === 200 ? self::body($response->getBody()) : '';
      }
      catch (\Throwable) {
        $html = '';
      }
      $text = self::mainText($html);
    }
    else {
      throw new \InvalidArgumentException((string) t('Use a page on this site or on mecknc.gov.'));
    }
    if (mb_strlen($text) < 40) {
      throw new \InvalidArgumentException((string) t('No text could be read from @address. Paste the text instead.', ['@address' => $address]));
    }
    return mb_substr($text, 0, 12000);
  }

  /**
   * At most 2 MB of a response.
   */
  private static function body($stream): string {
    $html = '';
    while (!$stream->eof() && strlen($html) < 2097152) {
      $html .= $stream->read(65536);
    }
    return $html;
  }

  /**
   * The words of a page's main content.
   */
  public static function mainText(string $html): string {
    if ($html === '') {
      return '';
    }
    $dom = new \DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
    $xpath = new \DOMXPath($dom);
    foreach (iterator_to_array($xpath->query('//script|//style|//nav|//form|//noscript')) as $node) {
      $node->parentNode?->removeChild($node);
    }
    $main = $xpath->query('//main')->item(0) ?? $xpath->query('//body')->item(0);
    if (!$main) {
      return '';
    }
    $inner = preg_replace('~<(br|/p|/li|/h\d|/tr|/div)\b[^>]*>~i', "$0\n", (string) $dom->saveHTML($main));
    return trim((string) preg_replace(['/[ \t\x{A0}]+/u', '/\s*\n\s*/u'], [' ', "\n"], html_entity_decode(strip_tags((string) $inner), ENT_QUOTES | ENT_HTML5)));
  }

  /**
   * Pages the draft may link to: the editor's own links, then pages on this
   * site whose titles share words with the request.
   *
   * @return array<string, array{title: string, url: string, href: string}>
   *   "L1" and so on => title, address for a link setting, address for HTML.
   */
  public function links(string $request, int $limit = 30): array {
    $found = [];
    preg_match_all('~https?://[^\s<>"\')\]]+~i', $request, $m);
    foreach (array_slice(array_unique($m[0]), 0, 20) as $url) {
      $url = rtrim($url, '.,;:');
      $found[$url] = ['title' => $url, 'url' => $url, 'href' => $url];
    }
    $words = self::words($request);
    $scores = $titles = [];
    $visible = $this->entityTypeManager->getStorage('node')->getQuery()->accessCheck(TRUE)
      ->condition('status', 1)->condition('type', ['meck_news', 'news', 'meck_event', 'ordinance', 'policy'], 'NOT IN')
      ->execute();
    $rows = $visible ? \Drupal::database()->select('node_field_data', 'n')->fields('n', ['nid', 'title'])
      ->condition('nid', array_values($visible), 'IN')->condition('default_langcode', 1)
      ->execute()->fetchAllKeyed() : [];
    foreach ($rows as $nid => $label) {
      $title = self::words((string) $label);
      $score = $title ? count(array_intersect_key($title, $words)) / sqrt(count($title)) : 0;
      if ($score > 0) {
        $scores[(int) $nid] = $score;
        $titles[(int) $nid] = (string) $label;
      }
    }
    arsort($scores);
    foreach (array_slice(array_keys($scores), 0, $limit) as $nid) {
      $found["/node/$nid"] = ['title' => $titles[$nid], 'url' => "/node/$nid", 'href' => $this->aliases->getAliasByPath("/node/$nid")];
    }
    $out = [];
    foreach (array_values($found) as $i => $link) {
      $out['L' . ($i + 1)] = $link;
    }
    return $out;
  }

  /**
   * The telling words of a text, with a plain plural "s" removed.
   *
   * @return array<string, true>
   */
  private static function words(string $text): array {
    preg_match_all('/\p{L}{4,}/u', mb_strtolower($text), $m);
    $common = ['this', 'that', 'with', 'from', 'your', 'have', 'will', 'page', 'they', 'what', 'when', 'about', 'county', 'mecklenburg', 'residents', 'people', 'need', 'explain', 'information', 'https', 'mecknc'];
    $out = [];
    foreach (array_diff($m[0], $common) as $word) {
      $out[rtrim($word, 's')] = TRUE;
    }
    return $out;
  }

}
