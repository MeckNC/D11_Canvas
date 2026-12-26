<?php

declare(strict_types=1);

namespace Drupal\meck_listings_date;

use Drupal\Component\Utility\Unicode;
use Drupal\views\ViewExecutable;

/**
 * The Figma listing search row: keywords and Sort by, for the Meck listings.
 *
 * Both values come from GET query parameters (the search row is a plain GET
 * form, so results pages can be bookmarked and shared). They are applied to
 * the listing's Search API view as fulltext keys and sorts.
 */
final class ListingSearch {

  /**
   * Longest keyword string accepted.
   */
  public const MAX_KEYS = 128;

  /**
   * The relevance sort, applied only with keywords.
   */
  public const RELEVANCE = 'search_api_relevance';

  /**
   * The keywords from a query parameter: trimmed, length capped.
   */
  public static function keys(string $param): string {
    $request = \Drupal::requestStack()->getCurrentRequest();
    $value = $request ? $request->query->all()[$param] ?? '' : '';
    if (!is_string($value)) {
      return '';
    }
    // Typed text is kept as typed (Twig escapes it); only control
    // characters go and whitespace is collapsed.
    $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '';
    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    return Unicode::truncate($value, self::MAX_KEYS);
  }

  /**
   * The sort key from a query parameter, if one of $options; else $default.
   */
  public static function sort(string $param, array $options, string $default): string {
    $request = \Drupal::requestStack()->getCurrentRequest();
    $value = $request ? $request->query->all()[$param] ?? '' : '';
    return is_string($value) && isset($options[$value]) ? $value : $default;
  }

  /**
   * Applies keywords and sorts to a Search API view before it executes.
   *
   * @param \Drupal\views\ViewExecutable $view
   *   The view, with its display and arguments set.
   * @param string $keys
   *   Fulltext keywords ('' for none).
   * @param array<string, string> $sorts
   *   Index field => ASC|DESC, replacing the view's sorts ([] keeps them).
   *   The relevance field is skipped when there are no keywords.
   */
  public static function apply(ViewExecutable $view, string $keys, array $sorts): void {
    if ($keys === '' && !$sorts) {
      return;
    }
    $view->build();
    $query = $view->query ?? NULL;
    if (!$query || !method_exists($query, 'getSearchApiQuery')) {
      return;
    }
    $search = $query->getSearchApiQuery();
    if (!$search) {
      return;
    }
    if ($keys !== '') {
      $search->keys($keys);
    }
    if ($keys === '') {
      unset($sorts[self::RELEVANCE]);
    }
    if ($sorts) {
      $current = &$search->getSorts();
      $current = [];
      foreach ($sorts as $field => $order) {
        $search->sort($field, strtoupper($order) === 'ASC' ? 'ASC' : 'DESC');
      }
    }
    // The Search API Views results cache keys on this string, taken when the
    // view was built: refresh it, or a cached unfiltered (or differently
    // sorted) result would be served for these keywords.
    $view->build_info['query'] = (string) $search;
  }

  /**
   * Asks the search server for more index fields on each result row.
   *
   * A Views Search API query only gets back the fields its display lists;
   * a listing that reads other index fields (an event's Attendance, for
   * items another site indexed) must ask for them before it executes.
   *
   * @param string[] $fields
   *   Index field ids.
   */
  public static function retrieve(ViewExecutable $view, array $fields): void {
    $view->build();
    $query = $view->query ?? NULL;
    $search = $query && method_exists($query, 'getSearchApiQuery') ? $query->getSearchApiQuery() : NULL;
    if (!$search) {
      return;
    }
    $current = (array) ($search->getOption('search_api_retrieved_field_values') ?? []);
    $search->setOption('search_api_retrieved_field_values', array_values(array_unique(array_merge($current, $fields))));
    $view->build_info['query'] = (string) $search;
  }

  /**
   * The "1 - 10 of 36" numbers for an executed view.
   *
   * @return array{start: int, end: int, total: int}
   *   The first and last item numbers shown and the total.
   */
  public static function range(ViewExecutable $view, int $shown): array {
    $total = (int) ($view->total_rows ?? $shown);
    $page = 0;
    $per_page = $shown;
    if (isset($view->pager) && is_object($view->pager)) {
      $page = (int) $view->pager->getCurrentPage();
      $per_page = (int) $view->pager->getItemsPerPage() ?: $shown;
    }
    $start = $shown ? $page * $per_page + 1 : 0;
    return [
      'start' => $start,
      'end' => $shown ? $start + $shown - 1 : 0,
      'total' => max($total, $shown),
    ];
  }

  /**
   * Takes Search API's own error off the page when a listing shows this
   * site's items instead. The failure stays in the log.
   */
  public static function clearServerError(): void {
    $messenger = \Drupal::messenger();
    $errors = $messenger->messagesByType('error');
    $keep = array_filter($errors, static fn($m) => !str_contains((string) $m, 'error occurred while searching'));
    if (count($keep) !== count($errors)) {
      $messenger->deleteByType('error');
      foreach ($keep as $message) {
        $messenger->addError($message);
      }
    }
  }

  /**
   * The range for a page of items that did not come from a view.
   */
  public static function localRange(int $total, int $shown, int $size, bool $pager): array {
    $page = $pager ? (int) (\Drupal::service('pager.manager')->getPager()?->getCurrentPage() ?? 0) : 0;
    $start = $shown ? $page * $size + 1 : 0;
    return ['start' => $start, 'end' => $shown ? $start + $shown - 1 : 0, 'total' => max($total, $shown)];
  }

  /**
   * A plain-text summary: tags removed, whitespace collapsed, length capped.
   */
  public static function summary(?string $text, int $max = 300): string {
    if ($text === NULL || $text === '') {
      return '';
    }
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    return Unicode::truncate($text, $max, TRUE, TRUE);
  }

}
