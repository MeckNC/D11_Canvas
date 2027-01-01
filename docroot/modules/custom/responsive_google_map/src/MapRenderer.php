<?php

declare(strict_types=1);

namespace Drupal\responsive_google_map;

use Drupal\Component\Utility\Html;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Turns map values into a render array for the google-map SDC component.
 *
 * Shared by the Layout Builder block and the field formatter. The embed URL
 * is always rebuilt here from validated parts; nothing the editor pasted is
 * printed as-is.
 */
final class MapRenderer {

  /**
   * Builds the render array for one map, or [] when the input is invalid.
   *
   * @param array $data
   *   Map values (normalized again here).
   * @param string $seed
   *   A string unique to where the map lives, for a stable HTML ID.
   *
   * 1.2.2: $data['keyless'] = TRUE builds the keyless embed even when an
   * API key is set (Meck property maps; the key is limited to certain
   * websites, so keyed maps fail on hosts it does not list).
   * 1.5.0 (Mike, Dec. 11, 2026): every map uses the keyless embed, as the
   * property maps have since 1.2.2: Google refused the key on the Stage
   * addresses, so keyed maps showed an error instead of the map. Pass
   * $data['use_key'] = TRUE to use the Maps Embed API key again.
   * 1.3.0: $data['info_above'] = TRUE prints the location text and links
   * above the map instead of below it.
   */
  public static function build(array $data, string $seed): array {
    $map = MapData::normalize($data);
    $cache = ['tags' => ['config:' . MapData::CONFIG], 'contexts' => ['languages:language_interface']];
    $parsed = $map['source'] === '' ? ['error' => TRUE] : MapInput::parse($map['source']);
    if (isset($parsed['error'])) {
      return ['#cache' => $cache];
    }
    $langcode = \Drupal::languageManager()->getCurrentLanguage()->getId();
    $location = MapData::visibleLocation($map, $parsed);
    $link_query = MapData::linkQuery($map, $parsed);
    $title = $map['title'] !== '' ? $map['title'] : (string) new TranslatableMarkup('Map of @place', ['@place' => $location ?: $link_query]);
    $id = Html::getUniqueId('rgm-' . substr(hash('sha256', $seed . $map['source']), 0, 10));

    return [
      '#type' => 'component',
      '#component' => 'responsive_google_map:google-map',
      '#cache' => $cache,
      '#props' => [
        'id' => $id,
        'title' => $title,
        'src' => self::embedUrl($map, $parsed, (!empty($data['use_key']) && empty($data['keyless'])) ? self::apiKey() : '', $langcode),
        'location' => $location,
        'open_url' => $parsed['kind'] === 'mymap' ? 'https://www.google.com/maps/d/viewer?mid=' . $parsed['mid'] : self::searchUrl($link_query),
        // A My Maps map has many places, so there is no one destination.
        'directions_url' => $map['directions'] && $parsed['kind'] !== 'mymap' && $link_query !== '' ? self::directionsUrl($link_query) : '',
        'aspect' => $map['aspect'],
        'height' => $map['height'],
        'click_to_load' => $map['click_to_load'],
        'info_above' => !empty($data['info_above']),
      ],
    ];
  }

  /**
   * The Maps Embed API key, if one is configured.
   */
  public static function apiKey(): string {
    // 1.2.0 order: settings.php ($config[...]['api_key'] or
    // $settings['meck_keys']['responsive_google_map.api_key']), then
    // Configuration > Meck Components > Keys and settings, then a key saved
    // on this module's settings page before 1.2.0 (update 10104 moves it).
    $config = \Drupal::config(MapData::CONFIG);
    $key = $config->hasOverrides('api_key') ? trim((string) $config->get('api_key')) : '';
    if ($key === '' && \Drupal::hasService('meck_keys.store')) {
      $key = trim((string) \Drupal::service('meck_keys.store')->get(MapData::KEY_ID));
    }
    if ($key === '') {
      $key = trim((string) $config->get('api_key'));
    }
    return preg_match('/^[A-Za-z0-9_\-]{20,100}$/', $key) ? $key : '';
  }

  /**
   * Validate callback for the Keys and settings entry (never quotes it).
   */
  public static function validateKey(string $value): ?string {
    return preg_match('/^[A-Za-z0-9_\-]{20,100}$/', trim($value))
      ? NULL
      : (string) t('The API key can only contain letters, numbers, "-" and "_" (20 to 100 characters).');
  }

  /**
   * Builds the iframe src.
   *
   * - Embed code ("pb"): https://www.google.com/maps/embed?pb=... (zoom and
   *   map type are part of Google's pb data and cannot be changed here).
   * - Query with an API key: the Maps Embed API place mode.
   * - Query without a key: the keyless https://www.google.com/maps?...
   *   &output=embed URL (widely used but not an official, documented API).
   */
  public static function embedUrl(array $map, array $parsed, string $key, string $langcode = 'en'): string {
    if ($parsed['kind'] === 'pb') {
      return 'https://www.google.com/maps/embed?pb=' . $parsed['pb'];
    }
    if ($parsed['kind'] === 'mymap') {
      return 'https://www.google.com/maps/d/embed?mid=' . $parsed['mid'];
    }
    $zoom = $map['zoom'] ?: (int) $parsed['zoom'];
    $language = preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $langcode) ? $langcode : 'en';
    if ($key !== '') {
      $query = ['key' => $key, 'q' => $parsed['query']];
      if ($parsed['lat'] !== '' && !MapData::isCoordinates($parsed['query'])) {
        $query['center'] = $parsed['lat'] . ',' . $parsed['lng'];
      }
      if ($zoom) {
        $query['zoom'] = $zoom;
      }
      $query['maptype'] = $map['map_type'];
      $query['language'] = $language;
      return 'https://www.google.com/maps/embed/v1/place?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    $query = ['q' => $parsed['query']];
    if ($parsed['lat'] !== '' && !MapData::isCoordinates($parsed['query'])) {
      $query['ll'] = $parsed['lat'] . ',' . $parsed['lng'];
    }
    if ($zoom) {
      $query['z'] = $zoom;
    }
    if ($map['map_type'] === 'satellite') {
      $query['t'] = 'k';
    }
    $query['hl'] = $language;
    $query['output'] = 'embed';
    return 'https://www.google.com/maps?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
  }

  /**
   * Builds the "Open in Google Maps" link (Google Maps URLs, api=1).
   */
  public static function searchUrl(string $query): string {
    return $query === '' ? 'https://www.google.com/maps' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($query);
  }

  /**
   * Builds the "Get directions" link (Google Maps URLs, api=1).
   */
  public static function directionsUrl(string $query): string {
    return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($query);
  }

}
