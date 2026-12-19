<?php

declare(strict_types=1);

namespace Drupal\meck_typography;

use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_colors\TokenBuilder as ColorTokens;

/**
 * Style "Color" fields through the MeckNC Colors picker (1.0.9).
 *
 * The fields use the shared meck_colors button + dialog swatch picker
 * (#type meck_color_picker) when meck_colors is enabled, else the plain hex
 * box of 1.0.8. The stored value does not change: a style's "color" is still
 * a "#RRGGBB" hex (or '' to inherit), so the token CSS and the front end
 * stay exactly as they are and no update hook is needed.
 *
 * - Showing a saved hex: refForHex() finds the palette color with the same
 *   hex. Base colors win over shades; visible colors only; groups in this
 *   order: the site default group, County 2020 (the meck theme's colors,
 *   as in meck_component_base ComponentColors), then the others in palette
 *   order. Several colors can share a hex (#333333 is County 2020 Black and
 *   Park and Rec Dark Gray 400); any of them saves the same hex.
 * - A saved hex with no palette color is kept: the picker shows it first,
 *   as "Current color (not in MeckNC Colors)", and saving the form without
 *   picking keeps it byte for byte. It is never replaced silently. Once a
 *   palette color is picked and saved it is gone from the list.
 * - Saving: hexForValue() turns the picked ref back into its hex
 *   (upper case). Picking the color the field already showed keeps the
 *   saved string unchanged.
 */
final class PaletteColor {

  /**
   * The group tried right after the site default (the meck theme colors).
   */
  public const THEME_GROUP = 'county_2020';

  /**
   * TRUE when the meck_colors picker and palette can be used.
   */
  public static function available(): bool {
    return \Drupal::hasContainer()
      && \Drupal::moduleHandler()->moduleExists('meck_colors')
      && \Drupal::hasService('meck_colors.palette')
      && \Drupal::service('plugin.manager.element_info')->hasDefinition('meck_color_picker');
  }

  /**
   * The palette service.
   */
  protected static function palette(): object {
    return \Drupal::service('meck_colors.palette');
  }

  /**
   * Visible group ids in matching order.
   *
   * @return string[]
   *   The site default group, County 2020, then the rest in palette order.
   */
  public static function groupOrder(): array {
    $palette = static::palette();
    $ids = array_keys($palette->groups());
    $first = array_values(array_filter([$palette->defaultGroupId(), self::THEME_GROUP], static fn($g) => $g !== NULL && in_array($g, $ids, TRUE)));
    return array_values(array_unique(array_merge($first, $ids)));
  }

  /**
   * Every visible base color ref, in picker order.
   *
   * @return string[]
   *   Refs such as "county_2020/purple".
   */
  public static function baseRefs(): array {
    $palette = static::palette();
    $refs = [];
    foreach (array_keys($palette->groups()) as $gid) {
      foreach (array_keys($palette->colors($gid)) as $key) {
        $refs[] = $gid . '/' . $key;
      }
    }
    return $refs;
  }

  /**
   * The palette ref with the same hex, or NULL when there is none.
   *
   * @param string $hex
   *   A saved color.
   * @param bool $shades
   *   Also match shades (after every base color).
   */
  public static function refForHex(string $hex, bool $shades = TRUE): ?string {
    $hex = Accessibility::normalizeHex($hex);
    if ($hex === NULL) {
      return NULL;
    }
    $palette = static::palette();
    $order = static::groupOrder();
    foreach ($order as $gid) {
      foreach ($palette->colors($gid) as $key => $c) {
        if (Accessibility::normalizeHex((string) $c->getHex()) === $hex) {
          return $gid . '/' . $key;
        }
      }
    }
    if (!$shades) {
      return NULL;
    }
    $groups = $palette->groups();
    foreach ($order as $gid) {
      if (!$groups[$gid]->hasShades()) {
        continue;
      }
      foreach (array_keys($palette->colors($gid)) as $key) {
        foreach (ColorTokens::variants() as $v) {
          $ref = $gid . '/' . $key . ':' . $v;
          if (Accessibility::normalizeHex((string) $palette->hex($ref)) === $hex) {
            return $ref;
          }
        }
      }
    }
    return NULL;
  }

  /**
   * The picker element for a style's Color field.
   *
   * @param string $saved
   *   The saved color ('' or a hex).
   * @param string $style_label
   *   The style name, read to screen readers before "Color" (the visible
   *   legend stays "Color").
   * @param bool $shades
   *   FALSE offers the base colors only (the overview page has one picker
   *   per style); the saved shade, if any, is still shown.
   */
  public static function element(string $saved, string $style_label, bool $shades = TRUE): array {
    $saved = trim($saved);
    $ref = $saved === '' ? '' : static::refForHex($saved, TRUE);
    $extra = [];
    $default = '';
    if ($saved !== '' && $ref === NULL) {
      // Not in the palette: keep the saved value as its own choice.
      $hex = Accessibility::normalizeHex($saved) ?? '#FFFFFF';
      $extra[$saved] = [
        'label' => (string) new TranslatableMarkup('Current color (not in MeckNC Colors)'),
        'hex' => $hex,
      ];
      $default = $saved;
    }
    elseif ($ref !== NULL) {
      $default = $ref;
    }
    $element = [
      '#type' => 'meck_color_picker',
      '#title' => Markup::create('<span class="visually-hidden">' . Html::escape($style_label) . ' </span>' . new TranslatableMarkup('Color')),
      '#default_value' => $default,
      '#empty_option' => (string) new TranslatableMarkup('None (inherit)'),
      '#shades' => TRUE,
      '#extra' => $extra,
      '#extra_title' => (string) new TranslatableMarkup('Saved before 1.0.9'),
      '#attributes' => ['data-meck-field' => 'color', 'class' => ['meck-type-color-picker']],
      '#meck_typography_saved' => $saved,
    ];
    if (!$shades) {
      $element['#refs'] = static::baseRefs();
    }
    return $element;
  }

  /**
   * The hex to save for a submitted picker value.
   *
   * @param string $value
   *   Empty (inherit), a palette ref, or the kept non-palette hex.
   * @param string $saved
   *   The color saved before this submit.
   *
   * @return string|null
   *   The hex (or ''), or NULL when the value is not a color.
   */
  public static function hexForValue(string $value, string $saved = ''): ?string {
    $value = trim($value);
    if ($value === '') {
      return '';
    }
    if ($value === trim($saved) && $value !== '' && $value[0] === '#') {
      // The kept non-palette value, unchanged.
      return $value;
    }
    if ($value[0] === '#') {
      return NULL;
    }
    $hex = static::palette()->hex($value);
    if ($hex === NULL) {
      return NULL;
    }
    $hex = Accessibility::normalizeHex($hex);
    if ($hex !== NULL && Accessibility::normalizeHex($saved) === $hex) {
      return trim($saved);
    }
    return $hex;
  }


  /**
   * Accent bar color classes for headings in text (1.1.0).
   *
   * One class per visible base palette color, such as
   * "meck-bar-county-2020-teal" for county_2020/teal. Editors add the class
   * to an H2 in a text editor (Source) to recreate a component's bar color.
   *
   * @return array<string, array{ref: string, label: string, group: string, hex: string, css: string}>
   *   Keyed by class name; empty when the palette is not available.
   */
  public static function barClasses(): array {
    if (!static::available()) {
      return [];
    }
    $palette = static::palette();
    $out = [];
    foreach ($palette->groups() as $gid => $group) {
      foreach (array_keys($palette->colors((string) $gid)) as $key) {
        $ref = $gid . '/' . $key;
        $r = $palette->resolve($ref);
        if (!$r || empty($r['css'])) {
          continue;
        }
        $class = 'meck-bar-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ref)), '-');
        $out[$class] = [
          'ref' => $ref,
          'label' => (string) $r['label'],
          'group' => (string) $group->label(),
          'hex' => (string) ($r['hex'] ?? ''),
          'css' => (string) $r['css'],
        ];
      }
    }
    return $out;
  }

  /**
   * CSS for the accent bar classes, plus meck-bar-none.
   */
  public static function barCss(): string {
    $classes = static::barClasses();
    $lines = ['/* Heading accent bar colors (1.1.0): add a class to an H2 in text. */'];
    foreach ($classes as $class => $c) {
      $lines[] = '.' . $class . ' { --meck-heading-bar: ' . $c['css'] . '; }';
    }
    // 1.x (Mike, Dec. 19, 2026): every H2 has a bar; there is no "none".
    return implode("\n", $lines) . "\n";
  }

}
