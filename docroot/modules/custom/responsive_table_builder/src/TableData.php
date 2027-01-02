<?php

declare(strict_types=1);

namespace Drupal\responsive_table_builder;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;

/**
 * Normalizes, validates, sanitizes and (de)serializes table data.
 *
 * Every entry point (block form, field widget, field preSave, renderer) runs
 * data through normalize(), so stored and rendered tables always have the same
 * well-formed shape:
 *
 * @code
 * [
 *   'caption' => 'Plain text',
 *   'caption_display' => 'visible'|'hidden',
 *   'description' => 'Plain text',
 *   'header_row' => TRUE,
 *   'header_col' => FALSE,
 *   'mobile_mode' => 'stack'|'scroll',
 *   'breakpoint' => 640,
 *   'header_style' => '' (default) or a key of the header_styles setting,
 *   'header_style_target' => 'both'|'col'|'row',
 *   'rows' => [
 *     [
 *       [
 *         'text' => 'HTML source',
 *         'format' => 'simple',
 *         'type' => 'auto|td|th',
 *         'scope' => 'auto|col|row',
 *         'align' => ''|'left'|'center'|'right',
 *         'valign' => ''|'top'|'middle'|'bottom',
 *       ],
 *       ...
 *     ],
 *     ...
 *   ],
 * ]
 * @endcode
 *
 * Cells with a text format store their HTML source as entered and are filtered
 * by that format when rendered (like any Drupal text field). Cells without a
 * format come from version 1.0 (plain text fields): they are sanitized here to
 * a small set of inline tags and rendered as such, so old tables keep working.
 *
 * Alignment (1.5.2) is chosen per row in the builder and stored on each cell
 * of the row, so it moves with the row. '' (the default, and what tables saved
 * before 1.5.2 get) follows the theme. normalize() gives every cell of a row
 * the row's alignment: the first cell in the row that has one.
 */
final class TableData {

  /**
   * Maximum number of rows (keeps forms under PHP's max_input_vars).
   */
  public const MAX_ROWS = 30;

  /**
   * Maximum number of columns.
   */
  public const MAX_COLS = 10;

  /**
   * Horizontal alignment values ('' follows the theme).
   */
  public const ALIGN = ['', 'left', 'center', 'right'];

  /**
   * Vertical alignment values ('' follows the theme).
   */
  public const VALIGN = ['', 'top', 'middle', 'bottom'];

  /**
   * Maximum length of a cell's HTML source, in characters.
   */
  public const MAX_TEXT = 4000;

  /**
   * Recommended maximum length of a header cell's text, in characters.
   */
  public const HEADER_HINT = 60;

  /**
   * Preset breakpoints, handled in pure CSS with container queries.
   */
  public const BREAKPOINTS = [480, 640, 768, 1024];

  /**
   * Compact storage compresses rows larger than this many bytes of JSON.
   */
  public const COMPRESS_OVER = 4096;

  /**
   * Largest unpacked rows_z accepted, in bytes.
   */
  public const UNPACK_MAX = 4194304;

  /**
   * Inline HTML tags allowed in cells without a text format (version 1.0).
   */
  public const ALLOWED_TAGS = ['a', 'strong', 'em', 'b', 'i', 'br', 'code', 'abbr', 'sub', 'sup'];

  /**
   * Attributes allowed on the allowed tags (all others are removed).
   */
  public const ALLOWED_ATTRIBUTES = [
    'a' => ['href', 'title', 'hreflang', 'lang'],
    'abbr' => ['title', 'lang'],
    'strong' => ['lang'],
    'em' => ['lang'],
    'b' => ['lang'],
    'i' => ['lang'],
    'code' => [],
    'sub' => [],
    'sup' => [],
    'br' => [],
  ];

  /**
   * Returns a new, empty 3 x 3 table with a header row.
   */
  public static function defaults(int $rows = 3, int $cols = 3): array {
    return [
      'caption' => '',
      'caption_display' => 'visible',
      'description' => '',
      'header_row' => TRUE,
      'header_col' => FALSE,
      'mobile_mode' => 'stack',
      'breakpoint' => 640,
      'header_style' => '',
      'header_style_target' => 'both',
      'chart' => '',
      'rows' => array_fill(0, $rows, array_fill(0, $cols, static::emptyCell())),
    ];
  }

  /**
   * Returns an empty cell.
   */
  public static function emptyCell(): array {
    return ['text' => '', 'format' => '', 'type' => 'auto', 'scope' => 'auto', 'align' => '', 'valign' => ''];
  }

  /**
   * Normalizes any input into a well-formed, sanitized table.
   */
  public static function normalize(mixed $data): array {
    $data = is_array($data) ? $data : [];
    $defaults = static::defaults();
    $table = [
      'caption' => static::plainText($data['caption'] ?? '', 300),
      'caption_display' => ($data['caption_display'] ?? '') === 'hidden' ? 'hidden' : 'visible',
      'description' => static::plainText($data['description'] ?? '', 2000),
      'header_row' => (bool) ($data['header_row'] ?? $defaults['header_row']),
      'header_col' => (bool) ($data['header_col'] ?? $defaults['header_col']),
      'mobile_mode' => ($data['mobile_mode'] ?? '') === 'scroll' ? 'scroll' : 'stack',
      'breakpoint' => static::breakpoint($data['breakpoint'] ?? $defaults['breakpoint']),
      'header_style' => is_string($data['header_style'] ?? NULL) && preg_match('/^[a-z0-9_-]{1,64}$/', $data['header_style']) ? $data['header_style'] : '',
      'header_style_target' => in_array($data['header_style_target'] ?? NULL, TableSettings::TARGETS, TRUE) ? $data['header_style_target'] : 'both',
      // 1.8.0: a chart above the table, drawn from its numbers.
      'chart' => in_array($data['chart'] ?? NULL, TableChart::TYPES, TRUE) ? $data['chart'] : '',
      'rows' => [],
    ];

    $rows = is_array($data['rows'] ?? NULL) ? array_values($data['rows']) : [];
    if (!$rows && is_string($data['rows_z'] ?? NULL) && $data['rows_z'] !== '') {
      $rows = static::unpackRows($data['rows_z']);
    }
    $rows = array_slice(array_filter($rows, 'is_array'), 0, static::MAX_ROWS);
    $cols = 1;
    foreach ($rows as $row) {
      $cols = max($cols, count($row));
    }
    $cols = min($cols, static::MAX_COLS);
    if (!$rows) {
      $rows = [[]];
    }
    // 1.7.1: compact storage leaves out the format of cells that use the
    // table's most common one (cell_format); fill it back in.
    $cell_format = is_string($data['cell_format'] ?? NULL) && preg_match('/^[a-z0-9_]{1,64}$/', $data['cell_format']) ? $data['cell_format'] : '';
    foreach ($rows as $row) {
      $row = array_values($row);
      $cells = [];
      for ($c = 0; $c < $cols; $c++) {
        $raw = $row[$c] ?? [];
        if ($cell_format !== '' && is_array($raw) && ($raw['text'] ?? '') !== '' && !array_key_exists('format', $raw)) {
          $raw['format'] = $cell_format;
        }
        $cells[] = static::normalizeCell($raw);
      }
      $table['rows'][] = static::withRowAlign($cells, static::rowAlign($cells));
    }
    return $table;
  }

  /**
   * The table in its compact stored form (1.7.1).
   *
   * Layout Builder keeps each section in one database value that MySQL caps
   * at 64 KB (a BLOB), so a section with several large tables could not be
   * saved ("Data too long for column 'layout_builder__layout_section'"). A
   * normalized cell repeats six keys; stored cells keep only what differs
   * from the defaults, and the most common text format is saved once for
   * the table (cell_format). normalize() restores the full form, so every
   * reader sees the same table.
   *
   * @param array<string, mixed> $table
   *   A normalized table.
   *
   * @return array<string, mixed>
   *   The same table, compact.
   */
  public static function compact(array $table): array {
    unset($table['rows_z']);
    if (($table['chart'] ?? '') === '') {
      unset($table['chart']);
    }
    $counts = [];
    foreach ($table['rows'] ?? [] as $row) {
      foreach ($row as $cell) {
        if (($cell['text'] ?? '') !== '' && ($cell['format'] ?? '') !== '') {
          $counts[$cell['format']] = ($counts[$cell['format']] ?? 0) + 1;
        }
      }
    }
    arsort($counts);
    $cell_format = (string) (array_key_first($counts) ?? '');
    $rows = [];
    foreach ($table['rows'] ?? [] as $row) {
      $cells = [];
      foreach ($row as $cell) {
        $out = [];
        if (($cell['text'] ?? '') !== '') {
          $out['text'] = $cell['text'];
          if (($cell['format'] ?? '') !== $cell_format || $cell_format === '') {
            $out['format'] = $cell['format'] ?? '';
          }
        }
        foreach (['type' => 'auto', 'scope' => 'auto', 'align' => '', 'valign' => ''] as $key => $default) {
          if (($cell[$key] ?? $default) !== $default) {
            $out[$key] = $cell[$key];
          }
        }
        $cells[] = $out;
      }
      $rows[] = $cells;
    }
    $table['rows'] = $rows;
    // A large table is also stored compressed (rows_z: deflated JSON in
    // base64). Cell HTML repeats a lot (link addresses, tags), so this keeps
    // even 10 tables of 20+ rows of links well inside one section.
    $json = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (is_string($json) && strlen($json) > static::COMPRESS_OVER && function_exists('gzdeflate')) {
      $packed = gzdeflate($json, 9);
      if ($packed !== FALSE) {
        $table['rows_z'] = base64_encode($packed);
        $table['rows'] = [];
      }
    }
    if ($cell_format !== '') {
      $table['cell_format'] = $cell_format;
    }
    else {
      unset($table['cell_format']);
    }
    return $table;
  }

  /**
   * Rows from compact storage's rows_z, or [] when it can't be read.
   */
  public static function unpackRows(string $packed): array {
    $binary = base64_decode($packed, TRUE);
    if ($binary === FALSE || !function_exists('gzinflate')) {
      return [];
    }
    $json = @gzinflate($binary, static::UNPACK_MAX);
    $rows = is_string($json) ? json_decode($json, TRUE, 8) : NULL;
    return is_array($rows) ? array_values($rows) : [];
  }

  /**
   * Normalizes one cell.
   */
  public static function normalizeCell(mixed $cell): array {
    if (is_string($cell)) {
      $cell = ['text' => $cell];
    }
    $cell = is_array($cell) ? $cell : [];
    $type = (string) ($cell['type'] ?? 'auto');
    $scope = (string) ($cell['scope'] ?? 'auto');
    $align = $cell['align'] ?? '';
    $valign = $cell['valign'] ?? '';
    $text = $cell['text'] ?? '';
    $format = $cell['format'] ?? '';
    // A text_format element submits ['value' => ..., 'format' => ...].
    if (is_array($text)) {
      $format = $text['format'] ?? $format;
      $text = $text['value'] ?? '';
    }
    $text = is_scalar($text) ? (string) $text : '';
    $format = is_string($format) && preg_match('/^[a-z0-9_]{1,64}$/', $format) ? $format : '';
    if ($format === '') {
      $text = static::sanitizeHtml($text);
    }
    else {
      $text = trim(mb_substr(str_replace("\r\n", "\n", $text), 0, static::MAX_TEXT));
      if (static::plainOf($text) === '' && !preg_match('/<(img|svg|hr|iframe|video|audio|drupal-media)\b/i', $text)) {
        $text = '';
      }
    }
    return [
      'text' => $text,
      'format' => $format,
      'type' => in_array($type, ['auto', 'td', 'th'], TRUE) ? $type : 'auto',
      'scope' => in_array($scope, ['auto', 'col', 'row'], TRUE) ? $scope : 'auto',
      'align' => in_array($align, static::ALIGN, TRUE) ? $align : '',
      'valign' => in_array($valign, static::VALIGN, TRUE) ? $valign : '',
    ];
  }

  /**
   * A row's alignment: the first value set on one of its cells.
   *
   * @param array<int, array<string, mixed>> $row
   *   The row's cells.
   *
   * @return array{align: string, valign: string}
   *   Each '' when it follows the theme.
   */
  public static function rowAlign(array $row): array {
    $align = ['align' => '', 'valign' => ''];
    foreach ($row as $cell) {
      foreach (['align' => static::ALIGN, 'valign' => static::VALIGN] as $key => $allowed) {
        $value = is_array($cell) ? ($cell[$key] ?? '') : '';
        if ($align[$key] === '' && in_array($value, $allowed, TRUE)) {
          $align[$key] = $value;
        }
      }
    }
    return $align;
  }

  /**
   * Gives every cell of a row the same alignment.
   *
   * @param array<int, array<string, mixed>> $row
   *   The row's cells.
   * @param array{align?: mixed, valign?: mixed} $align
   *   The alignment; unknown values follow the theme.
   *
   * @return array<int, array<string, mixed>>
   *   The cells.
   */
  public static function withRowAlign(array $row, array $align): array {
    $h = in_array($align['align'] ?? '', static::ALIGN, TRUE) ? $align['align'] : '';
    $v = in_array($align['valign'] ?? '', static::VALIGN, TRUE) ? $align['valign'] : '';
    foreach ($row as $c => $cell) {
      $row[$c]['align'] = $h;
      $row[$c]['valign'] = $v;
    }
    return $row;
  }

  /**
   * Clamps a breakpoint to a sensible range of container widths.
   */
  public static function breakpoint(mixed $value): int {
    $value = is_numeric($value) ? (int) $value : 640;
    return max(240, min(1920, $value));
  }

  /**
   * Reduces a string to trimmed plain text with a maximum length.
   */
  public static function plainText(mixed $value, int $max): string {
    $text = is_scalar($value) ? (string) $value : '';
    $text = trim(Html::decodeEntities(strip_tags($text)));
    return mb_substr($text, 0, $max);
  }

  /**
   * Reduces cell HTML to one line of plain text (for labels and checks).
   */
  public static function plainOf(string $html): string {
    // Keep words apart where block elements and line breaks end.
    $html = preg_replace('#<(br|/p|/li|/h[1-6]|/div|/td|/th|/blockquote|/dt|/dd)\b[^>]*>#i', '$0 ', $html) ?? $html;
    $text = Html::decodeEntities(strip_tags($html));
    return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? '');
  }

  /**
   * TRUE when a cell holds plain text only (it can be typed in the grid).
   *
   * One wrapping paragraph (from a text editor) still counts as plain; any
   * other tag (links, bold, lists, line breaks, images) is formatting.
   */
  public static function isPlain(array $cell): bool {
    $text = trim((string) ($cell['text'] ?? ''));
    if ($text === '') {
      return TRUE;
    }
    if (preg_match('#^<p>(.*)</p>$#s', $text, $m) && !preg_match('#</?p\b#i', $m[1])) {
      $text = $m[1];
    }
    return !preg_match('#<[a-z!/]#i', $text);
  }

  /**
   * The text a plain cell shows in its grid text box.
   */
  public static function plainValue(array $cell): string {
    return static::plainOf((string) ($cell['text'] ?? ''));
  }

  /**
   * Sanitizes version 1.0 cell content to a few inline tags and attributes.
   */
  public static function sanitizeHtml(string $html): string {
    $html = trim(mb_substr($html, 0, static::MAX_TEXT));
    if ($html === '') {
      return '';
    }
    $html = Xss::filter($html, static::ALLOWED_TAGS);
    if (!str_contains($html, '<')) {
      return $html;
    }
    // Second pass: drop every attribute that is not explicitly allowed.
    $dom = Html::load($html);
    foreach (iterator_to_array($dom->getElementsByTagName('*')) as $node) {
      if (!$node instanceof \DOMElement || in_array($node->nodeName, ['html', 'body', 'head'], TRUE)) {
        continue;
      }
      $allowed = static::ALLOWED_ATTRIBUTES[$node->nodeName] ?? [];
      foreach (iterator_to_array($node->attributes) as $attribute) {
        if (!in_array($attribute->nodeName, $allowed, TRUE)) {
          $node->removeAttribute($attribute->nodeName);
        }
      }
    }
    return trim(Html::serialize($dom));
  }

  /**
   * Whether a table has no content at all (no caption and no cell text).
   */
  public static function isEmpty(array $table): bool {
    if (trim((string) ($table['caption'] ?? '')) !== '') {
      return FALSE;
    }
    foreach ($table['rows'] ?? [] as $row) {
      foreach ((array) $row as $cell) {
        if (trim((string) ($cell['text'] ?? '')) !== '') {
          return FALSE;
        }
      }
    }
    return TRUE;
  }

  /**
   * Whether any cell has content.
   */
  public static function hasCellContent(array $table): bool {
    return !static::isEmpty(['caption' => ''] + $table);
  }

  /**
   * Decodes stored JSON into a normalized table (an empty one on bad input).
   */
  public static function decode(?string $json): array {
    $data = $json ? json_decode($json, TRUE) : NULL;
    return static::normalize(is_array($data) ? $data : []);
  }

  /**
   * Encodes a table as JSON for field storage.
   */
  public static function encode(array $table): string {
    return (string) json_encode(static::normalize($table), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  }

  /**
   * Resolves a stored cell into its rendered tag and scope.
   *
   * @return array{0: string, 1: string}
   *   The tag ('td' or 'th') and, for th, the scope ('col' or 'row').
   */
  public static function resolveCell(array $table, int $r, int $c): array {
    $cell = $table['rows'][$r][$c];
    $type = $cell['type'];
    if ($type === 'auto') {
      // An empty top-left corner cell is not a header for anything.
      if ($r === 0 && $c === 0 && $table['header_row'] && $table['header_col'] && static::plainOf($cell['text']) === '') {
        return ['td', ''];
      }
      if ($r === 0 && $table['header_row']) {
        return ['th', 'col'];
      }
      if ($c === 0 && $table['header_col']) {
        return ['th', 'row'];
      }
      return ['td', ''];
    }
    if ($type === 'td') {
      return ['td', ''];
    }
    $scope = $cell['scope'];
    if ($scope === 'auto') {
      $scope = $r === 0 ? 'col' : 'row';
    }
    return ['th', $scope];
  }

}
