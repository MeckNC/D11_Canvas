<?php

declare(strict_types=1);

namespace Drupal\responsive_table_builder;

/**
 * A chart drawn from a table's own numbers (1.8.0, Mike, Jan. 1, 2027).
 *
 * Each row is a bar, each column a part of it. The chart is hidden from screen
 * readers, because the table right below it says the same thing better.
 */
final class TableChart {

  /**
   * Chart types an editor can pick.
   */
  public const TYPES = ['stacked'];

  /**
   * As many parts as there are colors.
   */
  public const MAX_PARTS = 6;

  /**
   * Parts smaller than this have no room for their value inside.
   */
  private const LABEL_FROM = 4.0;

  /**
   * On a phone, parts smaller than this leave their value to the table.
   */
  private const PHONE_LABEL_FROM = 9.0;

  /**
   * The chart's bars and legend, or NULL when the table can't make one.
   *
   * @param array $table
   *   A normalized table.
   */
  public static function build(array $table): ?array {
    if (!in_array($table['chart'] ?? '', self::TYPES, TRUE) || !$table['header_row'] || count($table['rows']) < 2) {
      return NULL;
    }
    $plain = static fn(array $cell): string => TableData::plainOf($cell['text']);
    $names = array_map($plain, array_slice($table['rows'][0], 1));
    if (count($names) < 2 || count($names) > self::MAX_PARTS || in_array('', $names, TRUE)) {
      return NULL;
    }
    $bars = [];
    foreach (array_slice($table['rows'], 1) as $row) {
      $values = [];
      foreach (array_slice($row, 1) as $cell) {
        $number = self::number($plain($cell));
        if ($number === NULL) {
          return NULL;
        }
        $values[] = [$number, $plain($cell)];
      }
      $sum = array_sum(array_column($values, 0));
      if ($sum <= 0) {
        return NULL;
      }
      $parts = [];
      foreach ($values as $i => [$number, $text]) {
        $share = round($number / $sum * 100, 2);
        $parts[] = ['n' => $i + 1, 'size' => $share, 'text' => $share >= self::LABEL_FROM ? $text : '', 'small' => $share < self::PHONE_LABEL_FROM, 'title' => "$names[$i]: $text"];
      }
      $bars[] = ['name' => $plain($row[0]), 'parts' => $parts];
    }
    return ['names' => $names, 'bars' => $bars];
  }

  /**
   * The number in a cell such as "50%", "$1,200" or "<1%", or NULL.
   */
  public static function number(string $text): ?float {
    $text = trim(str_replace([',', '$', '%', '<', "\u{00A0}"], ['', '', '', '', ' '], $text));
    return is_numeric($text) && (float) $text >= 0 ? (float) $text : NULL;
  }

}
