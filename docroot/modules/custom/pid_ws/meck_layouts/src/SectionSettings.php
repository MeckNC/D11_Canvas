<?php

declare(strict_types=1);

namespace Drupal\meck_layouts;

/**
 * Settings, classes and inline style of the six Meck sections.
 *
 * Pure PHP (no services), so it is unit tested and shared by the layout
 * plugin and the later Datum migration (phase 2). The option values are the
 * Datum section values (spacing remove/xs/sm/md/lg/xl, the same column
 * splits, the card container's header alignment and width), so a Datum
 * section maps 1:1. Region machine names are Datum's too (column_one...,
 * row_one...). Labels are Meck's own.
 */
final class SectionSettings {

  /**
   * Kind => label, regions (machine name => label), contained or not.
   */
  public const KINDS = [
    'full_width' => [
      'label' => 'Meck: Full width',
      'regions' => ['column_one' => 'Content'],
      'contained' => FALSE,
    ],
    'one_column' => [
      'label' => 'Meck: One column',
      'regions' => ['column_one' => 'Content'],
      'contained' => TRUE,
    ],
    'two_column' => [
      'label' => 'Meck: Two columns',
      'regions' => ['column_one' => 'First column', 'column_two' => 'Second column'],
      'contained' => TRUE,
    ],
    'three_column' => [
      'label' => 'Meck: Three columns',
      'regions' => ['column_one' => 'First column', 'column_two' => 'Second column', 'column_three' => 'Third column'],
      'contained' => TRUE,
    ],
    'four_column' => [
      'label' => 'Meck: Four columns',
      'regions' => ['column_one' => 'First column', 'column_two' => 'Second column', 'column_three' => 'Third column', 'column_four' => 'Fourth column'],
      'contained' => TRUE,
    ],
    'card_container' => [
      'label' => 'Meck: Card container',
      'regions' => ['row_one' => 'Header (heading and intro)', 'row_two' => 'Cards', 'row_three' => 'Footer (link or button)'],
      'contained' => TRUE,
    ],
  ];

  /**
   * Spacing steps (Datum's), top and bottom padding.
   */
  public const SPACING = [
    'remove' => 'None',
    'xs' => 'Extra small',
    'sm' => 'Small',
    'md' => 'Medium',
    'lg' => 'Large',
    'xl' => 'Extra large',
  ];

  /**
   * Column splits per kind (percent, Datum's values). The first is the default.
   */
  public const COLUMNS = [
    'two_column' => ['50/50', '25/75', '33/67', '67/33', '75/25'],
    'three_column' => ['33/33/33', '50/25/25', '25/50/25', '25/25/50', '20/60/20'],
    'four_column' => ['25/25/25/25', '50/16.6/16.6/16.6', '16.6/16.6/16.6/50'],
  ];

  /**
   * The widths editors pick from, with labels (2.0.41, Mike, Dec. 9, 2026).
   *
   * A two-column section offers 50-50, 67-33 and 75-25 (like core's
   * layout_twocol_section column_widths); a three-column section offers
   * 33-33-33, 25-50-25 and 20-60-20. Every split in COLUMNS still renders,
   * so a section saved with another split (25/75, 50/25/25...) keeps it;
   * its form lists the saved split too until another width is chosen.
   */
  public const COLUMN_CHOICES = [
    'two_column' => [
      '50/50' => '50-50 (equal columns)',
      '67/33' => '67-33 (wide left, narrow right)',
      '75/25' => '75-25 (wider left, narrow right)',
    ],
    'three_column' => [
      '33/33/33' => '33-33-33 (equal columns)',
      '25/50/25' => '25-50-25 (wide middle)',
      '20/60/20' => '20-60-20 (wider middle)',
    ],
  ];

  /**
   * Width choices for a section's form.
   *
   * The offered widths, plus the saved split when it is not one of them (so
   * saving keeps it).
   *
   * @return array<string, string>
   *   Split => label (untranslated).
   */
  public static function columnOptions(string $kind, string $saved): array {
    if (!isset(self::COLUMNS[$kind])) {
      return [];
    }
    $options = self::COLUMN_CHOICES[$kind] ?? array_combine(self::COLUMNS[$kind], self::COLUMNS[$kind]);
    if ($saved !== '' && !isset($options[$saved]) && in_array($saved, self::COLUMNS[$kind], TRUE)) {
      $options[$saved] = str_replace('/', '-', $saved) . ' (current width)';
    }
    return $options;
  }

  /**
   * Gap between columns. Datum: '' / grid-gap-sm / grid-gap / grid-gap-lg.
   */
  public const GAPS = ['none' => 'None', 'sm' => 'Small', 'md' => 'Medium', 'lg' => 'Large'];

  /**
   * Card container options.
   */
  public const HEADER_ALIGN = ['center' => 'Centered', 'left' => 'Left'];
  public const WIDTHS = ['12' => 'Full', '10' => 'Five sixths', '8' => 'Two thirds'];
  public const CARDS_PER_ROW = ['2' => '2', '3' => '3', '4' => '4'];

  /**
   * Text colors offered automatically on a background (both palette colors).
   */
  public const WHITE = '#ffffff';
  public const BLACK = '#333333';

  /**
   * Black, for colors where County black is too light (2.0.53).
   */
  public const PURE_BLACK = '#000000';

  /**
   * The region machine names of a kind.
   *
   * @return string[]
   */
  public static function regions(string $kind): array {
    return array_keys(self::KINDS[$kind]['regions'] ?? []);
  }

  /**
   * The defaults of a kind.
   *
   * A new section starts with Medium outer space (2.0.47). Inner stays None:
   * outer space already pads a colored section inside its color, and any
   * inner size would inset a full-width section's content.
   */
  public static function defaults(string $kind): array {
    $d = ['bg_color' => '', 'spacing_outer' => 'md', 'spacing_inner' => 'remove'];
    if (isset(self::COLUMNS[$kind])) {
      $d['columns'] = self::COLUMNS[$kind][0];
      $d['gap'] = 'md';
    }
    if ($kind === 'card_container') {
      $d['header_align'] = 'center';
      $d['width'] = '12';
      $d['cards_per_row'] = '3';
    }
    return $d;
  }

  /**
   * Saved settings with every unknown value replaced by the default.
   */
  public static function normalize(string $kind, array $values): array {
    $d = self::defaults($kind);
    $pick = static function (string $key, array $allowed) use ($values, $d) {
      $v = isset($values[$key]) && is_scalar($values[$key]) ? (string) $values[$key] : '';
      return in_array($v, $allowed, TRUE) ? $v : $d[$key];
    };
    $out = [
      'bg_color' => self::isRef($values['bg_color'] ?? NULL) ? (string) $values['bg_color'] : '',
      'spacing_outer' => $pick('spacing_outer', array_keys(self::SPACING)),
      'spacing_inner' => $pick('spacing_inner', array_keys(self::SPACING)),
    ];
    if (isset(self::COLUMNS[$kind])) {
      $out['columns'] = $pick('columns', self::COLUMNS[$kind]);
      $out['gap'] = $pick('gap', array_keys(self::GAPS));
    }
    if ($kind === 'card_container') {
      $out['header_align'] = $pick('header_align', array_keys(self::HEADER_ALIGN));
      $out['width'] = $pick('width', array_map('strval', array_keys(self::WIDTHS)));
      $out['cards_per_row'] = $pick('cards_per_row', array_map('strval', array_keys(self::CARDS_PER_ROW)));
    }
    return $out;
  }

  /**
   * A MeckNC Colors palette ref ("group/key" or "group/key:dark-2").
   */
  public static function isRef(mixed $value): bool {
    return is_string($value) && (bool) preg_match('/^[a-z0-9_]+\/[a-z0-9_]+(:(dark|light)-[1-6])?$/', $value);
  }

  /**
   * CSS classes of the section root. Theme independent (meck-section*).
   *
   * @return string[]
   */
  public static function classes(string $kind, array $s): array {
    $c = [
      'meck-section',
      'meck-section--' . str_replace('_', '-', $kind),
      'meck-section--outer-' . $s['spacing_outer'],
      'meck-section--inner-' . $s['spacing_inner'],
    ];
    if (!empty(self::KINDS[$kind]['contained'])) {
      $c[] = 'meck-section--contained';
    }
    if (isset($s['columns'])) {
      $c[] = 'meck-section--cols-' . str_replace(['/', '.'], ['-', '_'], $s['columns']);
      $c[] = 'meck-section--gap-' . $s['gap'];
    }
    if ($kind === 'card_container') {
      $c[] = 'meck-section--header-' . $s['header_align'];
      $c[] = 'meck-section--width-' . $s['width'];
      $c[] = 'meck-section--cards-' . $s['cards_per_row'];
    }
    if ($s['bg_color'] !== '') {
      $c[] = 'meck-section--has-bg';
    }
    return $c;
  }

  /**
   * The grid-template-columns value of a split ("1fr 2fr"), or NULL.
   */
  public static function gridTemplate(?string $columns): ?string {
    if ($columns === NULL) {
      return NULL;
    }
    return implode(' ', array_map(static fn(string $p): string => rtrim(rtrim(number_format((float) $p, 1, '.', ''), '0'), '.') . 'fr', explode('/', $columns)));
  }

  /**
   * The inline style: background, readable text and the column split.
   *
   * @param array $s
   *   Normalized settings.
   * @param string|null $bg_css
   *   The palette CSS value of the background ("var(--meck-..., #hex)").
   * @param string|null $bg_hex
   *   Its hex, for the automatic text color.
   */
  public static function style(array $s, ?string $bg_css = NULL, ?string $bg_hex = NULL): string {
    $out = [];
    if ($s['bg_color'] !== '' && $bg_css !== NULL) {
      $out[] = '--meck-section-bg: ' . $bg_css;
      $text = $bg_hex !== NULL ? self::textOn($bg_hex) : NULL;
      if ($text !== NULL) {
        $out[] = '--meck-section-text: ' . $text;
      }
    }
    if (isset($s['columns'])) {
      $out[] = '--meck-section-cols: ' . self::gridTemplate($s['columns']);
    }
    return implode('; ', $out);
  }

  /**
   * Whether a background is a light neutral: white or light grey (2.0.42).
   *
   * Light (dark text reads best on it) and nearly without color (the
   * channels differ by at most 8), such as #f5f5f6. Brand heading colors
   * (navy, teal) keep their contrast on these.
   */
  public static function lightNeutral(string $hex): bool {
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
      $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
      return FALSE;
    }
    $rgb = array_map('hexdec', str_split($hex, 2));
    return max($rgb) - min($rgb) <= 8 && min($rgb) >= 0xE0;
  }

  /**
   * White or County black, whichever reaches 4.5:1 (the higher); else pure
   * black when it does; else NULL.
   *
   * 2.0.53 (Mike, Dec. 19, 2026): the MeckNC Colors (Figma) pairings use
   * black text on colors such as Light Orange #DF663D (6.1:1, AA), where
   * County black reaches only 3.7:1. Such sections now get black text
   * instead of no background.
   */
  public static function textOn(string $hex): ?string {
    $w = self::ratio(self::WHITE, $hex);
    $b = self::ratio(self::BLACK, $hex);
    $best = $w >= $b ? [self::WHITE, $w] : [self::BLACK, $b];
    if ($best[1] >= 4.5) {
      return $best[0];
    }
    return self::ratio(self::PURE_BLACK, $hex) >= 4.5 ? self::PURE_BLACK : NULL;
  }

  /**
   * WCAG contrast ratio of two #rrggbb colors.
   */
  public static function ratio(string $a, string $b): float {
    $l = static function (string $hex): float {
      $hex = ltrim($hex, '#');
      $c = [];
      foreach ([0, 2, 4] as $i) {
        $v = hexdec(substr($hex, $i, 2)) / 255;
        $c[] = $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
      }
      return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    $x = $l($a);
    $y = $l($b);
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
  }

}
