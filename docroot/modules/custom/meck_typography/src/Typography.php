<?php

declare(strict_types=1);

namespace Drupal\meck_typography;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Serialization\Yaml;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\meck_typography\Entity\MeckFont;
use Drupal\meck_typography\Entity\MeckFontInterface;
use Drupal\meck_typography\Entity\MeckTypeStyle;
use Drupal\meck_typography\Entity\MeckTypeStyleInterface;

/**
 * The meck_typography.typography service: fonts, styles and token CSS.
 */
class Typography {

  /**
   * Cache tag for the generated CSS; also on every page that attaches it.
   */
  public const CACHE_TAG = 'meck_typography_tokens';

  /**
   * Folder for the generated stylesheet.
   */
  public const DIRECTORY = 'public://meck-typography';

  /**
   * Cache tags that change the tokens.
   */
  public const TAGS = [
    self::CACHE_TAG,
    'config:meck_font_list',
    'config:meck_type_style_list',
    'config:meck_typography.settings',
  ];

  /**
   * Per-request builder.
   */
  protected ?TokenBuilder $builder = NULL;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ConfigFactoryInterface $configFactory,
    protected FileSystemInterface $fileSystem,
    protected CacheBackendInterface $cache,
    protected CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    protected string $sitePath,
    protected ?ThemeManagerInterface $themeManager = NULL,
  ) {}

  /**
   * Fonts in order.
   *
   * @return \Drupal\meck_typography\Entity\MeckFontInterface[]
   */
  public function fonts(bool $include_hidden = FALSE): array {
    $fonts = $this->entityTypeManager->getStorage('meck_font')->loadMultiple();
    uasort($fonts, [MeckFont::class, 'sort']);
    return array_filter($fonts, static fn(MeckFontInterface $f) => $include_hidden || !$f->isHidden());
  }

  /**
   * Styles in order.
   *
   * @return \Drupal\meck_typography\Entity\MeckTypeStyleInterface[]
   */
  public function styles(bool $include_hidden = FALSE): array {
    $styles = $this->entityTypeManager->getStorage('meck_type_style')->loadMultiple();
    uasort($styles, [MeckTypeStyle::class, 'sort']);
    return array_filter($styles, static fn(MeckTypeStyleInterface $s) => $include_hidden || !$s->isHidden());
  }

  /**
   * The token builder for the current config.
   */
  public function builder(): TokenBuilder {
    if (!$this->builder) {
      $fonts = array_map(static fn($f) => $f->toBuilderArray(), $this->entityTypeManager->getStorage('meck_font')->loadMultiple());
      $styles = array_map(static fn($s) => $s->toBuilderArray(), $this->entityTypeManager->getStorage('meck_type_style')->loadMultiple());
      $this->builder = new TokenBuilder(array_values($fonts), array_values($styles));
    }
    return $this->builder;
  }

  /**
   * Forgets the per-request builder (after a save).
   */
  public function reset(): void {
    $this->builder = NULL;
  }

  /**
   * This site's directory name, such as "default" for sites/default.
   */
  public function siteName(): string {
    return basename($this->sitePath);
  }

  /**
   * Per-site semantic overrides from settings.
   */
  public function siteOverrides(): array {
    $raw = $this->configFactory->get('meck_typography.settings')->get('semantic_overrides') ?? [];
    return is_array($raw) ? $raw : [];
  }

  /**
   * Whether token CSS (variables only) is attached on every page.
   */
  public function attachTokens(): bool {
    $v = $this->configFactory->get('meck_typography.settings')->get('attach_tokens');
    return $v === NULL || (bool) $v;
  }

  /**
   * Whether chosen Google fonts load on the public site (default on).
   */
  public function loadFonts(): bool {
    $v = $this->configFactory->get('meck_typography.settings')->get('load_fonts');
    return $v === NULL || (bool) $v;
  }

  /**
   * The one Google Fonts css2 URL for the public site, or NULL.
   *
   * NULL when the setting is off or no visible style uses a Google font that
   * this site does not serve itself (GoogleFonts::HOSTED, 1.2.0).
   */
  public function googleFontsUrl(?array $skip = NULL, array $hosted = GoogleFonts::HOSTED): ?string {
    if (!$this->loadFonts()) {
      return NULL;
    }
    // 1.0.4: leave out families the active theme already loads (the meck
    // theme self-hosts Lato), so they are not downloaded twice.
    $skip ??= $this->themeFontFamilies();
    $fonts = [];
    foreach ($this->fonts(TRUE) as $id => $font) {
      $fonts[$id] = [
        'source' => $font->getSource(),
        'family' => $font->getFamily(),
        'google_family' => (string) $font->get('google_family'),
        'font_weights' => $font->getFontWeights(),
        'font_styles' => $font->getFontStyles(),
      ];
    }
    $styles = [];
    foreach ($this->styles(TRUE) as $style) {
      $styles[] = [
        'font' => $style->getFontId(),
        'font_weight' => $style->getFontWeight(),
        'font_style' => (string) $style->get('font_style'),
        'hidden' => $style->isHidden(),
      ];
    }
    return GoogleFonts::url($fonts, $styles, $skip, $hosted);
  }

  /**
   * Font families the theme loads itself, in any of its global libraries.
   *
   * Reads the CSS files of the libraries the theme (and its base themes)
   * attach on every page: their @font-face families, and the families of
   * any Google Fonts stylesheet they link. Cached until the library info is
   * rebuilt (drush cr).
   *
   * @param \Drupal\Core\Theme\ActiveTheme|null $theme
   *   The theme, or NULL for the active theme.
   *
   * @return string[]
   *   Family names.
   */
  public function themeFontFamilies(?ActiveTheme $theme = NULL): array {
    $theme ??= $this->themeManager?->getActiveTheme();
    if (!$theme) {
      return [];
    }
    $cid = 'meck_typography:theme_fonts:' . $theme->getName();
    if ($cached = $this->cache->get($cid)) {
      return $cached->data;
    }
    $paths = [$theme->getName() => $theme->getPath()];
    foreach ($theme->getBaseThemeExtensions() as $name => $extension) {
      $paths[$name] = $extension->getPath();
    }
    $families = [];
    foreach ($theme->getLibraries() as $library) {
      [$provider, $name] = array_pad(explode('/', (string) $library, 2), 2, '');
      if (!isset($paths[$provider])) {
        continue;
      }
      $file = DRUPAL_ROOT . '/' . $paths[$provider] . '/' . $provider . '.libraries.yml';
      $definitions = is_file($file) ? (array) Yaml::decode((string) file_get_contents($file)) : [];
      foreach ((array) ($definitions[$name]['css'] ?? []) as $files) {
        foreach (array_keys((array) $files) as $css) {
          $css = (string) $css;
          if (preg_match('#^(https?:)?//#', $css)) {
            $families = array_merge($families, GoogleFonts::urlFamilies($css));
            continue;
          }
          $path = str_starts_with($css, '/') ? DRUPAL_ROOT . $css : DRUPAL_ROOT . '/' . $paths[$provider] . '/' . $css;
          if (is_file($path) && filesize($path) < 10 * 1024 * 1024) {
            $families = array_merge($families, GoogleFonts::fontFaceFamilies((string) file_get_contents($path)));
          }
        }
      }
    }
    $families = array_values(array_unique($families));
    $this->cache->set($cid, $families, CacheBackendInterface::CACHE_PERMANENT, ['library_info']);
    return $families;
  }

  /**
   * The generated stylesheet and its short hash.
   *
   * @return array{css: string, hash: string}
   */
  public function css(): array {
    if ($cached = $this->cache->get('meck_typography:css')) {
      return $cached->data;
    }
    $css = $this->builder()->css($this->siteOverrides());
    // 1.1.0: heading accent bar color classes (they only set a variable).
    $css .= PaletteColor::barCss();
    $data = ['css' => $css, 'hash' => substr(hash('sha256', $css), 0, 12)];
    $this->cache->set('meck_typography:css', $data, CacheBackendInterface::CACHE_PERMANENT, array_merge(self::TAGS, ['meck_colors_tokens']));
    return $data;
  }

  /**
   * The generated stylesheet URI, written if missing; NULL if not writable.
   */
  public function cssUri(): ?string {
    $data = $this->css();
    $uri = self::DIRECTORY . '/meck-typography-' . $data['hash'] . '.css';
    if (file_exists($uri)) {
      return $uri;
    }
    try {
      $dir = self::DIRECTORY;
      if (!$this->fileSystem->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
        return NULL;
      }
      $replace = FileExists::Replace;
      $this->fileSystem->saveData($data['css'], $uri, $replace);
      $this->pruneOldFiles($uri);
      return $uri;
    }
    catch (\Throwable) {
      return NULL;
    }
  }

  /**
   * Keeps the 3 newest generated files in our own folder.
   */
  protected function pruneOldFiles(string $current): void {
    $realpath = $this->fileSystem->realpath(self::DIRECTORY);
    if (!$realpath) {
      return;
    }
    $files = glob($realpath . '/meck-typography-*.css') ?: [];
    usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    foreach (array_slice($files, 3) as $file) {
      if (basename($file) !== basename($current)) {
        @unlink($file);
      }
    }
  }

  /**
   * Called when fonts, styles or settings change.
   */
  public function invalidate(): void {
    $this->reset();
    $this->cacheTagsInvalidator->invalidateTags([self::CACHE_TAG, 'library_info']);
  }

  /**
   * WCAG notes for the seeded (and current) styles, for the status report.
   *
   * @return list<string>
   */
  public function seedWarnings(): array {
    $all = [];
    foreach ($this->styles(TRUE) as $s) {
      $all[$s->id()] = $s->toBuilderArray();
    }
    $out = Accessibility::headingOrderWarnings($all, 'desktop');
    $out = array_merge($out, Accessibility::headingOrderWarnings($all, 'mobile'));
    foreach ($all as $row) {
      $out = array_merge($out, Accessibility::warnings($row));
    }
    return array_values(array_unique($out));
  }

  /**
   * Font options for a select: id => label.
   */
  public function fontOptions(): array {
    $out = [];
    foreach ($this->fonts() as $id => $f) {
      $out[$id] = $f->label();
    }
    return $out;
  }

}
