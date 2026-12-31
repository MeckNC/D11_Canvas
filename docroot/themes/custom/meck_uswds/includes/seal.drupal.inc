<?php

/**
 * @file
 * Header seal: Drupal glue (settings, palette, brand variables).
 *
 * Loaded by meck_uswds.theme and theme-settings.php. The theme settings form
 * usually runs under the admin theme, where meck_uswds.theme is not loaded,
 * so nothing here calls functions from meck_uswds.theme.
 */

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Render\Markup;
use Drupal\Core\StreamWrapper\StreamWrapperManager;

require_once __DIR__ . '/seal.inc';

/**
 * Palette ref of the header background token.
 *
 * $navy in sass/chrome/_tokens.scss is var(--meck-theme-primary), which
 * sass/meck.scss maps to --meck-county-2027-county-dark-blue-dark-3.
 */
const MECK_USWDS_SEAL_HEADER_BG_REF = 'county_2027/county_dark_blue:dark-3';

/**
 * Theme palette used when meck_colors is not installed (Meck chrome tokens).
 */
const MECK_USWDS_SEAL_THEME_COLORS = [
  'theme:white' => ['White', '#ffffff'],
  'theme:periwinkle-light' => ['Periwinkle light', '#e6ecf6'],
  'theme:periwinkle' => ['Periwinkle', '#c0cfe9'],
  'theme:blue' => ['Bright blue', '#2058ca'],
  'theme:teal' => ['Teal', '#337687'],
  'theme:orange' => ['Orange', '#bf472d'],
  'theme:navy' => ['Navy', '#172c58'],
  'theme:midnight' => ['Midnight navy', '#0f1b33'],
  'theme:teal-dark' => ['Dark teal', '#1b3b3b'],
];

/**
 * Reads a meck_uswds theme setting.
 */
function _meck_uswds_seal_setting(string $key) {
  if (class_exists('\Drupal\Core\Extension\ThemeSettingsProvider')) {
    return \Drupal::service(\Drupal\Core\Extension\ThemeSettingsProvider::class)->getSetting($key, 'meck_uswds');
  }
  return theme_get_setting($key, 'meck_uswds');
}

/**
 * The meck_colors palette service, or NULL.
 */
function _meck_uswds_seal_palette_service(?CacheableMetadata $cache = NULL) {
  if (!\Drupal::hasService('meck_colors.palette')) {
    return NULL;
  }
  if ($cache) {
    $tags = class_exists('\Drupal\meck_colors\Palette') ? \Drupal\meck_colors\Palette::TAGS : ['meck_colors_tokens'];
    $cache->addCacheTags($tags);
  }
  return \Drupal::service('meck_colors.palette');
}

/**
 * Hex of a palette ref ("theme:white" or a meck_colors ref), or NULL.
 */
function _meck_uswds_seal_ref_hex(string $ref, ?CacheableMetadata $cache = NULL): ?string {
  if ($ref === '') {
    return NULL;
  }
  if (isset(MECK_USWDS_SEAL_THEME_COLORS[$ref])) {
    return MECK_USWDS_SEAL_THEME_COLORS[$ref][1];
  }
  $palette = _meck_uswds_seal_palette_service($cache);
  if (!$palette) {
    return NULL;
  }
  try {
    return meck_uswds_seal_hex((string) $palette->hex($ref));
  }
  catch (\Throwable) {
    return NULL;
  }
}

/**
 * Effective seal color from submitted or saved values.
 *
 * Free hex first, then the palette color, then the saved color, then white.
 */
function _meck_uswds_seal_resolve(string $hex, string $ref, string $saved, ?CacheableMetadata $cache = NULL): string {
  return meck_uswds_seal_hex($hex)
    ?? _meck_uswds_seal_ref_hex($ref, $cache)
    ?? meck_uswds_seal_hex($saved)
    ?? MECK_USWDS_SEAL_DEFAULT;
}

/**
 * The saved seal color, always a validated "#rrggbb".
 */
function _meck_uswds_seal_color(?CacheableMetadata $cache = NULL): string {
  $cache?->addCacheTags(['config:meck_uswds.settings']);
  return _meck_uswds_seal_resolve(
    (string) _meck_uswds_seal_setting('meck_seal_hex'),
    (string) _meck_uswds_seal_setting('meck_seal_palette'),
    (string) _meck_uswds_seal_setting('meck_seal_color'),
    $cache,
  );
}

/**
 * The header background color ("#rrggbb") for the contrast check.
 */
function _meck_uswds_seal_header_bg(?CacheableMetadata $cache = NULL): string {
  return _meck_uswds_seal_ref_hex(MECK_USWDS_SEAL_HEADER_BG_REF, $cache) ?? MECK_USWDS_SEAL_HEADER_BG;
}

/**
 * Local filesystem path of a logo path or URI, or NULL.
 */
function _meck_uswds_seal_local_path(string $path): ?string {
  if (StreamWrapperManager::getScheme($path)) {
    $real = \Drupal::service('file_system')->realpath($path);
    return $real && is_file($real) ? $real : NULL;
  }
  $real = DRUPAL_ROOT . '/' . ltrim($path, '/');
  return is_file($real) ? $real : NULL;
}

/**
 * Header brand variables for chrome/brand.html.twig.
 *
 * @return array
 *   [variables, CacheableMetadata].
 */
function _meck_uswds_brand(): array {
  $cache = new CacheableMetadata();
  $cache->addCacheTags(['config:meck_uswds.settings', 'config:system.theme.global']);
  $theme_path = \Drupal::service('extension.list.theme')->getPath('meck_uswds');
  $urls = \Drupal::service('file_url_generator');
  $default = $theme_path . '/images/mecknc-seal.svg';

  $path = $default;
  if (!_meck_uswds_seal_setting('logo.use_default')) {
    $custom = trim((string) _meck_uswds_seal_setting('logo.path'));
    if ($custom !== '') {
      $path = $custom;
    }
  }

  $color = _meck_uswds_seal_color($cache);
  if ($path === $default && $color === MECK_USWDS_SEAL_DEFAULT) {
    // The shipped seal in white is a file of its own, so a browser gets it
    // once and not again in every page.
    return [
      [
        'seal_svg' => NULL,
        'seal_src' => $urls->generateString($theme_path . '/images/mecknc-seal-white.svg'),
        'color' => $color,
      ],
      $cache,
    ];
  }

  $svg = NULL;
  $local = $path === $default ? NULL : _meck_uswds_seal_local_path($path);
  if (!$local) {
    // No custom logo, or its file is gone: the shipped seal.
    $path = $default;
    $local = DRUPAL_ROOT . '/' . $default;
  }
  if ($local && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg') {
    $result = meck_uswds_seal_svg_sanitize((string) file_get_contents($local), Html::getUniqueId('meck-seal'));
    if ($result && $result['single']) {
      $svg = Markup::create($result['markup']);
    }
  }

  $variables = [
    'seal_svg' => $svg,
    'seal_src' => $svg ? NULL : $urls->generateString($path),
    'color' => $color,
  ];
  return [$variables, $cache];
}
