<?php

declare(strict_types=1);

namespace Drupal\meck_ordinance;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\pdf_alternative\BodyTables;

/**
 * Body sanitizing and helpers shared by the field type and the formatter.
 */
final class OrdinanceMarkup {

  /**
   * Tags allowed in a section body.
   */
  public const ALLOWED_TAGS = [
    'p', 'br', 'strong', 'em', 'b', 'i', 'a', 'sup', 'sub', 'abbr',
    'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'pre',
    'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'img',
  ];

  /**
   * Filters body HTML to the allowlist (Xss::filter also strips on* and
   * style attributes and unsafe URL protocols).
   */
  public static function filter(string $html): string {
    $html = trim(Xss::filter($html, self::ALLOWED_TAGS));
    // Only this site's own pictures.
    return (string) preg_replace('#<img\b(?![^>]*\ssrc="/(?!/))[^>]*>#i', '', $html);
  }

  /**
   * Body HTML for display: filtered, every table wrapped in a focusable,
   * labelled scroll region so a wide table scrolls sideways inside its own
   * box (keyboard: Tab to it, then arrow keys) instead of widening the page.
   *
   * @param string $html
   *   The stored body HTML.
   * @param string $context
   *   Fallback for the region label when a table has no caption, such as
   *   "§ 7.200 Buffers". Tables are numbered when a body has more than one.
   * @param string $seed
   *   For stable IDs in the County responsive table.
   * @param \Drupal\Core\Cache\CacheableMetadata|null $cacheability
   *   Gets that component's cache data.
   * @param array $attached
   *   Gets what to attach for it.
   */
  public static function render(string $html, string $context = '', string $seed = '', ?CacheableMetadata $cacheability = NULL, array &$attached = []): string {
    $html = self::filter($html);
    $count = preg_match_all('#<table\b#i', $html);
    $n = 0;
    return (string) preg_replace_callback('#<table\b.*?</table>#si', static function (array $m) use ($context, $count, $seed, $cacheability, &$n, &$attached): string {
      $n++;
      $name = '';
      if (preg_match('#<caption\b[^>]*>(.*?)</caption>#si', $m[0], $c)) {
        $name = trim((string) preg_replace('/\s+/u', ' ', Html::decodeEntities(strip_tags($c[1]))));
      }
      if ($name === '') {
        $name = trim($context);
        if ($count > 1) {
          $name = trim($name . ' ' . $n);
        }
      }
      // The County responsive table, for every table that it can hold.
      if (\Drupal::hasContainer() && \Drupal::moduleHandler()->moduleExists('pdf_alternative')) {
        [$table, $attach] = BodyTables::render('<h3>' . Html::escape($name) . '</h3>' . $m[0], 'meck-ord:' . $seed . ':' . $n, $cacheability ?? new CacheableMetadata());
        if (str_contains($table, 'rtb')) {
          $attached = array_merge_recursive($attached, $attach);
          return (string) preg_replace('#^\s*<h3>.*?</h3>#s', '', $table);
        }
      }
      $label = $name !== '' ? 'Table: ' . $name : 'Table';
      return '<div class="meck-ord__tbl" tabindex="0" role="region" aria-label="' . Html::escape($label) . '">' . $m[0] . '</div>';
    }, $html);
  }

  /**
   * The anchor id for a number ("7.200" => "sec-7-200"), or a slug.
   */
  public static function anchor(string $number, string $heading): string {
    // "Section 2.1" is the same place as "2.1".
    if (preg_match('/^(?:section|sec\.?|§)\s*([ivxlc]+)$/i', trim($number), $m)) {
      return 'sec-' . strtolower($m[1]);
    }
    $number = trim((string) preg_replace('/^(?:section|sec\.?|§)\s*(?=\d)/iu', '', trim($number)));
    if ($number !== '' && preg_match('/^[0-9][0-9A-Za-z.\-]*$/', $number)) {
      return 'sec-' . strtolower(str_replace('.', '-', rtrim($number, '.')));
    }
    $base = $number !== '' ? $number : $heading;
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($base)), '-');
    return $slug !== '' ? $slug : 'section';
  }

  /**
   * Flat list of the non-empty items with their unique anchor ids, in order.
   *
   * @return array<int, array{id: string, level: string, number: string, heading: string, body: string, history: string}>
   */
  public static function flatten(iterable $items): array {
    $out = [];
    $used = [];
    $parent = '';
    // "Section 2.1" needs its article in the link only when the number starts
    // again in each article.
    $times = [];
    foreach ($items as $item) {
      if (preg_match('/^(?:section|sec\.?|§)\s*(?:\d|[ivxlc]+$)/iu', trim((string) $item->number))) {
        $times[] = self::anchor((string) $item->number, '');
      }
    }
    $times = array_count_values($times);
    foreach ($items as $item) {
      if ($item->isEmpty()) {
        continue;
      }
      $number = trim((string) $item->number);
      $heading = trim((string) $item->heading);
      $id = $base = self::anchor($number, $heading);
      if ((string) $item->level === 'article') {
        $parent = $number !== '' && !preg_match('/^[0-9]/', $number) ? $base : '';
      }
      elseif ($parent !== '' && $number !== '' && !preg_match('/^[0-9]/', $number) && ($times[$base] ?? 0) !== 1) {
        // Numbering that restarts in each chapter ("Part 1"): prefix the
        // chapter so the deep link is unique and stable ("chapter-9-part-1").
        $id = $base = $parent . '-' . $base;
      }
      $i = 2;
      while (isset($used[$id])) {
        $id = $base . '-' . $i++;
      }
      $used[$id] = TRUE;
      $out[] = [
        'id' => $id,
        'level' => (string) $item->level,
        'number' => $number,
        'heading' => $heading,
        'body' => (string) $item->body,
        'history' => (string) $item->history,
      ];
    }
    return $out;
  }

  /**
   * Visible label: "Article 7" for 7.000, "§ 7.200" for sections; in a
   * policy the number as it is.
   */
  public static function label(string $level, string $number, string $type = DocumentType::ORDINANCE): string {
    if ($number === '') {
      return '';
    }
    if ($type === DocumentType::POLICY) {
      // A policy has its own way to number: show it as written.
      return rtrim($number, '.');
    }
    if ($level === 'article') {
      return preg_match('/^(\d+)(\.0+)?$/', $number, $m) ? 'Article ' . $m[1] : $number;
    }
    return preg_match('/^\d/', $number) ? '§ ' . $number : $number;
  }

  /**
   * Body HTML as one line of plain text (for search and snippets).
   */
  public static function plainText(string $html): string {
    $html = (string) preg_replace('#<br\s*/?>|</(p|li|td|th|tr|dd|dt|caption)>#i', ' $0', $html);
    $text = Html::decodeEntities(strip_tags($html));
    return trim((string) preg_replace('/\s+/u', ' ', $text));
  }

}
