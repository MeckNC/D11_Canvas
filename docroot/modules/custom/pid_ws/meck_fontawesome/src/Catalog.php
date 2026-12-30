<?php

declare(strict_types=1);

namespace Drupal\meck_fontawesome;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleExtensionList;

/**
 * The Font Awesome files shipped in this module (fontawesome/).
 *
 * Fontawesome/ is the drop-in folder: the box build step (fa-build.php)
 * fills it from the Font Awesome for the Web package, Free as a stand-in or
 * Mike's licensed Pro zip. index.json lists every icon with its label,
 * unicode and the styles it has; styles are only the ones whose woff2 file
 * is shipped. Nothing is fetched from anywhere.
 */
class Catalog {

  /**
   * The drop-in folder inside the module.
   */
  public const DIR = 'fontawesome';

  /**
   * Request-level copy of the index.
   */
  protected ?array $index = NULL;

  public function __construct(
    protected ModuleExtensionList $moduleList,
    protected CacheBackendInterface $cache,
  ) {}

  /**
   * Absolute path of a file in the drop-in folder.
   */
  public function path(string $file = ''): string {
    return DRUPAL_ROOT . '/' . $this->moduleList->getPath('meck_fontawesome') . '/' . self::DIR . ($file === '' ? '' : '/' . $file);
  }

  /**
   * The parsed index (cached; the cache key changes when the file changes).
   */
  protected function index(): array {
    if ($this->index !== NULL) {
      return $this->index;
    }
    $file = $this->path('index.json');
    $stamp = is_file($file) ? filemtime($file) . ':' . filesize($file) : 'missing';
    $cid = 'meck_fontawesome:index:3:' . $stamp;
    if ($hit = $this->cache->get($cid)) {
      return $this->index = $hit->data;
    }
    $data = is_file($file) ? json_decode((string) file_get_contents($file), TRUE) : NULL;
    $index = ['edition' => 'none', 'version' => '', 'styles' => [], 'icons' => [], 'county' => [], 'set' => [], 'set_brands' => []];
    if (is_array($data)) {
      $index['edition'] = (string) ($data['edition'] ?? 'free');
      $index['version'] = (string) ($data['version'] ?? '');
      $index['county'] = array_values(array_filter((array) ($data['county'] ?? []), 'is_string'));
      foreach (['set', 'set_brands'] as $key) {
        $index[$key] = array_values(array_filter((array) ($data[$key] ?? []), 'is_string'));
      }
      foreach ((array) ($data['styles'] ?? []) as $key => $style) {
        if (is_array($style) && is_file($this->path('webfonts/' . ($style['file'] ?? '-')))) {
          $index['styles'][(string) $key] = [
            'label' => (string) ($style['label'] ?? $key),
            'duotone' => !empty($style['duotone']),
            // How the secondary layer is drawn: 'ss01' (Font Awesome 7, the
            // same character in stylistic set 1) or 'liga' (Font Awesome 6,
            // the character twice).
            'layer' => ($style['layer'] ?? '') === 'ss01' ? 'ss01' : 'liga',
            'count' => (int) ($style['count'] ?? 0),
          ];
        }
      }
      foreach ((array) ($data['icons'] ?? []) as $name => $row) {
        $styles = array_values(array_intersect((array) ($row[2] ?? []), array_keys($index['styles'])));
        if ($styles !== []) {
          $index['icons'][(string) $name] = [(string) $row[0], (string) $row[1], $styles];
        }
      }
    }
    $this->cache->set($cid, $index, CacheBackendInterface::CACHE_PERMANENT, ['meck_fontawesome:catalog']);
    return $this->index = $index;
  }

  /**
   * The edition: 'pro', 'free' (the stand-in) or 'none'.
   */
  public function edition(): string {
    return $this->index()['edition'];
  }

  /**
   * The Font Awesome version of the shipped files.
   */
  public function version(): string {
    return $this->index()['version'];
  }

  /**
   * The county's own icons, built from its Font Awesome Kit.
   *
   * Every site may use them whatever the allowed list says.
   *
   * @return string[]
   *   Icon names that are in the shipped files.
   */
  public function county(): array {
    $index = $this->index();
    return array_values(array_filter($index['county'], fn(string $name): bool => isset($index['icons'][$name])));
  }

  /**
   * The County icon set: the icons in the small font every page loads.
   *
   * @return string[]
   *   Icon names (scripts/data/fa-county-set.txt).
   */
  public function set(): array {
    $index = $this->index();
    return array_values(array_filter($index['set'], fn(string $name): bool => isset($index['icons'][$name])));
  }

  /**
   * The social media icons of the set (Brands), for Department Webmasters.
   *
   * @return string[]
   *   Icon names.
   */
  public function setBrands(): array {
    return array_values(array_filter($this->index()['set_brands'], fn(string $name): bool => $this->has($name, 'brands')));
  }

  /**
   * Shipped styles: key => [label, duotone, layer, count].
   */
  public function styles(): array {
    return $this->index()['styles'];
  }

  /**
   * Every icon: name => [label, unicode hex, style keys].
   */
  public function icons(): array {
    return $this->index()['icons'];
  }

  /**
   * One icon or NULL.
   */
  public function icon(string $name): ?array {
    return $this->index()['icons'][$name] ?? NULL;
  }

  /**
   * TRUE when the icon exists in that style.
   */
  public function has(string $name, string $style): bool {
    $icon = $this->icon($name);
    return $icon !== NULL && in_array($style, $icon[2], TRUE);
  }

  /**
   * The style to draw an icon in, or NULL.
   *
   * The asked style when the icon has it, else Solid when the icon has it,
   * else its first shipped style (so a saved icon is never lost).
   */
  public function drawStyle(string $name, string $style): ?string {
    $icon = $this->icon($name);
    if ($icon === NULL) {
      return NULL;
    }
    if (in_array($style, $icon[2], TRUE)) {
      return $style;
    }
    return in_array('solid', $icon[2], TRUE) ? 'solid' : $icon[2][0];
  }

}
