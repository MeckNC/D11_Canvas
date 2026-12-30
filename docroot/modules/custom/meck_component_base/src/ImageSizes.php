<?php

declare(strict_types=1);

namespace Drupal\meck_component_base;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\image\Entity\ImageStyle;

/**
 * The srcset of an image, so each screen loads the size it needs (1.6.13).
 *
 * Acquia DAM images are resized by the Widen CDN (w=); uploaded images use
 * this site's image styles that only scale. Nothing is cropped here: the
 * components crop in the browser with object-fit and ImageFocus.
 */
final class ImageSizes {

  /**
   * Widths for an image in a card or column.
   */
  const CARD = [320, 480, 640, 800, 1090];

  /**
   * Widths for an image as wide as the page or half of it.
   */
  const WIDE = [480, 768, 1024, 1408, 1920];

  /**
   * The quality (1 to 100) of the large hero photos (1.6.14).
   */
  const HERO_QUALITY = 80;

  /**
   * The srcset of an Acquia DAM (Widen) image address, or ''.
   *
   * Only a widen.net image without a set height is resized; any other
   * address gets '' and keeps its one src. Widen never enlarges an image.
   *
   * @param string $src
   *   The image address.
   * @param int[] $widths
   *   Widths in pixels, smallest first.
   * @param int $max
   *   The original's width when known: wider sizes are left out.
   */
  public static function widen(string $src, array $widths = self::CARD, int $max = 0): string {
    $parts = parse_url($src);
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || !preg_match('/(^|\.)widen\.net$/i', (string) ($parts['host'] ?? ''))) {
      return '';
    }
    // The "original" rendition ignores w=, and /s/ addresses are share pages.
    if (!preg_match('#^/content/[^/]+/(?!original/)[^/]+/[^/]+$#', (string) ($parts['path'] ?? ''))) {
      return '';
    }
    parse_str((string) ($parts['query'] ?? ''), $query);
    // 1.8.0: Canvas's own list of sizes, repeated inside every address.
    unset($query['alternateWidths']);
    if (isset($query['h'])) {
      return '';
    }
    if ($max > 0) {
      $widths = array_unique(array_map(static fn (int $w): int => min($w, $max), $widths));
    }
    if (count($widths) < 2) {
      return '';
    }
    $out = [];
    foreach ($widths as $width) {
      $query['w'] = $width;
      $out[] = 'https://' . $parts['host'] . $parts['path'] . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) . ' ' . $width . 'w';
    }
    return implode(', ', $out);
  }

  /**
   * An image address without Canvas's own list of sizes (1.8.0).
   */
  public static function clean(string $src): string {
    if (!str_contains($src, 'alternateWidths=')) {
      return $src;
    }
    return rtrim((string) preg_replace('/([?&])alternateWidths=[^&#]*&?/', '$1', $src), '?&');
  }

  /**
   * Adds the hero quality to each Acquia DAM address in a src or srcset.
   *
   * Uploaded images are left alone: the site's image toolkit sets theirs.
   */
  public static function heroQuality(string $value): string {
    return (string) preg_replace_callback('#https://(?:[a-z0-9-]+\.)*widen\.net/content/[^\s]*[^\s,]#i', static function (array $m): string {
      return preg_match('/[?&]quality=/', $m[0]) ? $m[0] : $m[0] . (str_contains($m[0], '?') ? '&' : '?') . 'quality=' . self::HERO_QUALITY;
    }, $value);
  }

  /**
   * The sizes of an uploaded image, from the scale-only image styles.
   *
   * @return array{src: string, srcset: string}|null
   *   The largest size up to the last width, and the srcset; NULL when no
   *   style makes a smaller copy, so the caller keeps the original.
   */
  public static function file(string $uri, int $width, int $height, array $widths = self::CARD, ?CacheableMetadata $cache = NULL): ?array {
    if ($width <= 0 || $height <= 0) {
      return NULL;
    }
    $max = (int) max($widths);
    $generator = \Drupal::service('file_url_generator');
    $sizes = [];
    foreach (ImageStyle::loadMultiple() as $style) {
      if (!static::onlyScales($style) || !$style->supportsUri($uri)) {
        continue;
      }
      $size = ['width' => $width, 'height' => $height];
      $style->transformDimensions($size, $uri);
      $w = (int) ($size['width'] ?? 0);
      if ($w >= 300 && $w < $width && $w <= $max && !isset($sizes[$w])) {
        $cache?->addCacheableDependency($style);
        $sizes[$w] = $generator->transformRelative($style->buildUrl($uri));
      }
    }
    if (!$sizes) {
      return NULL;
    }
    // A small original is the largest size itself.
    if ($width <= $max) {
      $sizes[$width] = $generator->generateString($uri);
    }
    ksort($sizes);
    $srcset = [];
    foreach ($sizes as $w => $url) {
      // A space or comma in an address would split the srcset.
      $srcset[] = strtr($url, [' ' => '%20', ',' => '%2C']) . ' ' . $w . 'w';
    }
    return [
      'src' => (string) end($sizes),
      'srcset' => count($srcset) > 1 ? implode(', ', $srcset) : '',
    ];
  }

  /**
   * Whether an image style only makes the image smaller (no crop).
   */
  private static function onlyScales(ImageStyle $style): bool {
    $scales = FALSE;
    foreach ($style->getEffects()->getConfiguration() as $effect) {
      $id = (string) ($effect['id'] ?? '');
      if ($id === 'image_convert') {
        continue;
      }
      if ($id !== 'image_scale' || !empty($effect['data']['upscale'])) {
        return FALSE;
      }
      $scales = TRUE;
    }
    return $scales;
  }

}
