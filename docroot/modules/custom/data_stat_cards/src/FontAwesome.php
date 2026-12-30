<?php

declare(strict_types=1);

namespace Drupal\data_stat_cards;

use Drupal\Component\Serialization\Yaml;

/**
 * Font Awesome icons, reusing the meck theme's icon-fa library.
 *
 * The markup is the theme's icon-fa atom:
 * <i class="meckco-fa-icon fa-{style} fa-{icon} meckco-{color}"
 * aria-hidden="true"></i>. The module library data_stat_cards/fontawesome
 * depends on meck/icon-fa; hook_library_info_alter() drops that dependency
 * when the meck theme (or its icon-fa library) is not installed, so sites
 * without the theme get no error. The component then shows its own inline
 * SVG trend arrows and hides card icons (see stat-cards.js).
 */
final class FontAwesome {

  /**
   * The theme library that loads Font Awesome.
   */
  public const THEME = 'meck';

  /**
   * The library name in the theme.
   */
  public const LIBRARY = 'icon-fa';

  /**
   * Font Awesome icons used for the trend directions.
   */
  public const TREND_ICONS = [
    'up' => 'arrow-trend-up',
    'down' => 'arrow-trend-down',
    'flat' => 'arrow-right',
  ];

  /**
   * Whether the meck theme and its icon-fa library are installed.
   */
  public static function themeLibraryExists(): bool {
    static $exists = NULL;
    if ($exists !== NULL) {
      return $exists;
    }
    $exists = FALSE;
    if (!\Drupal::hasContainer()) {
      return $exists;
    }
    try {
      if (!\Drupal::service('theme_handler')->themeExists(self::THEME)) {
        return $exists;
      }
      $file = \Drupal::service('extension.list.theme')->getPath(self::THEME) . '/' . self::THEME . '.libraries.yml';
      if (is_file($file)) {
        $libraries = Yaml::decode((string) file_get_contents($file));
        $exists = is_array($libraries) && isset($libraries[self::LIBRARY]);
      }
    }
    catch (\Throwable) {
      $exists = FALSE;
    }
    return $exists;
  }

  /**
   * Cleans a typed icon name.
   *
   * Accepts "users", "fa-users", "fa-solid fa-users" or "fas fa-users" and
   * returns "users". Anything else is returned lower-cased and trimmed so
   * isValidName() can report it.
   */
  public static function cleanName(string $name): string {
    $name = strtolower(trim($name));
    if ($name === '') {
      return '';
    }
    // A pasted class list ("fa-solid fa-users"): keep the last fa-* token
    // that is not a style. Anything else is left as typed, so validation
    // can tell the editor what is wrong.
    $tokens = preg_split('/\s+/', $name) ?: [];
    if (count($tokens) > 1 && str_contains($name, 'fa-')) {
      $styles = array_merge(array_keys(StatCardStyles::ICON_STYLES), ['regular', 'fas', 'far', 'fal', 'fat', 'fad', 'fab']);
      $icon = '';
      foreach ($tokens as $token) {
        if (!str_starts_with($token, 'fa-')) {
          continue;
        }
        $bare = substr($token, 3);
        if (!in_array($bare, $styles, TRUE) && !in_array($token, $styles, TRUE) && $bare !== 'fa') {
          $icon = $bare;
        }
      }
      $name = $icon !== '' ? $icon : $name;
    }
    return preg_replace('/^fa-/', '', $name) ?? $name;
  }

  /**
   * Whether an icon name has the Font Awesome format (users, sack-dollar).
   */
  public static function isValidName(string $name): bool {
    return (bool) preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $name);
  }

  /**
   * The classes of the theme's icon-fa atom.
   */
  public static function classes(string $icon, string $style = 'solid', string $color = ''): string {
    $classes = 'meckco-fa-icon fa-' . StatCardStyles::iconStyleKey($style) . ' fa-' . $icon;
    if ($color !== '') {
      $classes .= ' meckco-' . $color;
    }
    return $classes;
  }

}
