<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\TypedData\TraversableTypedDataInterface;

/**
 * Translates the site's own text with AI: everything around the page.
 *
 * Page text is translated by AutoTranslate. This covers the rest:
 * - Interface text: the theme's and the County components' fixed text
 *   ("Official website of Mecklenburg County.", "Was this page
 *   helpful?", "Yes"), found in their templates and scripts.
 * - Site text: text that changes per site or comes from the County site at
 *   runtime (menu link titles, the department name). The theme shows it
 *   through t() with the context SiteTranslate::CONTEXT, so Drupal lists it
 *   once it has been shown in another language.
 * - Settings: blocks of the meck_uswds theme (footer contact, office
 *   location...), the site name, the County front-end settings and views
 *   with a public page (search results), by their settings schema (only
 *   text people read).
 *
 * Interface and site text go to Drupal's interface translation (marked as
 * customized, so a translation import never replaces them); settings go to
 * settings translation. Existing translations are kept unless refreshed.
 */
final class SiteTranslate {

  /**
   * The t() context of site text (see meck_uswds _meck_uswds_site_text()).
   */
  public const CONTEXT = 'meck site text';

  /**
   * Settings translated, by name prefix.
   */
  public const CONFIG_PREFIXES = [
    'system.site',
    'meck_page_feedback.',
    'meck_regions.',
    'meck_not_found_feedback.',
    'meck_footer_blocks.',
    'meck_search.site_settings',
  ];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LanguageManagerInterface $languageManager,
    private readonly Languages $languages,
  ) {}

  /**
   * Translates everything into the given languages.
   *
   * @param string[] $codes
   *   Language codes (active, not the site language).
   * @param bool $refresh
   *   Translate again text that already has a translation.
   * @param callable|null $log
   *   Called with one line per thing done.
   *
   * @return array{strings: int, settings: int, failed: int}
   */
  public function translate(array $codes, bool $refresh = FALSE, ?callable $log = NULL): array {
    $log ??= static fn(string $line) => NULL;
    $done = ['strings' => 0, 'settings' => 0, 'failed' => 0];
    $languages = array_filter(array_map(fn(string $c) => $this->languageManager->getLanguage($c), $codes));
    if (!$languages || !\Drupal::moduleHandler()->moduleExists('locale')) {
      return $done;
    }
    $translator = \Drupal::service('ai_translate.text_translator');
    $source_language = $this->languageManager->getDefaultLanguage();

    // Interface and site text.
    $storage = \Drupal::service('locale.storage');
    $strings = [];
    foreach ($this->templateStrings() as $text) {
      $strings[] = [$text, ''];
    }
    foreach ($storage->getStrings(['context' => self::CONTEXT]) as $string) {
      $strings[] = [$string->getString(), self::CONTEXT];
    }
    // Any other text Drupal showed on a page in one of these languages (not
    // an admin page), such as text set in a module's code.
    foreach ($this->seenOnPages(array_map(static fn($l) => $l->getId(), $languages)) as [$text, $context]) {
      $strings[] = [$text, $context];
    }
    $lids = [];
    foreach ($strings as [$text, $context]) {
      $source = $storage->findString(['source' => $text, 'context' => $context]);
      if ($source === NULL) {
        $source = $storage->createString(['source' => $text, 'context' => $context]);
        $source->save();
      }
      foreach ($languages as $language) {
        $code = $language->getId();
        $existing = $storage->findTranslation(['lid' => $source->getId(), 'language' => $code]);
        if ($existing && $existing->isTranslation() && !$refresh) {
          continue;
        }
        $translated = $this->ask($translator, $text, $language, $source_language);
        if ($translated === NULL) {
          $done['failed']++;
          $log("could not translate into $code: $text");
          continue;
        }
        if ($existing && $existing->isTranslation()) {
          $existing->setString($translated)->setCustomized(TRUE)->save();
        }
        else {
          $storage->createTranslation([
            'lid' => $source->getId(),
            'language' => $code,
            'translation' => $translated,
          ])->setCustomized(TRUE)->save();
        }
        $lids[$code][] = $source->getId();
        $done['strings']++;
      }
    }
    if ($lids) {
      foreach ($lids as $code => $ids) {
        _locale_refresh_translations([$code], $ids);
      }
    }

    // Settings.
    $typed = \Drupal::service('config.typed');
    foreach ($this->configNames() as $name) {
      $data = $this->configFactory->getEditable($name)->getRawData();
      if (!$data || !$typed->hasConfigSchema($name)) {
        continue;
      }
      try {
        $texts = $this->configTexts($typed->createFromNameAndData($name, $data));
      }
      catch (\Throwable) {
        continue;
      }
      foreach ($languages as $language) {
        $code = $language->getId();
        $override = $this->languageManager->getLanguageConfigOverride($code, $name);
        $changed = FALSE;
        foreach ($texts as $path => $text) {
          if (!$refresh && is_string($override->get($path)) && $override->get($path) !== '') {
            continue;
          }
          $translated = $this->ask($translator, $text, $language, $source_language);
          if ($translated === NULL) {
            $done['failed']++;
            $log("could not translate $name:$path into $code");
            continue;
          }
          $override->set($path, $translated);
          $changed = TRUE;
          $done['settings']++;
        }
        if ($changed) {
          $override->save();
          $log("$name: $code");
        }
      }
    }

    // 0.35.3: "library_info" too. Drupal writes each language's script text to
    // a new file and deletes the old one, but its saved script lists keep the
    // old file's name, and pages then showed "Warning: file_get_contents(
    // assets://languages/vi_...js)".
    Cache::invalidateTags(['rendered', 'locale', 'library_info']);
    return $done;
  }

  /**
   * Translates one text, keeping its placeholders and HTML tags.
   */
  private function ask($translator, string $text, LanguageInterface $to, LanguageInterface $from): ?string {
    // Paced and retried: a new OpenAI account allows few requests a minute,
    // and a refusal ("rate limit") comes back as an empty answer.
    $translated = '';
    foreach ([0, 5, 15, 30, 60] as $wait) {
      if ($wait) {
        sleep($wait);
      }
      usleep(300000);
      try {
        $translated = trim((string) $translator->translateContent($text, $to, $from));
      }
      catch (\Throwable) {
        $translated = '';
      }
      if ($translated !== '') {
        break;
      }
    }
    if ($translated === '') {
      return NULL;
    }
    // Placeholders (@name, %name, :name) and tags must come back unchanged.
    $marks = static function (string $s): array {
      preg_match_all('/[@%:!][a-z_][a-z0-9_]*|<\/?[a-z][a-z0-9]*/i', $s, $m);
      $m = $m[0];
      sort($m);
      return $m;
    };
    if ($marks($text) !== $marks($translated)) {
      return NULL;
    }
    return $translated;
  }

  /**
   * Fixed text in the front-end templates and scripts of the County theme
   * and components: 'text'|t in Twig, Drupal.t('text') in JavaScript.
   *
   * @return string[]
   */
  public function templateStrings(): array {
    $roots = [];
    foreach (['meck_uswds'] as $theme) {
      if (\Drupal::service('extension.list.theme')->exists($theme)) {
        $roots[] = DRUPAL_ROOT . '/' . \Drupal::service('extension.list.theme')->getPath($theme);
      }
    }
    foreach (glob(DRUPAL_ROOT . '/modules/custom/{,pid_ws/}*/{components,templates,js}', GLOB_BRACE | GLOB_ONLYDIR) ?: [] as $dir) {
      $roots[] = $dir;
    }
    $found = [];
    foreach ($roots as $root) {
      $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
      foreach ($files as $file) {
        $path = $file->getPathname();
        if (str_contains($path, '/node_modules/') || str_contains($path, '/vendor/') || str_contains($path, '/tests/')) {
          continue;
        }
        $body = NULL;
        if (str_ends_with($path, '.twig')) {
          $body = (string) file_get_contents($path);
          // 'Text'|t or "Text"|t, with or without arguments; no context.
          preg_match_all('/(["\'])((?:(?!\1)[^\\\\]|\\\\.)+?)\1\s*\|\s*t\b(?!\s*\(\s*\{[^}]*context)/', $body, $m);
          foreach ($m[2] as $text) {
            $found[] = stripcslashes($text);
          }
        }
        elseif (str_ends_with($path, '.theme') || (str_ends_with($path, '.php') && str_contains($path, '/themes/'))) {
          // 0.15.4: t('Text') in the theme's PHP (banner links such as
          // Employment and Accessibility Support, the search page summary);
          // only literal text without a context.
          $body = (string) file_get_contents($path);
          preg_match_all('/(?<![\\w$>])t\(\s*([\'"])((?:(?!\1)[^\\\\]|\\\\.)+?)\1\s*\)/', $body, $m);
          foreach ($m[2] as $text) {
            if (!str_contains($text, '@') && !str_contains($text, '%') && !str_contains($text, '!')) {
              $found[] = stripcslashes($text);
            }
          }
        }
        elseif (str_ends_with($path, '.js') && !str_ends_with($path, '.min.js')) {
          $body = (string) file_get_contents($path);
          preg_match_all('/Drupal\.t\(\s*([\'"])((?:(?!\1)[^\\\\]|\\\\.)+?)\1\s*[,)]/', $body, $m);
          foreach ($m[2] as $text) {
            $found[] = stripcslashes($text);
          }
        }
      }
    }
    $found = array_filter(array_map('trim', $found), static fn(string $t): bool => $t !== '' && preg_match('/[a-z]{2}/i', $t) === 1 && mb_strlen($t) < 1000);
    return array_values(array_unique($found));
  }

  /**
   * Settings whose text is shown to visitors.
   *
   * @return string[]
   */
  public function configNames(): array {
    $names = [];
    foreach ($this->configFactory->listAll('block.block.') as $name) {
      if (($this->configFactory->get($name)->get('theme')) === 'meck_uswds') {
        $names[] = $name;
      }
    }
    // Views with a page visitors open (search results and the like): their
    // titles, exposed filter labels and placeholders, header and empty text.
    foreach ($this->configFactory->listAll('views.view.') as $name) {
      $view = $this->configFactory->get($name);
      if (!$view->get('status')) {
        continue;
      }
      foreach ((array) $view->get('display') as $display) {
        $path = (string) ($display['display_options']['path'] ?? '');
        if (($display['display_plugin'] ?? '') === 'page' && $path !== '' && !str_starts_with($path, 'admin') && !str_contains($path, '%')) {
          $names[] = $name;
          break;
        }
      }
    }
    foreach (self::CONFIG_PREFIXES as $prefix) {
      foreach ($this->configFactory->listAll($prefix) as $name) {
        $names[] = $name;
      }
    }
    return array_values(array_unique($names));
  }

  /**
   * Readable text in settings: path (dotted) => text.
   *
   * @return array<string, string>
   */
  private function configTexts($data): array {
    $texts = [];
    $walk = function ($element, array $parents) use (&$walk, &$texts): void {
      if ($element instanceof TraversableTypedDataInterface) {
        foreach ($element as $key => $child) {
          $walk($child, array_merge($parents, [(string) $key]));
        }
        return;
      }
      $definition = $element->getDataDefinition();
      $type = $definition->getDataType();
      $value = $element->getValue();
      if (!$parents || !is_string($value) || trim(strip_tags($value)) === '') {
        return;
      }
      // Readable text only: not date formats, paths or machine names.
      if (in_array($type, ['date_format', 'path', 'uri', 'email'], TRUE)) {
        return;
      }
      if (!empty($definition['translatable']) || in_array($type, ['label', 'text'], TRUE)) {
        $texts[implode('.', $parents)] = $value;
      }
    };
    $walk($data, []);
    // Block titles show only when "Display title" is on.
    if (isset($texts['settings.label']) && $data instanceof TraversableTypedDataInterface) {
      $raw = $data->getValue();
      if (empty($raw['settings']['label_display'])) {
        unset($texts['settings.label']);
      }
    }
    return $texts;
  }

  /**
   * Text Drupal recorded on pages shown in these languages: [text, context].
   *
   * Drupal notes the page address where it first needed a translation of a
   * text; this takes those noted under /es/..., /vi/... and so on, leaving
   * out admin, edit and Canvas pages.
   *
   * @param string[] $codes
   *
   * @return array<int, array{0: string, 1: string}>
   */
  public function seenOnPages(array $codes): array {
    $prefixes = (array) $this->configFactory->get('language.negotiation')->get('url.prefixes');
    $database = \Drupal::database();
    $query = $database->select('locales_location', 'l');
    $query->join('locales_source', 's', 's.lid = l.lid');
    $query->fields('s', ['source', 'context'])->condition('l.type', 'path');
    $or = $query->orConditionGroup();
    foreach ($codes as $code) {
      $prefix = $prefixes[$code] ?? $code;
      if ($prefix === '') {
        continue;
      }
      $or->condition('l.name', '/' . $database->escapeLike($prefix), '=');
      $or->condition('l.name', '/' . $database->escapeLike($prefix) . '/%', 'LIKE');
      $or->condition('l.name', '/' . $database->escapeLike($prefix) . '?%', 'LIKE');
    }
    if (!count($or->conditions()) || count($or->conditions()) === 1) {
      return [];
    }
    $query->condition($or);
    foreach (['/admin', '/edit', '/canvas', '/user', '/batch', '/system/'] as $skip) {
      $query->condition('l.name', '%' . $database->escapeLike($skip) . '%', 'NOT LIKE');
    }
    $query->distinct();
    $out = [];
    foreach ($query->execute() as $row) {
      if (trim((string) $row->source) !== '' && mb_strlen((string) $row->source) < 1000) {
        $out[] = [(string) $row->source, (string) $row->context];
      }
    }
    return $out;
  }

  /**
   * Languages that pages are translated into on this site.
   *
   * @return string[]
   */
  public function languagesInUse(): array {
    $default = $this->languageManager->getDefaultLanguage()->getId();
    $codes = \Drupal::database()->select('node_field_data', 'n')
      ->fields('n', ['langcode'])
      ->condition('langcode', $default, '<>')
      ->distinct()
      ->execute()
      ->fetchCol();
    return array_values(array_intersect($this->languages->targets(), $codes));
  }

}
