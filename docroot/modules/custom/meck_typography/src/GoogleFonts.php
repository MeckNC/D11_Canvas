<?php

declare(strict_types=1);

namespace Drupal\meck_typography;

/**
 * Builds the one Google Fonts css2 request for the public site.
 *
 * No Drupal dependencies, so it can be unit tested.
 *
 * Rules:
 * - A font is loaded from Google Fonts only when its source is "google"
 *   (1.0.4; a Google Fonts family name alone is not enough).
 * - A family the active theme already loads (its own @font-face, or its own
 *   Google Fonts link) is left out, so it is not downloaded twice.
 * - Only fonts that at least one visible type style uses, and only the
 *   weight / italic pairs those styles use (limited to the weights and
 *   styles the font offers, so Google never gets a pair it does not have).
 * - Family names must be letters, digits and single spaces, or the font is
 *   left out, so nothing unsafe reaches the URL.
 * - Families sorted by name, duplicates merged, display=swap.
 * - Nothing to load: NULL (no tag at all).
 */
final class GoogleFonts {

  /**
   * The css2 endpoint.
   */
  public const API = 'https://fonts.googleapis.com/css2';

  /**
   * Preconnect targets: URL => crossorigin.
   */
  public const PRECONNECT = [
    'https://fonts.googleapis.com' => FALSE,
    'https://fonts.gstatic.com' => TRUE,
  ];

  /**
   * Allowed Google Fonts family names.
   */
  public const FAMILY_PATTERN = '/^[A-Za-z0-9]+( [A-Za-z0-9]+)*$/D';

  /**
   * The faces this module serves itself: family => "italic,weight" (1.2.0).
   *
   * They are in fonts/ and css/meck-fonts.css, made by scripts/meck-fonts.php
   * from this list. Google is asked only for what is not here.
   */
  public const HOSTED = [
    'Roboto' => ['0,400', '0,600', '0,700', '1,400', '1,700'],
    'Lato' => ['0,300', '0,400', '0,700', '1,300', '1,400'],
    'Merriweather' => ['0,300', '0,400', '0,700', '1,300', '1,400', '1,700'],
    'Roboto Mono' => ['0,300', '0,400', '0,700', '1,400'],
  ];

  /**
   * Whether a Google Fonts family name is safe and well formed.
   */
  public static function isValidFamily(string $family): bool {
    return strlen($family) <= 64 && (bool) preg_match(self::FAMILY_PATTERN, $family);
  }

  /**
   * Whether a font is served by Google Fonts: its source is "google".
   *
   * @param array $font
   *   Keys: source.
   */
  public static function isGoogle(array $font): bool {
    return ($font['source'] ?? '') === 'google';
  }

  /**
   * The font families a stylesheet defines with @font-face.
   *
   * @return string[]
   *   Family names as written (quotes removed), in order, no duplicates.
   */
  public static function fontFaceFamilies(string $css): array {
    $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    preg_match_all('/@font-face\s*\{[^}]*?font-family\s*:\s*([^;}]+)/i', $css, $matches);
    $out = [];
    foreach ($matches[1] as $family) {
      $family = trim(trim($family), '"\'');
      if ($family !== '' && !in_array(strtolower($family), array_map('strtolower', $out), TRUE)) {
        $out[] = $family;
      }
    }
    return $out;
  }

  /**
   * The families a Google Fonts URL (css or css2) requests.
   *
   * @return string[]
   *   Family names with spaces.
   */
  public static function urlFamilies(string $url): array {
    if (!str_contains($url, 'fonts.googleapis.com')) {
      return [];
    }
    $query = (string) parse_url(str_replace('&amp;', '&', $url), PHP_URL_QUERY);
    $out = [];
    foreach (explode('&', $query) as $pair) {
      [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
      if ($key !== 'family') {
        continue;
      }
      // css: "Lato:400,700|Roboto"; css2: "Lato:wght@400".
      foreach (explode('|', urldecode($value)) as $family) {
        $family = trim(explode(':', $family)[0]);
        if ($family !== '') {
          $out[] = $family;
        }
      }
    }
    return array_values(array_unique($out));
  }

  /**
   * The Google family name of a font (google_family, else family).
   */
  public static function familyName(array $font): string {
    $g = trim((string) ($font['google_family'] ?? ''));
    return $g !== '' ? $g : trim((string) ($font['family'] ?? ''));
  }

  /**
   * The css2 URL, or NULL when there is nothing to load.
   *
   * @param array $fonts
   *   Font id => [source, family, google_family, font_weights,
   *   font_styles].
   * @param array $styles
   *   List of [font, font_weight, font_style, hidden].
   * @param string[] $skip
   *   Families the theme already loads (any case); left out.
   * @param array $hosted
   *   Faces this site serves itself, as in HOSTED; left out.
   */
  public static function url(array $fonts, array $styles, array $skip = [], array $hosted = []): ?string {
    $skip = array_map('strtolower', $skip);
    // Google family => "ital,weight" => [ital, weight].
    $families = [];
    foreach ($styles as $style) {
      if (!empty($style['hidden'])) {
        continue;
      }
      $font = $fonts[$style['font'] ?? ''] ?? NULL;
      if (!$font || !self::isGoogle($font)) {
        continue;
      }
      $name = self::familyName($font);
      if (!self::isValidFamily($name) || in_array(strtolower($name), $skip, TRUE)) {
        continue;
      }
      $weight = (int) ($style['font_weight'] ?? 400);
      if ($weight < 1 || $weight > 1000) {
        continue;
      }
      $offered = array_map('intval', (array) ($font['font_weights'] ?? []));
      if ($offered && !in_array($weight, $offered, TRUE)) {
        continue;
      }
      $italic = ($style['font_style'] ?? 'normal') === 'italic'
        && in_array('italic', (array) ($font['font_styles'] ?? ['normal', 'italic']), TRUE);
      if (in_array(($italic ? 1 : 0) . ',' . $weight, $hosted[$name] ?? [], TRUE)) {
        continue;
      }
      $families[$name][($italic ? 1 : 0) . ',' . $weight] = [$italic ? 1 : 0, $weight];
    }
    if (!$families) {
      return NULL;
    }
    ksort($families, SORT_STRING);
    $params = [];
    foreach ($families as $name => $pairs) {
      usort($pairs, static fn($a, $b) => $a <=> $b);
      $param = 'family=' . str_replace(' ', '+', $name);
      $has_italic = (bool) array_filter($pairs, static fn($p) => $p[0] === 1);
      if ($has_italic) {
        $param .= ':ital,wght@' . implode(';', array_map(static fn($p) => $p[0] . ',' . $p[1], $pairs));
      }
      else {
        $param .= ':wght@' . implode(';', array_map(static fn($p) => (string) $p[1], $pairs));
      }
      $params[] = $param;
    }
    $params[] = 'display=swap';
    return self::API . '?' . implode('&', $params);
  }

}
