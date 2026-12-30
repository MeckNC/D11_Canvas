<?php

declare(strict_types=1);

namespace Drupal\meck_fontawesome;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;
use GuzzleHttp\ClientInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Which Font Awesome styles and icons editors may pick.
 *
 * Www is the single source of truth. On www the list is edited on the admin
 * page and kept in State (key meck_fontawesome.allowed), and www publishes it
 * at the public, anonymous, read-only feed /meck-fontawesome/allowed.json.
 * Every other site reads that feed (cron, and the admin page or a block form
 * when the copy is older than cache_ttl), checks and cleans it, and keeps the
 * last good copy in State (meck_fontawesome.remote). A failed or bad read
 * changes nothing. No key, token or login exists anywhere in this.
 *
 * State is never part of configuration, so a deploy's config import cannot
 * overwrite or delete the list on any site. Only the www address is config.
 *
 * Which site is www: the site whose own host is the host of source_url, or
 * one of source_hosts (shipped empty: www.mecknc.gov is the only www).
 * settings.php may force it with
 * $settings['meck_fontawesome_role'] = 'source' or 'subscriber', and may
 * point a site at another www address with
 * $settings['meck_fontawesome_source_url'] (no secrets in either).
 */
class AllowedList {

  public const STATE_SOURCE = 'meck_fontawesome.allowed';
  public const STATE_REMOTE = 'meck_fontawesome.remote';
  public const STATE_STATUS = 'meck_fontawesome.remote_status';
  public const FORMAT = 'meck_fontawesome.allowed/1';
  public const FEED_PATH = '/meck-fontawesome/allowed.json';
  public const CACHE_TAG = 'meck_fontawesome:allowed';
  public const MAX_ICONS = 5000;
  public const MAX_STYLES = 40;
  public const MAX_BYTES = 1048576;

  /**
   * The starter list, used until a site has its first list.
   *
   * That is www before its first save, other sites before their first good
   * read of www's feed. Common county icons, every one in the Free solid set.
   */
  public const STARTER_STYLES = ['solid'];
  public const STARTER_ICONS = [
    'address-card', 'baby', 'bell', 'book', 'briefcase', 'bullhorn', 'bus', 'calendar', 'calendar-days',
    'car', 'chart-column', 'child', 'circle-info', 'circle-question', 'city', 'clipboard-list', 'clock',
    'comments', 'credit-card', 'dog', 'download', 'envelope', 'file-lines', 'file-pen', 'fire-flame-curved',
    'flag', 'gavel', 'graduation-cap', 'hand-holding-heart', 'handshake', 'heart', 'hospital', 'house',
    'house-chimney', 'id-card', 'landmark', 'leaf', 'link', 'list', 'location-dot', 'magnifying-glass',
    'map', 'money-bill', 'newspaper', 'people-group', 'person', 'phone', 'recycle', 'road', 'scale-balanced',
    'school', 'shield-halved', 'square-parking', 'star', 'syringe', 'tree', 'trash-can',
    'triangle-exclamation', 'truck', 'user', 'users', 'utensils', 'wheelchair', 'wifi',
  ];

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected StateInterface $state,
    protected ClientInterface $httpClient,
    protected RequestStack $requestStack,
    protected TimeInterface $time,
    protected CacheTagsInvalidatorInterface $invalidator,
    protected LoggerChannelFactoryInterface $loggerFactory,
    protected Catalog $catalog,
  ) {}

  /**
   * The parent site's address.
   *
   * 1.0.5: the Meck regions parent site (meck_regions.county_source), the
   * same source as menus, Meck Colors, Typography, Tabs, Buttons and section
   * spacing. A settings.php override still wins; this module's own
   * source_url is only a fallback where meck_regions is not installed.
   */
  public function sourceUrl(): string {
    $url = Settings::get('meck_fontawesome_source_url');
    if ($url === NULL && \Drupal::hasService('meck_regions.county_source')) {
      $url = \Drupal::service('meck_regions.county_source')->baseUrl();
    }
    $url ??= $this->configFactory->get('meck_fontawesome.settings')->get('source_url') ?? '';
    return rtrim(trim((string) $url), '/');
  }

  /**
   * The feed address on www.
   */
  public function feedUrl(): string {
    return $this->sourceUrl() . self::FEED_PATH;
  }

  /**
   * Host[:port] of an address, lower case.
   */
  public static function hostOf(string $url): string {
    $p = parse_url($url);
    if (!is_array($p) || empty($p['host'])) {
      return '';
    }
    return strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '');
  }

  /**
   * This site's own host[:port].
   *
   * Empty when there is no request, e.g. drush without --uri.
   */
  public function ownHost(): string {
    $request = $this->requestStack->getCurrentRequest();
    return $request ? strtolower($request->getHttpHost()) : '';
  }

  /**
   * The role: ['source' or 'subscriber', why].
   */
  public function role(): array {
    $forced = Settings::get('meck_fontawesome_role');
    if ($forced === 'source' || $forced === 'subscriber') {
      return [$forced, 'settings.php ($settings[\'meck_fontawesome_role\'])'];
    }
    // 1.0.5: the Meck regions parent site is the source; every other site
    // follows it.
    if (\Drupal::hasService('meck_regions.county_source')) {
      return \Drupal::service('meck_regions.county_source')->role() === 'county'
        ? ['source', 'this site is the Meck regions parent site']
        : ['subscriber', 'Meck regions: the parent site is ' . (static::hostOf($this->sourceUrl()) ?: 'not set')];
    }
    $own = $this->ownHost();
    $hosts = array_filter(array_merge([static::hostOf($this->sourceUrl())], array_map('strtolower', array_map('strval', (array) $this->configFactory->get('meck_fontawesome.settings')->get('source_hosts')))));
    if ($own !== '' && in_array($own, $hosts, TRUE)) {
      return ['source', 'this site\'s address (' . $own . ') is www'];
    }
    return [
      'subscriber',
      'this site\'s address (' . ($own === '' ? 'unknown' : $own) . ') is not www (' . implode(', ', $hosts) . ')',
    ];
  }

  /**
   * TRUE on www.
   */
  public function isSource(): bool {
    return $this->role()[0] === 'source';
  }

  /**
   * The list in force on this site.
   *
   * @return array{styles: string[], icons: string[], origin: string, updated: int}
   *   origin: 'www' (www's own list), 'feed' (last good copy from www) or
   *   'starter' (no list yet).
   */
  public function current(bool $refresh = FALSE): array {
    if ($this->isSource()) {
      $list = $this->state->get(self::STATE_SOURCE);
      return $this->withCounty(is_array($list) ? $list + ['origin' => 'www'] : $this->starter());
    }
    if ($refresh) {
      $this->refreshIfStale();
    }
    $list = $this->state->get(self::STATE_REMOTE);
    return $this->withCounty(is_array($list) ? $list + ['origin' => 'feed'] : $this->starter());
  }

  /**
   * Adds the county's own icons, allowed on every site.
   */
  protected function withCounty(array $list): array {
    $list['icons'] = array_values(array_unique(array_merge($list['icons'], $this->catalog->county())));
    return $list;
  }

  /**
   * The starter list.
   */
  public function starter(): array {
    return ['styles' => self::STARTER_STYLES, 'icons' => self::STARTER_ICONS, 'origin' => 'starter', 'updated' => 0];
  }

  /**
   * Styles editors may pick here: allowed AND shipped in the font files.
   */
  public function styles(?array $list = NULL): array {
    $list ??= $this->current(TRUE);
    $shipped = array_keys($this->catalog->styles());
    // 1.2.0: a list that still names Regular, no longer shipped, means Solid.
    $styles = array_map(static fn(string $s): string => $s === 'regular' && !in_array($s, $shipped, TRUE) ? 'solid' : $s, $list['styles']);
    return array_values(array_unique(array_intersect($styles, $shipped)));
  }

  /**
   * Saves www's list (www only). Returns FALSE on any other site.
   */
  public function save(array $styles, array $icons): bool {
    if (!$this->isSource()) {
      return FALSE;
    }
    $clean = static::clean($styles, $icons);
    $this->state->set(self::STATE_SOURCE, $clean + ['updated' => $this->time->getCurrentTime()]);
    $this->invalidator->invalidateTags([self::CACHE_TAG]);
    return TRUE;
  }

  /**
   * Adds icons (and their styles) that existing content already uses.
   *
   * Used by the component update hooks so no saved icon falls off www's
   * list. On other sites it changes nothing (the list comes from www) and
   * returns the pairs that www does not allow yet, for the update message.
   *
   * @param array $pairs
   *   A list of [name, style].
   *
   * @return array
   *   On www: the pairs added. Elsewhere: the pairs not on the list.
   */
  public function adopt(array $pairs): array {
    $list = $this->current();
    $out = [];
    $styles = $list['styles'];
    $icons = $list['icons'];
    foreach ($pairs as [$name, $style]) {
      if (!Icon::isValidName((string) $name)) {
        continue;
      }
      $style = Icon::isValidStyle((string) $style) ? (string) $style : 'solid';
      if (!in_array($name, $icons, TRUE) || !in_array($style, $styles, TRUE)) {
        $out[] = [$name, $style];
        $icons[] = $name;
        $styles[] = $style;
      }
    }
    if ($out !== [] && $this->isSource()) {
      $this->save($styles, $icons);
    }
    return $out;
  }

  /**
   * Unique, valid, sorted names; never more than the limits.
   */
  public static function clean(array $styles, array $icons): array {
    $s = [];
    foreach ($styles as $style) {
      if (is_string($style) && Icon::isValidStyle($style)) {
        $s[$style] = $style;
      }
    }
    $i = [];
    foreach ($icons as $icon) {
      if ((is_string($icon) || is_int($icon)) && Icon::isValidName((string) $icon)) {
        $i[(string) $icon] = (string) $icon;
      }
    }
    sort($i, SORT_STRING);
    return [
      'styles' => array_slice(array_values($s), 0, self::MAX_STYLES),
      'icons' => array_slice($i, 0, self::MAX_ICONS),
    ];
  }

  /**
   * Checks a decoded feed. Returns the clean list or NULL (reject it all).
   */
  public static function validateFeed(mixed $data): ?array {
    if (!is_array($data) || ($data['format'] ?? NULL) !== self::FORMAT) {
      return NULL;
    }
    if (!isset($data['styles'], $data['icons']) || !is_array($data['styles']) || !is_array($data['icons']) || !array_is_list($data['styles']) || !array_is_list($data['icons'])) {
      return NULL;
    }
    if (count($data['styles']) > self::MAX_STYLES || count($data['icons']) > self::MAX_ICONS) {
      return NULL;
    }
    foreach ($data['styles'] as $s) {
      if (!is_string($s) || !Icon::isValidStyle($s)) {
        return NULL;
      }
    }
    foreach ($data['icons'] as $i) {
      if (!is_string($i) || !Icon::isValidName($i)) {
        return NULL;
      }
    }
    $clean = static::clean($data['styles'], $data['icons']);
    $clean['updated'] = is_int($data['updated'] ?? NULL) && $data['updated'] >= 0 ? $data['updated'] : 0;
    return $clean;
  }

  /**
   * The public feed body (www only; NULL elsewhere).
   */
  public function feed(): ?array {
    if (!$this->isSource()) {
      return NULL;
    }
    $list = $this->current();
    return [
      'format' => self::FORMAT,
      'source' => $this->ownHost(),
      'updated' => (int) ($list['updated'] ?? 0),
      'styles' => array_values($list['styles']),
      'icons' => array_values($list['icons']),
    ];
  }

  /**
   * Last read of www's feed: [checked, ok, message, url].
   */
  public function status(): array {
    $defaults = ['checked' => 0, 'ok' => NULL, 'message' => '', 'url' => ''];
    return (array) $this->state->get(self::STATE_STATUS, []) + $defaults;
  }

  /**
   * Reads www's feed when the copy is older than cache_ttl.
   */
  public function refreshIfStale(): void {
    $ttl = max(60, (int) ($this->configFactory->get('meck_fontawesome.settings')->get('cache_ttl') ?? 600));
    if ($this->time->getCurrentTime() - (int) $this->status()['checked'] >= $ttl) {
      $this->refresh();
    }
  }

  /**
   * Reads www's feed now. Any failure keeps the last good list.
   *
   * @return bool
   *   TRUE when a good list was read (changed or not).
   */
  public function refresh(): bool {
    if ($this->isSource()) {
      return FALSE;
    }
    $url = $this->feedUrl();
    $ok = FALSE;
    $message = '';
    try {
      $scheme = parse_url($url, PHP_URL_SCHEME);
      if (static::hostOf($url) === '' || ($scheme !== 'https' && !($scheme === 'http' && Settings::get('meck_fontawesome_allow_http', FALSE)))) {
        throw new \RuntimeException('the www address must start with https://');
      }
      $response = $this->httpClient->request('GET', $url, [
        'timeout' => 5,
        'connect_timeout' => 3,
        'allow_redirects' => FALSE,
        'http_errors' => FALSE,
        'headers' => ['Accept' => 'application/json'],
      ]);
      $code = $response->getStatusCode();
      if ($code !== 200) {
        throw new \RuntimeException('www answered HTTP ' . $code);
      }
      if (!str_contains(strtolower($response->getHeaderLine('Content-Type')), 'json')) {
        throw new \RuntimeException('www did not answer with JSON');
      }
      $body = (string) $response->getBody()->read(self::MAX_BYTES + 1);
      if (strlen($body) > self::MAX_BYTES) {
        throw new \RuntimeException('the list is larger than 1 MB');
      }
      $list = static::validateFeed(json_decode($body, TRUE, 8));
      if ($list === NULL) {
        throw new \RuntimeException('the list was not in the expected format');
      }
      $old = $this->state->get(self::STATE_REMOTE);
      $new = $list + ['fetched' => $this->time->getCurrentTime()];
      $this->state->set(self::STATE_REMOTE, $new);
      if (!is_array($old) || $old['styles'] !== $new['styles'] || $old['icons'] !== $new['icons']) {
        $this->invalidator->invalidateTags([self::CACHE_TAG]);
      }
      $ok = TRUE;
      $message = (string) count($list['icons']) . ' icons, ' . count($list['styles']) . ' styles';
    }
    catch (\Throwable $e) {
      $message = $e->getMessage();
      $this->loggerFactory->get('meck_fontawesome')->warning('Could not read the allowed icon list from www (@url): @m. The last good list is kept.', [
        '@url' => $url,
        '@m' => $message,
      ]);
    }
    $this->state->set(self::STATE_STATUS, [
      'checked' => $this->time->getCurrentTime(),
      'ok' => $ok,
      'message' => $message,
      'url' => $url,
    ]);
    return $ok;
  }

}
