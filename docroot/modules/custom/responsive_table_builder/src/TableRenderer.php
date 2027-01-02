<?php

declare(strict_types=1);

namespace Drupal\responsive_table_builder;

use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Markup;

/**
 * Turns normalized table data into a render array for the SDC component.
 *
 * All header/label/ARIA wiring is computed here so the Twig template stays
 * simple and the same output is produced by the block and the formatter.
 */
final class TableRenderer {

  /**
   * Builds the render array for one table.
   *
   * @param array $data
   *   Table data (normalized again here, as a safety net).
   * @param string $seed
   *   A string unique to where the table lives (block, entity field delta).
   *   Used to build stable, unique HTML IDs.
   */
  public static function build(array $data, string $seed): array {
    $table = TableData::normalize($data);
    if (!TableData::hasCellContent($table)) {
      return [];
    }
    $id = Html::getUniqueId('rtb-' . substr(hash('sha256', $seed . json_encode($table)), 0, 10));

    // Pass 1: resolve every cell's tag/scope and give each header an ID.
    $resolved = [];
    foreach ($table['rows'] as $r => $row) {
      foreach ($row as $c => $cell) {
        [$tag, $scope] = TableData::resolveCell($table, $r, $c);
        $resolved[$r][$c] = [
          'tag' => $tag,
          'scope' => $scope,
          'id' => $tag === 'th' ? "$id-h$r-$c" : '',
          'plain' => TableData::plainOf($cell['text']),
        ];
      }
    }

    // Header color style (only styles that pass 4.5:1 are ever returned).
    $style = TableSettings::headerStyle($table['header_style']);
    $target = $table['header_style_target'];
    // 1.6.0: the colors come only from --rtb-hs-bg / --rtb-hs-fg, so a styled
    // header looks the same in any theme. The style's theme classes stay in
    // the configuration (older releases read them) but are not printed.
    $style_classes = $style ? ['rtb__cell--hs'] : [];

    // Pass 2: headers attribute and stacked-mode labels.
    $head_rows = [];
    $body_rows = [];
    $has_head = $table['header_row'];
    foreach ($table['rows'] as $r => $row) {
      $cells = [];
      foreach ($row as $c => $cell) {
        $info = $resolved[$r][$c];
        $headers = [];
        $label = '';
        // Nearest column header above this cell.
        for ($i = $r - 1; $i >= 0; $i--) {
          if ($resolved[$i][$c]['tag'] === 'th' && $resolved[$i][$c]['scope'] === 'col') {
            $headers[] = $resolved[$i][$c]['id'];
            $label = $resolved[$i][$c]['plain'];
            break;
          }
        }
        // Row headers to the left of this cell.
        for ($j = 0; $j < $c; $j++) {
          if ($resolved[$r][$j]['tag'] === 'th' && $resolved[$r][$j]['scope'] === 'row') {
            $headers[] = $resolved[$r][$j]['id'];
          }
        }
        $is_row_header = $info['tag'] === 'th' && $info['scope'] === 'row';
        $is_col_header = $info['tag'] === 'th' && $info['scope'] === 'col';
        $classes = ['rtb__cell'];
        if ($is_row_header) {
          $classes[] = 'rtb__cell--rowheader';
        }
        elseif ($is_col_header) {
          $classes[] = 'rtb__cell--colheader';
        }
        if ($info['plain'] === '' && !str_contains($cell['text'], '<')) {
          $classes[] = 'rtb__cell--empty';
        }
        // Row alignment (1.5.2); '' follows the theme (no class).
        if ($cell['align'] !== '') {
          $classes[] = 'rtb__cell--align-' . $cell['align'];
        }
        if ($cell['valign'] !== '') {
          $classes[] = 'rtb__cell--valign-' . $cell['valign'];
        }
        if ($style_classes && (($is_col_header && $target !== 'row') || ($is_row_header && $target !== 'col'))) {
          $classes = array_merge($classes, $style_classes);
        }
        $cells[] = [
          'tag' => $info['tag'],
          'scope' => $info['scope'],
          'role' => $is_row_header ? 'rowheader' : ($is_col_header ? 'columnheader' : 'cell'),
          'id' => $info['id'],
          'headers' => implode(' ', $headers),
          // Row headers are the card heading in stacked mode: no label.
          'label' => ($is_row_header || ($r === 0 && $has_head)) ? '' : $label,
          'content' => static::content($cell),
          'class' => implode(' ', $classes),
        ];
      }
      if ($r === 0 && $has_head) {
        $head_rows[] = ['cells' => $cells];
      }
      else {
        $body_rows[] = ['cells' => $cells];
      }
    }

    $chart = TableChart::build($table);
    return [
      '#type' => 'component',
      // Header styles come from site configuration.
      '#cache' => [
        'tags' => ['config:' . TableSettings::CONFIG],
        // 1.6.3: the meck_head library depends on the active theme.
        'contexts' => ['theme'],
      ],
      // Row alignment classes (a separate file: the component CSS is generated)
      // and, on the meck theme, the first header row link colors (1.6.3).
      '#attached' => ['library' => $chart ? [...static::libraries(), 'responsive_table_builder/chart'] : static::libraries()],
      '#component' => 'responsive_table_builder:responsive-table',
      '#props' => [
        'id' => $id,
        'caption' => $table['caption'],
        'caption_hidden' => $table['caption_display'] === 'hidden' || $chart !== NULL,
        'chart' => $chart ?? [],
        'chart_title' => $table['caption_display'] === 'hidden' ? '' : $table['caption'],
        'description' => $table['description'],
        'mobile_mode' => $table['mobile_mode'],
        'breakpoint' => $table['breakpoint'],
        'preset' => in_array($table['breakpoint'], TableData::BREAKPOINTS, TRUE) ? (string) $table['breakpoint'] : 'custom',
        'head_rows' => $head_rows,
        'body_rows' => $body_rows,
        'header_style' => $style ? TableSettings::styleKey($table['header_style']) : '',
        'header_bg' => $style['background'] ?? '',
        'header_fg' => $style['text'] ?? '',
      ],
    ];
  }

  /**
   * The theme whose first header row is teal with white text (1.6.3).
   */
  public const MECK_THEME = 'meck';

  /**
   * Libraries attached to every table.
   *
   * @return string[]
   *   The align library, plus meck_head while the meck theme is active.
   */
  public static function libraries(): array {
    $libraries = ['responsive_table_builder/align'];
    if (static::meckThemeActive()) {
      $libraries[] = 'responsive_table_builder/meck_head';
    }
    return $libraries;
  }

  /**
   * TRUE when the active theme is the meck theme or one of its sub-themes.
   */
  public static function meckThemeActive(): bool {
    if (!\Drupal::hasService('theme.manager')) {
      return FALSE;
    }
    $theme = \Drupal::service('theme.manager')->getActiveTheme();
    return $theme->getName() === static::MECK_THEME
      || isset($theme->getBaseThemeExtensions()[static::MECK_THEME]);
  }

  /**
   * Returns the render array for one cell's content.
   *
   * Cells with a text format are filtered by that format (processed_text, the
   * same as any formatted text field; this also bubbles the format's cache
   * tags and attachments). Cells from version 1.0 have no format: their HTML
   * was already reduced to a few inline tags by TableData::sanitizeHtml().
   */
  public static function content(array $cell): array {
    $text = (string) $cell['text'];
    if ($text === '') {
      return ['#markup' => ''];
    }
    if (($cell['format'] ?? '') === '') {
      return ['#markup' => Markup::create(TableData::sanitizeHtml($text))];
    }
    // A cell that is one paragraph does not need the paragraph's margins.
    if (preg_match('#^<p>((?:(?!<p[\s>]).)*)</p>$#s', $text, $m)) {
      $text = $m[1];
    }
    // Filtered with the cell's saved format; a missing or disabled format
    // falls back to plain text instead of an empty cell.
    return FormattedText::build($text, $cell['format'], 'a table cell');
  }

}
