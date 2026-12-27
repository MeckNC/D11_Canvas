<?php

declare(strict_types=1);

namespace Drupal\pdf_alternative;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\responsive_table_builder\TableData;
use Drupal\responsive_table_builder\TableRenderer;

/**
 * Shows the tables in the document text with the County responsive table.
 *
 * Editors keep them as ordinary tables in the text. A table with merged cells
 * or too many columns for the component is left as it is.
 */
final class BodyTables {

  /**
   * @param string $html
   *   Filtered HTML.
   * @param string $seed
   *   For stable IDs.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Gets the component's cache data.
   *
   * @return array{0: string, 1: array}
   *   The HTML, and what to attach.
   */
  public static function render(string $html, string $seed, CacheableMetadata $cacheability): array {
    $attached = [];
    if (stripos($html, '<table') === FALSE || !\Drupal::moduleHandler()->moduleExists('responsive_table_builder')) {
      return [$html, $attached];
    }
    $dom = Html::load($html);
    $xpath = new \DOMXPath($dom);
    $done = [];
    foreach (iterator_to_array($xpath->query('//table[not(ancestor::table) and not(.//table) and not(contains(@class, "rtb__"))]')) as $i => $table) {
      $data = self::data($xpath, $table);
      if (!$data) {
        continue;
      }
      $out = '';
      foreach (self::chunks($data) as $n => $part) {
        $build = TableRenderer::build($part, "$seed:$i:$n");
        $out .= $build ? \Drupal::service('renderer')->renderInIsolation($build) : '';
        $cacheability->addCacheableDependency(CacheableMetadata::createFromRenderArray($build));
        $attached = array_merge_recursive($attached, $build['#attached'] ?? []);
      }
      if ($out !== '') {
        $token = 'rtb-table-' . $i . '-' . substr(hash('sha256', $seed . $i), 0, 12);
        $done["<!--$token-->"] = $out;
        $table->parentNode->replaceChild($dom->createComment($token), $table);
      }
    }
    return [$done ? strtr(Html::serialize($dom), $done) : $html, $attached];
  }

  /**
   * The table as the component stores it, or NULL when it cannot hold it.
   */
  private static function data(\DOMXPath $xpath, \DOMElement $table): ?array {
    if ($xpath->query('.//*[(@colspan and @colspan > 1) or (@rowspan and @rowspan > 1)]', $table)->length) {
      return NULL;
    }
    $rows = [];
    $first_cells = [];
    foreach ($xpath->query('./tr|./thead/tr|./tbody/tr|./tfoot/tr', $table) as $r => $tr) {
      foreach ($xpath->query('./th|./td', $tr) as $c => $cell) {
        $text = '';
        foreach ($cell->childNodes as $child) {
          $text .= $table->ownerDocument->saveHTML($child);
        }
        // An empty header cell says nothing to a screen reader.
        $head = strtolower($cell->nodeName) === 'th' && trim(str_replace("\u{00A0}", '', $cell->textContent)) !== '';
        $rows[$r][$c] = ['text' => trim($text), 'type' => $head ? 'th' : 'td', 'scope' => $head ? ($r === 0 ? 'col' : 'row') : 'auto'];
      }
      $first_cells[] = strtolower($xpath->query('./th|./td', $tr)->item(0)?->nodeName ?? '');
    }
    $rows = array_values(array_filter($rows));
    if (!$rows || max(array_map('count', $rows)) > TableData::MAX_COLS) {
      return NULL;
    }
    $heads = count(array_filter($rows[0], static fn($cell) => $cell['type'] === 'th'));
    $caption = trim((string) preg_replace('/\s+/u', ' ', (string) $xpath->query('./caption', $table)->item(0)?->textContent));
    $hidden = $caption === '';
    if ($hidden) {
      // The heading right above names the table for people who use a screen
      // reader. One further up may be about something else.
      // A comment stands where an earlier table was: the heading is that one's.
      $before = $xpath->query('./preceding-sibling::node()[self::* or self::comment()][1]', $table)->item(0);
      if ($before && $before->nodeName === 'p') {
        $before = $xpath->query('./preceding-sibling::node()[self::* or self::comment()][1]', $before)->item(0);
      }
      $caption = $before && preg_match('/^h[1-6]$/', $before->nodeName) ? trim((string) preg_replace('/\s+/u', ' ', $before->textContent)) : '';
    }
    return [
      'caption' => $caption,
      'caption_display' => $hidden ? 'hidden' : 'visible',
      // A row with one header cell first names itself, not the columns.
      'header_row' => $heads > 1 || ($heads === 1 && count($rows[0]) === 1),
      'header_col' => FALSE,
      'rows' => $rows,
    ];
  }

  /**
   * Tables longer than the component allows, in parts with the same header.
   */
  private static function chunks(array $data): array {
    if (count($data['rows']) <= TableData::MAX_ROWS) {
      return [$data];
    }
    $rows = $data['rows'];
    $head = $data['header_row'] ? [array_shift($rows)] : [];
    $out = [];
    foreach (array_chunk($rows, TableData::MAX_ROWS - count($head)) as $n => $some) {
      $caption = $n && $data['caption'] !== '' ? (string) t('@caption (continued)', ['@caption' => $data['caption']]) : $data['caption'];
      $out[] = ['rows' => [...$head, ...$some], 'caption' => $caption] + $data;
    }
    return $out;
  }

}
