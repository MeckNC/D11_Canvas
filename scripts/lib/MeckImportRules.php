<?php

declare(strict_types=1);

/**
 * What comes over from the live sites, and where links to the rest go.
 *
 * Mike's rules, Dec. 31, 2026:
 * - News and events from July 1, 2026, on.
 * - Of the global pages, Subscribe on every site (each can have its own
 *   mailing lists), and the two policy pages on www only. The live 404, test
 *   and template pages stay behind.
 * - Links on our pages are updated to the new address. No redirects.
 *
 * Used by meck-www-sync.php, meck-event-import.php, meck-retired-pages.php
 * and meck-link-fixes.php.
 */
final class MeckImportRules {

  /**
   * News and events from this day on, Eastern time.
   */
  public const SINCE = '2026-07-01';

  public const WWW = 'https://www.mecknc.gov';

  /**
   * Where links to news and events that stay behind go.
   */
  public const INSTEAD = [
    'news' => 'https://news.mecknc.gov',
    'event' => 'https://calendar.mecknc.gov',
  ];

  /**
   * Global pages on every site, in lower case.
   */
  private const EVERY_SITE = ['/subscribe'];

  /**
   * Global pages on www only: lower-case path => the page on www.
   */
  private const WWW_ONLY = [
    '/policies/web-accessibility-statement' => '/Policies/Web-Accessibility-Statement',
    '/policies/privacy-and-legal-notices' => '/Policies/Privacy-and-Legal-Notices',
  ];

  /**
   * Other live addresses of a site => the address its content is read from.
   */
  private const SAME_SITE = [
    'parks.mecknc.gov' => 'parkandrec.mecknc.gov',
    'hlc.mecknc.gov' => 'hl.mecknc.gov',
    'aq.mecknc.gov' => 'airquality.mecknc.gov',
    'aud.mecknc.gov' => 'audit.mecknc.gov',
    'countynews.mecknc.gov' => 'news.mecknc.gov',
    'omb.mecknc.gov' => 'budget.mecknc.gov',
    'recycle.mecknc.gov' => 'wipeoutwaste.mecknc.gov',
    'tao.mecknc.gov' => 'tax.mecknc.gov',
    'ele.mecknc.gov' => 'vote.mecknc.gov',
    'spe.mecknc.gov' => 'strategy.mecknc.gov',
    'mswcd.mecknc.gov' => 'conserve.mecknc.gov',
    'home.mecknc.gov' => 'www.mecknc.gov',
    'mecknc.gov' => 'www.mecknc.gov',
  ];

  /**
   * Pages that stay behind: host => lower-case path => "news" or "event".
   */
  private array $retired = [];

  /**
   * Reads the list made by meck-retired-pages.php, when there is one.
   */
  public static function load(string $file = __DIR__ . '/../data/meck-retired-pages.json'): self {
    $rules = new self();
    $data = is_file($file) ? json_decode((string) file_get_contents($file), TRUE, 512, JSON_THROW_ON_ERROR) : [];
    foreach ($data['sites'] ?? [] as $host => $kinds) {
      foreach ($kinds as $kind => $paths) {
        foreach ($paths as $path) {
          $rules->retire($host, $path, $kind);
        }
      }
    }
    return $rules;
  }

  /**
   * Notes a page that stays behind.
   */
  public function retire(string $host, string $path, string $kind): void {
    if (!isset(self::INSTEAD[$kind])) {
      throw new \InvalidArgumentException("Unknown kind $kind.");
    }
    $host = strtolower($host);
    $this->retired[self::SAME_SITE[$host] ?? $host][self::path($path)] = $kind;
  }

  /**
   * Whether a news story comes over.
   *
   * @param array $attributes
   *   The live story's JSON:API attributes.
   */
  public static function keepNews(array $attributes): bool {
    $date = self::time($attributes['field_published_date'] ?? NULL) ?? self::time($attributes['created'] ?? NULL);
    return $date !== NULL && $date >= self::since();
  }

  /**
   * Whether an event comes over: one of its dates ends July 1 or later.
   *
   * @param array $attributes
   *   The live event's JSON:API attributes.
   */
  public static function keepEvent(array $attributes): bool {
    foreach ((array) ($attributes['field_event_datetime'] ?? []) as $d) {
      $end = self::time($d['end_value'] ?? NULL) ?? self::time($d['value'] ?? NULL);
      if ($end !== NULL && $end >= self::since()) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Whether a live global page comes over from this site.
   */
  public static function keepGlobal(string $path, string $source): bool {
    $path = self::path($path);
    return in_array($path, self::EVERY_SITE, TRUE) || (isset(self::WWW_ONLY[$path]) && self::isWww(self::host($source)));
  }

  /**
   * The address a link should have now.
   *
   * @param string $href
   *   The link as written: a full address or a path.
   * @param string $host
   *   The live host of the site the link is on.
   *
   * @return string
   *   The new address, or the same text when nothing changes.
   */
  public function href(string $href, string $host): string {
    $url = html_entity_decode(trim($href), ENT_QUOTES | ENT_HTML5);
    $prefix = str_starts_with($url, 'internal:/') ? 'internal:' : '';
    $url = substr($url, strlen($prefix));
    if (!preg_match('~^(?:(?:https?:)?//([a-z0-9.-]+))?(/[^?#]*)~i', $url, $m)) {
      return $href;
    }
    $on = $m[1] !== '' ? strtolower($m[1]) : strtolower($host);
    if ($on !== 'mecknc.gov' && !str_ends_with($on, '.mecknc.gov')) {
      return $href;
    }
    $path = self::path(rawurldecode($m[2]));
    if (isset(self::WWW_ONLY[$path])) {
      // The page is on www already: leave www's own links as they are.
      return self::isWww($on) ? $href : self::WWW . self::WWW_ONLY[$path] . (($hash = strstr($url, '#')) ? $hash : '');
    }
    $kind = $this->retired[self::SAME_SITE[$on] ?? $on][$path] ?? NULL;
    return $kind ? self::INSTEAD[$kind] : $href;
  }

  /**
   * Updates the links in text or in one link value.
   */
  public function text(string $value, string $host): string {
    if (preg_match('~^(https?://|//|/|internal:/)[^\s<>"\']*$~i', $value)) {
      return $this->href($value, $host);
    }
    if (stripos($value, 'href') === FALSE) {
      return $value;
    }
    return preg_replace_callback('~(<a\b[^>]*?\shref\s*=\s*)(["\'])(.*?)\2~is', function (array $m) use ($host): string {
      $new = $this->href($m[3], $host);
      return $new === $m[3] ? $m[0] : $m[1] . $m[2] . htmlspecialchars($new, ENT_QUOTES | ENT_HTML5) . $m[2];
    }, $value) ?? $value;
  }

  /**
   * The first moment that counts.
   */
  public static function since(): int {
    return (new \DateTimeImmutable(self::SINCE, new \DateTimeZone('America/New_York')))->getTimestamp();
  }

  /**
   * The host of an address, in lower case.
   */
  public static function host(string $url): string {
    return strtolower((string) parse_url($url, PHP_URL_HOST));
  }

  private static function isWww(string $host): bool {
    return in_array($host, ['www.mecknc.gov', 'mecknc.gov'], TRUE);
  }

  private static function path(string $path): string {
    return '/' . strtolower(trim($path, '/ '));
  }

  /**
   * A live date as a timestamp: seconds, a day, or a date and time.
   */
  private static function time(mixed $v): ?int {
    if ($v === NULL || $v === '') {
      return NULL;
    }
    if (is_numeric($v)) {
      return (int) $v;
    }
    // A day is a day in Mecklenburg; a time with no zone is stored as UTC.
    $zone = new \DateTimeZone(preg_match('/^\d{4}-\d\d-\d\d$/', (string) $v) ? 'America/New_York' : 'UTC');
    try {
      return (new \DateTimeImmutable((string) $v, $zone))->getTimestamp();
    }
    catch (\Exception) {
      return NULL;
    }
  }

}
