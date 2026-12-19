<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManager;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\language\Entity\ConfigurableLanguage;

/**
 * The County's languages: which are offered, and how they are shown.
 *
 * Managed on Configuration > Regional and language > County languages
 * (LanguagesForm), in three groups:
 * - Quick access: up to four tiles at the top of "Select a language"
 *   (English first).
 * - More languages: listed A to Z under them.
 * - Inactive: every other language Drupal knows, plus Hmong.
 *
 * Quick access and More languages together are the active languages: the
 * ones the language select offers and pages are translated into. Saved in
 * meck_canvas.languages; until it is saved, the County's list of Dec. 18,
 * 2026 is used.
 */
final class Languages {

  /**
   * Quick access until the page is saved.
   */
  public const DEFAULT_QUICK = ['en', 'es', 'te', 'vi'];

  /**
   * More languages until the page is saved (the County's list of Dec. 18).
   */
  public const DEFAULT_MORE = [
    'fr', 'zh-hans', 'zh-hant', 'ru', 'ar', 'pt-br', 'ht', 'ko', 'gu', 'hi',
    'my', 'ne', 'ta', 'hmn', 'fil', 'uk', 'prs', 'de',
  ];

  /**
   * At most this many Quick access tiles.
   */
  public const MAX_QUICK = 4;

  /**
   * Languages Drupal does not know: code => [English, own name, direction].
   */
  public const EXTRA = [
    'hmn' => ['Hmong', 'Hmoob', LanguageInterface::DIRECTION_LTR],
  ];

  /**
   * Names the County uses in place of Drupal's: code => [English, own name].
   * NULL keeps Drupal's.
   */
  public const NAMES = [
    'my' => [NULL, 'မြန်မာဘာသာ'],
    'pt-br' => ['Portuguese', 'Português'],
    'pt-pt' => ['Portuguese, Portugal', 'Português, Portugal'],
    'prs' => ['Dari', NULL],
    'fa' => ['Persian (Farsi)', NULL],
  ];

  /**
   * The country flag shown with a language: code => flag file name (ISO
   * 3166 code). Languages with no single country (Hmong, Esperanto, Latin...)
   * have none and get a globe. The theme shows a flag only if its file is in
   * images/flags.
   */
  public const FLAGS = [
    'en' => 'us', 'es' => 'mx', 'te' => 'in', 'vi' => 'vn', 'fr' => 'fr',
    'zh-hans' => 'cn', 'zh-hant' => 'tw', 'ru' => 'ru', 'ar' => 'sa',
    'pt' => 'pt', 'pt-pt' => 'pt', 'pt-br' => 'br', 'ht' => 'ht', 'ko' => 'kr',
    'gu' => 'in', 'hi' => 'in', 'my' => 'mm', 'ne' => 'np', 'ta' => 'in',
    'fil' => 'ph', 'tl' => 'ph', 'uk' => 'ua', 'prs' => 'af', 'de' => 'de',
    'ja' => 'jp', 'it' => 'it', 'pl' => 'pl', 'fa' => 'ir', 'ur' => 'pk',
    'bn' => 'bd', 'pa' => 'in', 'mr' => 'in', 'kn' => 'in', 'ml' => 'in',
    'th' => 'th', 'km' => 'kh', 'lo' => 'la', 'id' => 'id', 'ms' => 'my',
    'tr' => 'tr', 'el' => 'gr', 'he' => 'il', 'am' => 'et', 'so' => 'so',
    'sw' => 'ke', 'nl' => 'nl', 'ro' => 'ro', 'hu' => 'hu', 'cs' => 'cz',
    'sk' => 'sk', 'sr' => 'rs', 'hr' => 'hr', 'bs' => 'ba', 'bg' => 'bg',
    'sq' => 'al', 'hy' => 'am', 'ka' => 'ge', 'ps' => 'af', 'uz' => 'uz',
    'mn' => 'mn', 'si' => 'lk', 'sv' => 'se', 'da' => 'dk', 'nb' => 'no',
    'fi' => 'fi', 'is' => 'is', 'et' => 'ee', 'lv' => 'lv', 'lt' => 'lt',
    'sl' => 'si', 'mk' => 'mk', 'be' => 'by', 'kk' => 'kz', 'ky' => 'kg',
    'tg' => 'tj', 'az' => 'az', 'af' => 'za', 'ga' => 'ie', 'cy' => 'gb',
    'gl' => 'es', 'ca' => 'es', 'eu' => 'es', 'ne-np' => 'np',
  ];

  /**
   * The catalog, built once per request.
   */
  private ?array $catalog = NULL;

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LanguageManagerInterface $languageManager,
  ) {}

  /**
   * Every language that can be offered, A to Z by English name.
   *
   * @return array<string, array{code: string, english: string, name: string, dir: string, flag: string, exists: bool}>
   */
  public function catalog(): array {
    if ($this->catalog !== NULL) {
      return $this->catalog;
    }
    $list = [];
    $standard = LanguageManager::getStandardLanguageList() + self::EXTRA;
    foreach ($standard as $code => $names) {
      // Drupal's test language.
      if ($code === 'xx-lolspeak') {
        continue;
      }
      $list[$code] = $this->describe((string) $code, $names);
    }
    // Languages added on this site by hand are offered too.
    foreach ($this->languageManager->getLanguages() as $code => $language) {
      if (!isset($list[$code])) {
        $list[$code] = $this->describe($code, [$language->getName(), $language->getName(), $language->getDirection()]);
      }
      $list[$code]['exists'] = TRUE;
    }
    uasort($list, static fn(array $a, array $b): int => strcasecmp($a['english'], $b['english']));
    return $this->catalog = $list;
  }

  /**
   * One language's names, direction and flag.
   */
  private function describe(string $code, array $names): array {
    [$english, $own] = self::NAMES[$code] ?? [NULL, NULL];
    // Drupal wraps right-to-left names in a left-to-right mark (U+202D).
    $native = trim(str_replace("\u{202D}", '', (string) ($names[1] ?? $names[0])));
    return [
      'code' => $code,
      'english' => (string) ($english ?? $names[0]),
      'name' => (string) ($own ?? $native),
      'dir' => ($names[2] ?? LanguageInterface::DIRECTION_LTR) === LanguageInterface::DIRECTION_RTL ? 'rtl' : 'ltr',
      'flag' => self::FLAGS[$code] ?? '',
      'exists' => FALSE,
    ];
  }

  /**
   * The address of a language's flag in the meck_uswds theme, or of the
   * globe for a language with no flag (or no flag file yet).
   */
  public function flagUrl(string $code): string {
    static $dir;
    $dir ??= \Drupal::service('extension.list.theme')->exists('meck_uswds')
      ? \Drupal::service('extension.list.theme')->getPath('meck_uswds') . '/images/flags/'
      : '';
    if ($dir === '') {
      return '';
    }
    $flag = self::FLAGS[$code] ?? '';
    $file = ($flag !== '' && is_file(DRUPAL_ROOT . '/' . $dir . $flag . '.svg')) ? $flag : 'language';
    return base_path() . $dir . $file . '.svg';
  }

  /**
   * One language from the catalog, or NULL.
   */
  public function get(string $code): ?array {
    return $this->catalog()[$code] ?? NULL;
  }

  /**
   * Quick access, in order (English first).
   *
   * @return string[]
   */
  public function quick(): array {
    $saved = $this->configFactory->get('meck_canvas.languages')->get('quick');
    return is_array($saved) && $saved ? array_values($saved) : self::DEFAULT_QUICK;
  }

  /**
   * More languages, in the saved order.
   *
   * @return string[]
   */
  public function more(): array {
    $saved = $this->configFactory->get('meck_canvas.languages')->get('more');
    return is_array($saved) && $this->configFactory->get('meck_canvas.languages')->get('quick') ? array_values($saved) : self::DEFAULT_MORE;
  }

  /**
   * Every active language: Quick access, then More languages.
   *
   * @return string[]
   */
  public function active(): array {
    return array_values(array_unique(array_merge($this->quick(), $this->more())));
  }

  /**
   * TRUE when the language is offered.
   */
  public function isActive(string $code): bool {
    return in_array($code, $this->active(), TRUE);
  }

  /**
   * The active languages pages are translated into (not the site's default
   * language), that exist on this site.
   *
   * @return string[]
   */
  public function targets(): array {
    $default = $this->languageManager->getDefaultLanguage()->getId();
    return array_values(array_filter($this->active(), fn(string $code): bool => $code !== $default && $this->languageManager->getLanguage($code) !== NULL));
  }

  /**
   * Saves the groups and adds any active language the site does not have.
   *
   * Languages made inactive are not deleted: deleting a language deletes
   * every page's translation in it. They stop being offered and translated;
   * delete them on the Languages page if wanted.
   *
   * @return string[]
   *   The languages added to the site.
   */
  public function save(array $quick, array $more): array {
    $catalog = $this->catalog();
    $default = $this->languageManager->getDefaultLanguage()->getId();
    $quick = array_values(array_unique(array_filter($quick, static fn($c): bool => isset($catalog[$c]))));
    // The site's own language is always offered, first.
    $quick = array_values(array_unique(array_merge([$default], $quick)));
    $quick = array_slice($quick, 0, self::MAX_QUICK);
    $more = array_values(array_diff(array_unique(array_filter($more, static fn($c): bool => isset($catalog[$c]))), $quick));
    $this->configFactory->getEditable('meck_canvas.languages')
      ->set('quick', $quick)
      ->set('more', $more)
      ->save();
    return $this->sync();
  }

  /**
   * Adds the active languages the site does not have yet, named in their own
   * language, and orders all active languages as listed.
   *
   * @return string[]
   *   The languages added.
   */
  public function sync(): array {
    $added = [];
    if (!\Drupal::moduleHandler()->moduleExists('language')) {
      return $added;
    }
    $catalog = $this->catalog();
    foreach ($this->active() as $weight => $code) {
      $info = $catalog[$code] ?? NULL;
      if ($info === NULL) {
        continue;
      }
      $language = ConfigurableLanguage::load($code);
      if ($language === NULL) {
        $language = isset(self::EXTRA[$code])
          ? ConfigurableLanguage::create(['id' => $code, 'label' => $info['name']])
          : ConfigurableLanguage::createFromLangcode($code);
        $added[] = $code;
      }
      $language->setName($info['name'])->setWeight($weight);
      $language->set('direction', $info['dir'] === 'rtl' ? LanguageInterface::DIRECTION_RTL : LanguageInterface::DIRECTION_LTR);
      $language->save();
    }
    $this->catalog = NULL;
    return $added;
  }

}
