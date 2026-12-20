<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Site\Settings;

/**
 * One glossary for every County site (0.27.0, Mike, Dec. 19, 2026).
 *
 * The glossary is managed on the parent site (the Meck regions County site,
 * www). It publishes the list at FEED_PATH. Every other site copies it about
 * once an hour (cron) or on "Check for updates now", keeps the last good
 * copy if the parent cannot be reached, and shows it read only. A change
 * rebuilds the site's AI Translate prompt (Glossary::apply()).
 *
 * $settings['meck_canvas_glossary_role'] = 'parent' or 'child' overrides
 * the role, for a test site.
 */
final class GlossarySync {

  public const FEED_PATH = '/meck-translation-glossary.json';
  public const FORMAT = 'meck_canvas_glossary/1';
  public const STATE = 'meck_canvas.glossary_copy';
  public const EVERY = 3600;

  /**
   * TRUE on the parent site, where the glossary is managed.
   */
  public static function isParent(): bool {
    $forced = Settings::get('meck_canvas_glossary_role');
    if ($forced === 'parent' || $forced === 'child') {
      return $forced === 'parent';
    }
    if (!\Drupal::hasService('meck_regions.county_source')) {
      return TRUE;
    }
    return \Drupal::service('meck_regions.county_source')->role() === 'county';
  }

  /**
   * The parent site's address, without a trailing slash ('' when unknown).
   */
  public static function parentUrl(): string {
    if (!\Drupal::hasService('meck_regions.county_source')) {
      return '';
    }
    return rtrim((string) \Drupal::service('meck_regions.county_source')->baseUrl(), '/');
  }

  /**
   * The glossary page on the parent site.
   */
  public static function parentFormUrl(): string {
    $base = self::parentUrl();
    return $base === '' ? '' : $base . '/admin/config/mecknc/translation-glossary';
  }

  /**
   * The parent's list as last copied here, or NULL.
   *
   * @return array{keep: string[], terms: array}|null
   */
  public static function copy(): ?array {
    $copy = \Drupal::state()->get(self::STATE);
    return is_array($copy) && isset($copy['keep'], $copy['terms']) ? ['keep' => (array) $copy['keep'], 'terms' => (array) $copy['terms']] : NULL;
  }

  /**
   * When the copy was last checked and changed (Unix times, 0 = never).
   *
   * @return array{checked: int, updated: int, error: string}
   */
  public static function status(): array {
    $copy = (array) \Drupal::state()->get(self::STATE, []);
    return [
      'checked' => (int) ($copy['checked'] ?? 0),
      'updated' => (int) ($copy['updated'] ?? 0),
      'error' => (string) ($copy['error'] ?? ''),
    ];
  }

  /**
   * The feed body the parent publishes.
   */
  public static function feed(): array {
    $saved = Glossary::saved() ?? Glossary::defaults();
    return [
      'format' => self::FORMAT,
      'keep' => array_values((array) $saved['keep']),
      'terms' => array_values((array) $saved['terms']),
    ];
  }

  /**
   * Copies the parent's list (child sites only).
   *
   * @return string
   *   What happened, for messages and logs.
   */
  public static function refresh(): string {
    if (self::isParent()) {
      return 'This is the parent site: its glossary is managed here.';
    }
    $state = \Drupal::state();
    $copy = (array) $state->get(self::STATE, []);
    $now = \Drupal::time()->getRequestTime();
    $copy['checked'] = $now;
    $url = self::parentUrl();
    if ($url === '') {
      $copy['error'] = 'The parent site is not set (Meck regions).';
      $state->set(self::STATE, $copy);
      return $copy['error'];
    }
    // 0.33.0 (QA D11): say why, so an administrator can tell a parent site
    // without the feed yet (HTTP 404: meck_canvas 0.27.0 or later is not
    // deployed there) from a network block or a wrong address.
    $reason = '';
    $data = NULL;
    try {
      $response = \Drupal::httpClient()->get($url . self::FEED_PATH, ['timeout' => 10, 'http_errors' => FALSE, 'headers' => ['Accept' => 'application/json']]);
      $code = $response->getStatusCode();
      if ($code === 404) {
        $reason = 'the parent site has no glossary feed yet (HTTP 404); it appears once meck_canvas 0.27.0 or later is deployed there';
      }
      elseif ($code !== 200) {
        $reason = 'the parent site answered HTTP ' . $code;
      }
      else {
        $data = json_decode((string) $response->getBody(), TRUE);
        if (!is_array($data) || ($data['format'] ?? '') !== self::FORMAT || !is_array($data['keep'] ?? NULL) || !is_array($data['terms'] ?? NULL)) {
          $reason = 'the answer was not a glossary';
          $data = NULL;
        }
      }
    }
    catch (\Throwable $e) {
      $reason = 'the parent site could not be reached (' . $e->getMessage() . ')';
    }
    if ($data === NULL) {
      \Drupal::logger('meck_canvas')->warning('Glossary copy failed from @url: @m', ['@url' => $url . self::FEED_PATH, '@m' => $reason]);
      $copy['error'] = 'The parent site’s glossary could not be read from ' . $url . self::FEED_PATH . ': ' . $reason . '. The last copy stays in use.';
      $state->set(self::STATE, $copy);
      return $copy['error'];
    }
    $keep = array_values(array_filter(array_map(static fn($v): string => trim((string) $v), $data['keep']), 'strlen'));
    $terms = [];
    foreach ($data['terms'] as $row) {
      $english = trim((string) ($row['english'] ?? ''));
      if ($english === '') {
        continue;
      }
      $translations = [];
      foreach ((array) ($row['translations'] ?? []) as $code => $text) {
        $text = trim((string) $text);
        if ($text !== '' && preg_match('/^[a-z]{2,3}(-[a-z0-9]+)*$/i', (string) $code)) {
          $translations[(string) $code] = $text;
        }
      }
      $terms[] = ['english' => $english, 'translations' => $translations];
    }
    $changed = ($copy['keep'] ?? NULL) !== $keep || ($copy['terms'] ?? NULL) !== $terms;
    $copy['keep'] = $keep;
    $copy['terms'] = $terms;
    $copy['error'] = '';
    if ($changed) {
      $copy['updated'] = $now;
    }
    $state->set(self::STATE, $copy);
    if (!$changed) {
      return 'The glossary matches the parent site.';
    }
    return 'Copied the parent site’s glossary. ' . Glossary::apply();
  }

}
