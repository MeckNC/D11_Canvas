<?php

declare(strict_types=1);

namespace Drupal\data_stat_cards;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_component_base\ComponentColors;

/**
 * Meck palette: card accents, section backgrounds and contrast checks.
 *
 * The meck theme classes (bg-meckco-*) are printed so the site's own colors
 * apply; this module's CSS carries the same colors as fallbacks so the cards
 * also look right in other themes.
 *
 * Accent colors are decorative only: they color a bar at the top of the card
 * and never carry meaning or sit behind text. Poppy red (#ef3e3d) is offered
 * as an accent and an icon color (a highlight), never as a background
 * behind text: no section background, card or trend chip uses it. All card
 * text sits on white and all section text on the chosen background; every
 * pair is checked here
 * (text 4.5:1, focus ring 3:1) and shown on the settings page.
 */
final class StatCardStyles {

  /**
   * Minimum text contrast (WCAG 1.4.3).
   */
  public const MIN_TEXT = 4.5;

  /**
   * Minimum non-text contrast for the focus ring (WCAG 1.4.11).
   */
  public const MIN_UI = 3.0;

  /**
   * Card accents: the meck primaryColor and secondaryColor values.
   *
   * Keys and labels match the meck theme colors enum. Accents are decorative
   * bars (aria-hidden), so they need no text contrast.
   */
  public const ACCENTS = [
    'primary-color-teal' => [
      'label' => 'Teal',
      'classes' => 'bg-meckco-primary-color-teal',
      'color' => '#00768a',
    ],
    'primary-color-poppy-red' => [
      'label' => 'Poppy red',
      'classes' => 'bg-meckco-primary-color-poppy-red',
      'color' => '#ef3e3d',
    ],
    'primary-color-poppy-red-adjusted' => [
      'label' => 'Poppy red adjusted',
      'classes' => 'bg-meckco-primary-color-poppy-red-adjusted',
      'color' => '#d93838',
    ],
    'primary-color-purple' => [
      'label' => 'Purple',
      'classes' => 'bg-meckco-primary-color-purple',
      'color' => '#211746',
    ],
    'secondary-color-cool-gray' => [
      'label' => 'Cool gray',
      'classes' => 'bg-meckco-secondary-color-cool-gray',
      'color' => '#a1a1a4',
    ],
    'secondary-color-gold' => [
      'label' => 'Gold',
      'classes' => 'bg-meckco-secondary-color-gold',
      'color' => '#c1962e',
    ],
    'secondary-color-blue' => [
      'label' => 'Blue',
      'classes' => 'bg-meckco-secondary-color-blue',
      'color' => '#5aa3d2',
    ],
    'secondary-color-green' => [
      'label' => 'Green',
      'classes' => 'bg-meckco-secondary-color-green',
      'color' => '#b0d239',
    ],
    'secondary-color-logo-blue' => [
      'label' => 'Logo blue',
      'classes' => 'bg-meckco-secondary-color-logo-blue',
      'color' => '#001e62',
    ],
  ];

  /**
   * Font Awesome icon colors (1.3.0): the meck colors.highlight values.
   *
   * Same keys as the theme's icon-fa atom (meckco-{key} classes, see the
   * theme's _icon.scss). Each icon sits on a light tint of its own color
   * (badge); only colors that reach 3:1 on that tint are offered, so the
   * light secondary colors and white are left out. Icons are decorative
   * (aria-hidden).
   */
  public const ICON_COLORS = [
    'primary-color-purple' => [
      'label' => 'Purple',
      'color' => '#211746',
      'badge' => '#efedf5',
    ],
    'primary-color-teal' => [
      'label' => 'Teal',
      'color' => '#00768a',
      'badge' => '#e6f3f5',
    ],
    'secondary-color-logo-blue' => [
      'label' => 'Logo blue',
      'color' => '#001e62',
      'badge' => '#e8ecf5',
    ],
    'primary-color-poppy-red' => [
      'label' => 'Poppy red',
      'color' => '#ef3e3d',
      'badge' => '#fdecec',
    ],
    'primary-color-poppy-red-adjusted' => [
      'label' => 'Poppy red adjusted',
      'color' => '#d93838',
      'badge' => '#fbebeb',
    ],
    'text-color-black' => [
      'label' => 'Black',
      'color' => '#333333',
      'badge' => '#ebebeb',
    ],
    'text-color-adjusted-cool-gray' => [
      'label' => 'Adjusted cool gray',
      'color' => '#5d594d',
      'badge' => '#efeeed',
    ],
  ];

  /**
   * The default icon color.
   */
  public const DEFAULT_ICON_COLOR = 'primary-color-purple';

  /**
   * Font Awesome styles, as in the theme's icon-fa atom (fa-{style}).
   */
  public const ICON_STYLES = [
    'solid' => 'Solid',
    'light' => 'Light',
    'thin' => 'Thin',
    'duotone' => 'Duotone',
    'brands' => 'Brands',
  ];

  /**
   * Trend chip colors (text on chip background), by meaning.
   *
   * The direction is always in words; the color only backs it up. None of
   * these uses poppy red #ef3e3d behind text.
   */
  public const CHIPS = [
    'good' => ['text' => '#005f6f', 'background' => '#e6f3f5', 'border' => '#b3d9df'],
    'bad' => ['text' => '#a8201f', 'background' => '#fbeaea', 'border' => '#f0c2c2'],
    'neutral' => ['text' => '#3d4551', 'background' => '#eff0f1', 'border' => '#d6d8db'],
  ];

  /**
   * Accent keys saved by 1.0.x, mapped to the meck values (same colors).
   */
  public const LEGACY_ACCENTS = [
    'meck_purple' => 'primary-color-purple',
    'meck_teal' => 'primary-color-teal',
    'meck_poppy_red' => 'primary-color-poppy-red-adjusted',
    'meck_logo_blue' => 'secondary-color-logo-blue',
    'meck_blue' => 'secondary-color-blue',
    'meck_gold' => 'secondary-color-gold',
    'meck_green' => 'secondary-color-green',
    'meck_cool_gray' => 'secondary-color-cool-gray',
  ];

  /**
   * The default accent.
   */
  public const DEFAULT_ACCENT = 'primary-color-purple';

  /**
   * Section backgrounds: '' (none) and the meck bgColor values.
   *
   * Classes are the meck theme's bg-meckco-* classes; the hex values are
   * used for the contrast checks and by the module CSS on other themes.
   */
  public const BACKGROUNDS = [
    '' => [
      'label' => 'None (white)',
      'classes' => '',
      'background' => '#ffffff',
    ],
    'color-overlay-gray' => [
      'label' => 'Overlay gray',
      'classes' => 'bg-meckco-color-overlay-gray',
      'background' => '#f5f5f6',
    ],
    'color-faded-purple' => [
      'label' => 'Faded purple',
      'classes' => 'bg-meckco-color-faded-purple',
      'background' => '#f5f5fa',
    ],
  ];

  /**
   * Background keys saved by 1.0.x, mapped to the meck values.
   */
  public const LEGACY_BACKGROUNDS = [
    'white' => '',
    'faded_purple' => 'color-faded-purple',
  ];

  /**
   * Text colors on the section background (heading, intro, intro links).
   */
  public const SECTION_TEXT = [
    'heading' => '#211746',
    'text' => '#1b1b1b',
    'link' => '#1a4480',
    'focus' => '#1a4480',
  ];

  /**
   * Card colors.
   *
   * Cards are always white so text contrast never depends on the accent or
   * the section background.
   */
  public const CARD = [
    'background' => '#ffffff',
    'label' => '#1b1b1b',
    'value' => '#211746',
    'trend' => '#1b1b1b',
    'meta' => '#5d594d',
    'link' => '#1a4480',
    'focus' => '#1a4480',
  ];

  /**
   * Accent options for a select list.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by machine name.
   */
  public static function accentOptions(): array {
    $options = [];
    foreach (self::ACCENTS as $key => $accent) {
      // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
      $options[$key] = new TranslatableMarkup($accent['label']);
    }
    return $options;
  }

  /**
   * Background options for a select list (only those that pass).
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by machine name.
   */
  public static function backgroundOptions(): array {
    $options = [];
    foreach (self::BACKGROUNDS as $key => $background) {
      if (self::checkBackground($key) === []) {
        // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
        $options[$key] = new TranslatableMarkup($background['label']);
      }
    }
    return $options;
  }

  /**
   * Icon color options for a select list (only those reaching 3:1).
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by meck highlight value.
   */
  public static function iconColorOptions(): array {
    $options = [];
    foreach (self::ICON_COLORS as $key => $color) {
      if (self::ratio($color['color'], $color['badge']) >= self::MIN_UI) {
        // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
        $options[$key] = new TranslatableMarkup($color['label']);
      }
    }
    return $options;
  }

  /**
   * Icon style options for a select list.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by Font Awesome style.
   */
  public static function iconStyleOptions(): array {
    $options = [];
    foreach (self::ICON_STYLES as $key => $label) {
      // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
      $options[$key] = new TranslatableMarkup($label);
    }
    return $options;
  }

  /**
   * Returns a valid icon color key (falls back to purple).
   */
  public static function iconColorKey(string $key): string {
    $key = self::paletteKey($key, 'highlight', array_keys(self::ICON_COLORS));
    if (isset(self::iconColorOptions()[$key])) {
      return $key;
    }
    return self::refOk($key, 'icon') ? $key : self::DEFAULT_ICON_COLOR;
  }

  /**
   * Returns a valid icon style (falls back to solid).
   */
  public static function iconStyleKey(string $key): string {
    return isset(self::ICON_STYLES[$key]) ? $key : 'solid';
  }

  /**
   * Returns an accent, falling back to purple.
   *
   * @return array{label: string, classes: string, color: string}
   *   The accent.
   */
  public static function accent(string $key): array {
    $key = self::accentKey($key);
    if (ComponentColors::isRef($key)) {
      // 1.4.0: a palette color from any group, printed as an inline
      // --dsc-accent on the card (no theme class).
      return [
        'label' => ComponentColors::label($key),
        'classes' => '',
        'color' => (string) ComponentColors::hex($key),
        'style' => '--dsc-accent: ' . ComponentColors::cssValue($key),
      ];
    }
    return self::ACCENTS[$key] + ['style' => ''];
  }

  /**
   * Returns a valid accent key.
   */
  public static function accentKey(string $key): string {
    $key = self::LEGACY_ACCENTS[$key] ?? $key;
    // 1.3.3: the MeckNC Colors picker submits palette refs.
    $key = self::paletteKey($key, 'accent', array_keys(self::ACCENTS));
    if (isset(self::ACCENTS[$key])) {
      return $key;
    }
    // 1.4.0: any visible palette color that passes 3:1 on the white card.
    return self::refOk($key, 'accent') ? $key : self::DEFAULT_ACCENT;
  }

  /**
   * TRUE for a palette ref this component can draw for a role (1.4.0).
   *
   * - accent: 3:1 on the white card (decorative bar).
   * - icon: 3:1 against its own badge tint.
   * - background: every section text color keeps its ratio.
   */
  public static function refOk(string $key, string $role): bool {
    if (!ComponentColors::isRef($key) || ComponentColors::cssValue($key) === NULL) {
      return FALSE;
    }
    $hex = (string) ComponentColors::hex($key);
    return match ($role) {
      'accent' => self::ratio($hex, self::CARD['background']) >= self::MIN_UI,
      'icon' => self::ratio($hex, self::tint($hex)) >= self::MIN_UI,
      'background' => self::checkHex($hex) === [],
      default => FALSE,
    };
  }

  /**
   * The badge tint of an icon color: 12% of the color on white.
   *
   * The same mix the stylesheet makes with color-mix() for palette refs.
   */
  public static function tint(string $hex): string {
    $hex = ltrim($hex, '#');
    $out = '#';
    foreach ([0, 2, 4] as $i) {
      $c = hexdec(substr($hex, $i, 2));
      $out .= sprintf('%02x', (int) round($c * 0.12 + 255 * 0.88));
    }
    return $out;
  }

  /**
   * Inline style of an icon badge for a palette ref ('' for theme names).
   */
  public static function iconStyle(string $key): string {
    return ComponentColors::isRef($key) && ($css = ComponentColors::cssValue($key)) !== NULL ? '--dsc-icon: ' . $css : '';
  }

  /**
   * Inline style of the section for a palette-ref background ('' else).
   */
  public static function backgroundStyle(string $key): string {
    return ComponentColors::isRef($key) && ($css = ComponentColors::cssValue($key)) !== NULL ? '--meck-block-bg: ' . $css : '';
  }

  /**
   * A palette ref (or alias) as the theme name of this role, else unchanged.
   *
   * The MeckNC Colors picker (1.3.3) submits refs such as
   * "county_2020/teal"; they are saved as the theme names, as before.
   *
   * @param string $key
   *   The submitted or saved value.
   * @param string $role
   *   A ComponentColors role.
   * @param string[] $names
   *   The theme names offered.
   */
  public static function paletteKey(string $key, string $role, array $names): string {
    if ($key === '' || in_array($key, $names, TRUE)) {
      return $key;
    }
    $name = ComponentColors::key($key, $role, TRUE, $names);
    return $name !== '' ? $name : $key;
  }

  /**
   * A MeckNC Colors picker for one of the color selects, or the select.
   *
   * @param array $select
   *   The select element (#title, #options, #default_value...).
   * @param string $role
   *   A ComponentColors role.
   *
   * @return array
   *   The picker (only the colors of the select, no shades) when
   *   meck_colors is on, else the select unchanged.
   */
  public static function picker(array $select, string $role): array {
    $names = array_values(array_filter(array_map('strval', array_keys($select['#options'])), static fn (string $k): bool => $k !== ''));
    $empty = array_key_exists('', $select['#options']);
    $extra = array_intersect_key($select, array_flip(['#title', '#description', '#required', '#weight']));
    if ($empty) {
      $extra['#empty_option'] = $select['#options'][''];
    }
    $element = ComponentColors::element($role, $select['#default_value'] ?? '', $extra, $empty, $names);
    if ($element === NULL) {
      return $select;
    }
    // 1.4.0: every visible group, kept to the colors this component can
    // draw with enough contrast (the theme names of the select stay first).
    $check = $select['#meck_check'] ?? NULL;
    if ($check !== NULL) {
      $element['#refs'] = array_values(array_filter($element['#refs'], static fn (string $ref): bool => in_array(ComponentColors::key($ref, $role, TRUE, $names, FALSE), $names, TRUE) || self::refOk($ref, $check)));
    }
    return $element;
  }

  /**
   * Returns a valid background key (falls back to white).
   */
  public static function backgroundKey(string $key): string {
    $key = self::LEGACY_BACKGROUNDS[$key] ?? $key;
    $key = self::paletteKey($key, 'background', array_keys(array_filter(self::BACKGROUNDS, static fn (array $b): bool => $b['classes'] !== '')));
    if (isset(self::backgroundOptions()[$key])) {
      return $key;
    }
    return self::refOk($key, 'background') ? $key : '';
  }

  /**
   * Contrast failures for the section text on a background.
   *
   * @return string[]
   *   Failure descriptions; empty when every pair passes.
   */
  public static function checkBackground(string $key): array {
    return self::checkHex(self::BACKGROUNDS[$key]['background'] ?? '');
  }

  /**
   * Contrast failures for the section text on a background hex.
   *
   * @return string[]
   *   Failure descriptions; empty when every pair passes.
   */
  public static function checkHex(string $bg): array {
    $fail = [];
    foreach (self::SECTION_TEXT as $name => $color) {
      $min = $name === 'focus' ? self::MIN_UI : self::MIN_TEXT;
      $ratio = self::ratio($color, $bg);
      if ($ratio < $min) {
        $fail[] = sprintf('%s %.2f:1 < %.1f:1', $name, $ratio, $min);
      }
    }
    return $fail;
  }

  /**
   * Contrast ratios for the card text, keyed by role.
   *
   * @return array<string, float>
   *   Ratios against the white card.
   */
  public static function cardRatios(): array {
    $out = [];
    foreach (self::CARD as $name => $color) {
      if ($name !== 'background') {
        $out[$name] = round(self::ratio($color, self::CARD['background']), 2);
      }
    }
    return $out;
  }

  /**
   * WCAG contrast ratio of two #rrggbb colors (0 if either is invalid).
   */
  public static function ratio(string $a, string $b): float {
    $la = self::luminance($a);
    $lb = self::luminance($b);
    if ($la === NULL || $lb === NULL) {
      return 0.0;
    }
    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
  }

  /**
   * Relative luminance of a #rrggbb color.
   */
  public static function luminance(string $hex): ?float {
    if (!preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $hex, $m)) {
      return NULL;
    }
    $channel = static function (string $h): float {
      $c = hexdec($h) / 255;
      return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * $channel($m[1]) + 0.7152 * $channel($m[2]) + 0.0722 * $channel($m[3]);
  }

}
