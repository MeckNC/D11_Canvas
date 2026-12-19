<?php

declare(strict_types=1);

namespace Drupal\meck_typography;

use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;

/**
 * H2 accent bar colors in the editors' Styles dropdown (1.1.1).
 *
 * Adds one style per bar color class (PaletteColor::barClasses(), for
 * example "H2 bar: Teal (County 2027)" => <h2 class="meck-bar-county-2027-
 * teal">) and "H2 bar: none", to every CKEditor 5 text format that has the
 * Styles plugin (Filtered HTML and Full HTML), and allows those classes on
 * <h2> in the format's HTML filter so they are kept. Styles and classes it
 * added before are replaced; other styles are left alone.
 */
final class EditorBarStyles {

  /**
   * Label prefix of the styles this adds (how earlier ones are found).
   */
  public const PREFIX = 'H2 bar: ';

  /**
   * Updates every format; returns what changed, by format id.
   *
   * @return array<string, int>
   *   Format id => number of bar styles now in its dropdown.
   */
  public static function apply(): array {
    $classes = PaletteColor::barClasses();
    if (!$classes || !class_exists(Editor::class)) {
      return [];
    }
    $styles = [];
    foreach ($classes as $class => $c) {
      $styles[] = [
        'label' => self::PREFIX . $c['label'] . ' (' . $c['group'] . ')',
        'element' => '<h2 class="' . $class . '">',
      ];
    }
    // Every H2 has a bar (Mike, Dec. 19, 2026): no "H2 bar: none" style.
    $names = array_keys($classes);

    $done = [];
    foreach (Editor::loadMultiple() as $id => $editor) {
      if ($editor->getEditor() !== 'ckeditor5') {
        continue;
      }
      $settings = $editor->getSettings();
      if (!isset($settings['plugins']['ckeditor5_style'])) {
        continue;
      }
      $format = FilterFormat::load($id);
      if (!$format) {
        continue;
      }
      // The HTML filter (when on) must allow the classes on <h2>.
      $filters = $format->get('filters');
      if (!empty($filters['filter_html']['status'])) {
        $allowed = (string) ($filters['filter_html']['settings']['allowed_html'] ?? '');
        $allowed = self::allowClasses($allowed, $names);
        $format->setFilterConfig('filter_html', ['settings' => ['allowed_html' => $allowed] + ($filters['filter_html']['settings'] ?? [])] + $filters['filter_html']);
        $format->save();
      }
      $kept = array_values(array_filter((array) ($settings['plugins']['ckeditor5_style']['styles'] ?? []), static fn($s) => !str_starts_with((string) ($s['label'] ?? ''), self::PREFIX)));
      $settings['plugins']['ckeditor5_style']['styles'] = array_merge($kept, $styles);
      // Source editing lists allowed tags too: keep it in step.
      if (isset($settings['plugins']['ckeditor5_sourceEditing']['allowed_tags']) && !empty($filters['filter_html']['status'])) {
        $settings['plugins']['ckeditor5_sourceEditing']['allowed_tags'] = array_values(array_map(
          static fn($tag) => str_starts_with((string) $tag, '<h2') ? self::allowClasses((string) $tag, $names) : $tag,
          (array) $settings['plugins']['ckeditor5_sourceEditing']['allowed_tags'],
        ));
      }
      $editor->setSettings($settings)->save();
      $done[$id] = count($styles);
    }
    return $done;
  }

  /**
   * Adds classes to the <h2 ...> entry of an allowed-HTML string.
   */
  public static function allowClasses(string $allowed, array $names): string {
    if (!preg_match('~<h2\b([^>]*)>~', $allowed, $m)) {
      return trim($allowed . ' <h2 class="' . implode(' ', $names) . '">');
    }
    $attrs = $m[1];
    if (preg_match('~\bclass(?:="([^"]*)")?~', $attrs, $c)) {
      if (!isset($c[1])) {
        // class with no list: every class is already allowed.
        return $allowed;
      }
      $list = array_filter(preg_split('/\s+/', trim($c[1])), static fn($x) => $x !== '' && !str_starts_with($x, 'meck-bar-'));
      $new_attrs = str_replace($c[0], 'class="' . implode(' ', array_unique(array_merge($list, $names))) . '"', $attrs);
    }
    else {
      $new_attrs = $attrs . ' class="' . implode(' ', $names) . '"';
    }
    return str_replace($m[0], '<h2' . $new_attrs . '>', $allowed);
  }

}
