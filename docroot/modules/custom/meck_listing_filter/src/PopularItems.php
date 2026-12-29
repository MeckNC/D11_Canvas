<?php

declare(strict_types=1);

namespace Drupal\meck_listing_filter;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Popular items (Popular Parks, Popular Historic Properties…).
 *
 * Ranked by page views from Google Analytics, using the GA4 property and
 * key already saved for the Hero search (meck_hero_search). Read once a
 * day by cron, never per visit. Editors can always show (pin) or never show
 * (hide) items in Appearance > Meck Listing Filter. Without analytics, the
 * pinned items show.
 */
class PopularItems {

  public const COLLECTION = 'meck_listing_filter.popular';

  /**
   * Seconds between reads from Google Analytics.
   */
  public const INTERVAL = 86400;

  /**
   * Most pages read from a report (1.9.0). Every listed page is ranked, so
   * a block kept to one small site still has a Popular list.
   */
  public const MAX_PAGES = 10000;

  /**
   * Look-back periods a component can pick (1.3.0), in days.
   */
  public const DAY_CHOICES = [7, 30, 90];

  /**
   * Listing => the content type the dataLayer reports for its pages (1.3.0).
   *
   * meck_datalayer pushes contentType (the node bundle) on every node page;
   * GA4 has it as customEvent:contentType. Ranking asks only for pages of
   * that type, then matches them to the listing.
   */
  public const CONTENT_TYPES = [
    'parks' => 'meck_park',
    'historic_properties' => 'meck_historic_property',
    // 1.5.1 (Mike, Dec. 8): D11 service pages (data layer meck_service).
    'services' => 'meck_service',
    // 1.6.0 (Mike, Dec. 9): only services, parks and historic properties
    // are ranked; no other content type is looked at.
  ];

  /**
   * 1.6.0: how page views are matched to a listing's items (setting
   * popular_match). 'type': GA4 pages reported with the listing's content
   * type (dataLayer contentType). 'address': page views on the live sites'
   * addresses (a Stage site counts as its live site, LiveHosts), matched by
   * path to the listing's own items, so only that content type counts.
   */
  public const MATCH_TYPE = 'type';

  public const MATCH_ADDRESS = 'address';

  /**
   * The site's matching choice (MATCH_TYPE unless set to address).
   */
  public function matchMode(): string {
    $mode = (string) $this->configFactory->get('meck_listing_filter.settings')->get('popular_match');
    return $mode === self::MATCH_ADDRESS ? self::MATCH_ADDRESS : self::MATCH_TYPE;
  }

  public function __construct(
    protected SourceManager $sources,
    protected Snapshot $snapshot,
    protected KeyValueFactoryInterface $keyValueFactory,
    protected ConfigFactoryInterface $configFactory,
    protected TimeInterface $time,
    protected CacheTagsInvalidatorInterface $invalidator,
    protected LoggerChannelFactoryInterface $loggerFactory,
    protected ContainerInterface $container,
  ) {}

  /**
   * A source's popular settings: count, days, pins, hides.
   *
   * @return array{count: int, days: int, pins: string[], hides: string[]}
   *   The settings; pins and hides are page addresses.
   */
  public function settings(string $source): array {
    $all = (array) $this->configFactory->get('meck_listing_filter.settings')->get('popular');
    $own = (array) ($all[$source] ?? []);
    return [
      'count' => min(24, max(1, (int) ($own['count'] ?? 9))),
      'days' => min(365, max(7, (int) ($own['days'] ?? 30))),
      'pins' => array_values(array_filter(array_map('strval', (array) ($own['pins'] ?? [])))),
      'hides' => array_values(array_filter(array_map('strval', (array) ($own['hides'] ?? [])))),
    ];
  }

  /**
   * The popular items to show: pins first, then most viewed.
   *
   * @param string[]|null $sites
   *   1.9.0: only items on these sites (Sites); NULL for every site.
   *
   * @return array[]
   *   Snapshot items.
   */
  public function items(string $source, ?int $count = NULL, ?int $days = NULL, ?array $sites = NULL): array {
    $settings = $this->settings($source);
    if ($count !== NULL) {
      $settings['count'] = min(24, max(1, $count));
    }
    $by_id = [];
    $by_path = [];
    $same = [];
    foreach (Sites::filter($this->snapshot->peek($source), $sites) as $item) {
      $id = static::key((string) ($item['url'] ?? ''));
      $by_id[$id] = $item;
      // The same item's addresses on other sites count as this item.
      foreach (Sites::urls($item) as $url) {
        $same[static::key($url)] ??= $id;
      }
      $by_path[(string) parse_url($id, PHP_URL_PATH)] ??= $id;
    }
    // Editors may type a full address or just the path (/parks/latta-park).
    $resolve = static function (string $url) use ($by_path, $same): string {
      $key = static::key($url);
      return str_starts_with($key, '/') ? ($by_path[$key] ?? $key) : ($same[$key] ?? $key);
    };
    $hides = array_flip(array_map($resolve, $settings['hides']));
    // 1.3.0: a component's own look-back period, else the site setting;
    // the 1.2 ranking (stored under the listing id) until the first re-rank.
    $ranked = (array) ($this->store()->get(self::rankKey($source, $days ?? $settings['days']))['ranked'] ?? $this->store()->get($source)['ranked'] ?? []);
    $out = [];
    foreach ([...array_map($resolve, $settings['pins']), ...array_map($resolve, array_map('strval', $ranked))] as $id) {
      if (!isset($by_id[$id]) || isset($out[$id]) || isset($hides[$id])) {
        continue;
      }
      $out[$id] = $by_id[$id];
      if (count($out) >= $settings['count']) {
        break;
      }
    }
    return array_values($out);
  }

  /**
   * Page-view rank of a listing's items, for the "Most visited" sort (1.5.0).
   *
   * @return array<string, int>
   *   Item address (key()) => place, 0 for the most visited. Empty until
   *   Google Analytics has ranked the listing.
   */
  public function rank(string $source, ?int $days = NULL): array {
    $days ??= $this->settings($source)['days'];
    $ranked = (array) ($this->store()->get(self::rankKey($source, $days))['ranked'] ?? $this->store()->get($source)['ranked'] ?? []);
    return array_flip(array_values(array_map('strval', $ranked)));
  }

  /**
   * When each source was last ranked: [checked, ok, message].
   */
  public function status(string $source, ?int $days = NULL): array {
    $saved = (array) ($this->store()->get(self::rankKey($source, $days ?? $this->settings($source)['days'])) ?? $this->store()->get($source));
    return [
      'checked' => (int) ($saved['checked'] ?? 0),
      'ok' => (bool) ($saved['ok'] ?? FALSE),
      'message' => (string) ($saved['message'] ?? ''),
    ];
  }

  /**
   * Re-ranks every source whose ranking is a day old (cron).
   */
  public function refreshDue(): void {
    foreach (array_keys($this->sources->all()) as $id) {
      // 1.6.0: only services, parks and historic properties are ranked.
      if (!isset(self::CONTENT_TYPES[$id])) {
        continue;
      }
      $periods = array_unique([$this->settings($id)['days'], ...self::DAY_CHOICES]);
      foreach ($periods as $days) {
        if ($this->time->getCurrentTime() - $this->status($id, $days)['checked'] >= self::INTERVAL) {
          $this->refresh($id, $days);
        }
      }
    }
  }

  /**
   * Re-ranks one source from Google Analytics page views.
   *
   * @return bool
   *   TRUE when a ranking was saved.
   */
  public function refresh(string $source, ?int $days = NULL): bool {
    $now = $this->time->getCurrentTime();
    $days ??= $this->settings($source)['days'];
    $store_key = self::rankKey($source, $days);
    $saved = (array) $this->store()->get($store_key);
    try {
      if (!$this->container->has('meck_hero_search.ga4_client')) {
        throw new \RuntimeException('Google Analytics is not set up (Meck Hero Search is off)');
      }
      $key = $this->container->get('meck_hero_search.ga4_credentials')->get();
      if (!$key) {
        throw new \RuntimeException('no Google Analytics key is saved (Configuration > Meck Components > Keys and settings)');
      }
      $property = (string) $this->container->get('meck_hero_search.ga4_settings')->propertyId();
      // 1.6.0: only listings of services, parks or historic properties.
      $type = self::CONTENT_TYPES[$source] ?? '';
      if ($type === '') {
        throw new \RuntimeException('Most visited ranks only services, parks and historic properties');
      }
      $items = $this->snapshot->peek($source);
      $hosts = [];
      $wanted = [];
      foreach ($items as $item) {
        foreach (Sites::urls($item) as $url) {
          $wanted[static::key($url)] = TRUE;
          $host = strtolower((string) parse_url($url, PHP_URL_HOST));
          if ($host !== '') {
            $hosts[$host] = $host;
          }
        }
      }
      if (!$hosts) {
        throw new \RuntimeException('the listing has no items with full addresses yet');
      }
      $ranked = [];
      $client = $this->container->get('meck_hero_search.ga4_client');
      // 1.9.0: every site in the listing (was the first 20).
      $hosts = array_values($hosts);
      // 1.6.0: by address, a Stage site's views are its live site's views.
      $back = [];
      if ($this->matchMode() === self::MATCH_ADDRESS) {
        $live = [];
        foreach ($hosts as $host) {
          $to = LiveHosts::live($host);
          if ($to !== NULL) {
            $live[$to] = $to;
            $back[$to] = $host;
          }
        }
        if (!$live) {
          throw new \RuntimeException('none of the listing\'s sites has a live address');
        }
        $rows = $client->topPages($key, $property, $days, array_values($live), self::MAX_PAGES);
        $typed = ' (' . $type . ' pages, by live address)';
      }
      else {
        // 1.3.3: ranked only from pages of the listing's content type
        // (dataLayer contentType); no fallback to other pages.
        $rows = $client->topPagesOfType($key, $property, $days, $hosts, $type, self::MAX_PAGES);
        $typed = ' (' . $type . ' pages)';
      }
      foreach ($rows as $row) {
        $host = strtolower((string) $row['host']);
        $id = static::key('https://' . ($back[$host] ?? $host) . $row['path']);
        if (isset($wanted[$id]) && !isset($ranked[$id])) {
          $ranked[$id] = $id;
        }
      }
      $ranked = array_values($ranked);
      $this->store()->set($store_key, [
        'ranked' => $ranked,
        'checked' => $now,
        'ok' => TRUE,
        'message' => count($ranked) . ' ranked' . $typed,
      ]);
      if (($saved['ranked'] ?? NULL) !== $ranked) {
        $this->invalidator->invalidateTags([Snapshot::cacheTag($source)]);
      }
      return TRUE;
    }
    catch (\Throwable $e) {
      $this->store()->set($store_key, [
        'ranked' => (array) ($saved['ranked'] ?? []),
        'checked' => $now,
        'ok' => FALSE,
        'message' => $e->getMessage(),
      ]);
      $this->loggerFactory->get('meck_listing_filter')->notice('Popular @s not re-ranked: @m. The last ranking is kept.', [
        '@s' => $source,
        '@m' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Where a listing's ranking for a look-back period is kept.
   */
  public static function rankKey(string $source, int $days): string {
    return $source . '@' . $days;
  }

  /**
   * An address as compared: https, lower case, no trailing slash or query.
   */
  public static function key(string $url): string {
    $url = strtolower(trim($url));
    $url = (string) preg_replace('~^http://~', 'https://', $url);
    $url = (string) strtok($url, '?#');
    return rtrim($url, '/');
  }

  /**
   * The key/value store.
   */
  protected function store() {
    return $this->keyValueFactory->get(self::COLLECTION);
  }

}
