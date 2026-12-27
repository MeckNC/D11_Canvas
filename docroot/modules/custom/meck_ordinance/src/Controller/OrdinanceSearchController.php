<?php

declare(strict_types=1);

namespace Drupal\meck_ordinance\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\meck_ordinance\DocumentType;
use Drupal\meck_ordinance\OrdinanceMarkup;
use Symfony\Component\HttpFoundation\Request;

/**
 * Full-text search of ordinance sections: /ordinances/search.json?q=buffer.
 *
 * Returns, per published ordinance the visitor can view, the number of
 * matching sections and up to 3 snippets linking to the section anchors.
 * Cached per query string; cleared when any ordinance is saved.
 */
final class OrdinanceSearchController extends ControllerBase {

  private const MAX_HITS = 3;
  private const BEFORE = 70;
  private const AFTER = 90;

  /**
   * JSON callback.
   */
  public function search(Request $request, string $type = DocumentType::ORDINANCE): CacheableJsonResponse {
    $q = trim((string) preg_replace('/\s+/u', ' ', (string) $request->query->get('q', '')));
    $q = mb_substr($q, 0, 100);
    $cache = (new CacheableMetadata())
      ->addCacheContexts(['url.query_args:q', 'user.permissions'])
      ->addCacheTags(['node_list:' . $type]);
    $results = [];
    if (mb_strlen($q) >= 3) {
      $needle = mb_strtolower($q);
      $storage = $this->entityTypeManager()->getStorage('node');
      $ids = $storage->getQuery()->accessCheck(TRUE)
        ->condition('type', $type)->condition('status', 1)->execute();
      foreach ($storage->loadMultiple($ids) as $node) {
        $access = $node->access('view', NULL, TRUE);
        $cache->addCacheableDependency($access);
        if (!$access->isAllowed() || !$node->hasField('field_ord_sections')) {
          continue;
        }
        $cache->addCacheableDependency($node);
        $url = $node->toUrl()->toString(TRUE)->getGeneratedUrl();
        $count = 0;
        $hits = [];
        foreach (OrdinanceMarkup::flatten($node->get('field_ord_sections')) as $row) {
          $text = trim($row['heading'] . ' — ' . OrdinanceMarkup::plainText($row['body']), ' —');
          $pos = mb_stripos($text, $needle);
          if ($pos === FALSE) {
            continue;
          }
          $count++;
          if (count($hits) < self::MAX_HITS) {
            $hits[] = ['href' => $url . '#' . $row['id'], 'label' => OrdinanceMarkup::label($row['level'], $row['number'], $type), 'heading' => $row['heading']] + self::snippet($text, $pos, mb_strlen($needle));
          }
        }
        if ($count) {
          $results[] = ['nid' => (int) $node->id(), 'count' => $count, 'hits' => $hits];
        }
      }
    }
    $response = new CacheableJsonResponse(['q' => $q, 'results' => $results]);
    $response->addCacheableDependency($cache);
    return $response;
  }

  /**
   * Text around a match, cut at word boundaries, with ellipses.
   */
  private static function snippet(string $text, int $pos, int $len): array {
    $start = max(0, $pos - self::BEFORE);
    $pre = mb_substr($text, $start, $pos - $start);
    if ($start > 0) {
      $pre = '…' . ltrim((string) preg_replace('/^\S*\s/u', '', $pre));
    }
    $post = mb_substr($text, $pos + $len, self::AFTER);
    if ($pos + $len + self::AFTER < mb_strlen($text)) {
      $post = rtrim((string) preg_replace('/\s\S*$/u', '', $post)) . '…';
    }
    return ['pre' => $pre, 'match' => mb_substr($text, $pos, $len), 'post' => $post];
  }

}
