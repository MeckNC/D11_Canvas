<?php

declare(strict_types=1);

namespace Drupal\meck_listing_filter;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The County's most visited pages, of every kind (2.0.0; Mike, Dec. 2026).
 *
 * Google Analytics page views, read once a day by cron, only for the periods
 * a Popular pages block on this site uses. When Analytics can't be read, the
 * last good list stays. Visitors never cause a request to Google.
 */
class PopularPages {

  public const COLLECTION = 'meck_listing_filter.popular_pages';

  public const CACHE_TAG = 'meck_listing_filter:popular_pages';

  /**
   * Look-back periods offered, in days.
   */
  public const DAY_CHOICES = [7, 30, 90, 365];

  /**
   * Seconds between readings, and how long an unused period is kept up.
   */
  public const INTERVAL = 86400;

  public const USED_FOR = 2592000;

  /**
   * Most rows read from Analytics, and pages kept for each site.
   */
  public const MAX_ROWS = 25000;

  public const PER_SITE = 60;

  /**
   * Titles of error pages.
   */
  public const ERRORS = 'page not found|access denied|page can.t be found|page cannot be found|^40[34]\b|maintenance';

  /**
   * Not content: search, sign-in, category and editing pages, files.
   */
  public const NOT_CONTENT = '~^/(?:taxonomy|search|user|users|admin|batch|system|sites|media|canvas|layout_builder|filter|entity_reference_autocomplete|core|modules|themes|cdn-cgi)(?:/|$)|^/node/add|^/node/\d+/|^/node$|/(?:edit|layout|delete|revisions|latest)$|\.(?:pdf|docx?|xlsx?|pptx?|jpe?g|png|php)$~i';

  public function __construct(
    protected KeyValueFactoryInterface $keyValueFactory,
    protected ConfigFactoryInterface $configFactory,
    protected TimeInterface $time,
    protected CacheTagsInvalidatorInterface $invalidator,
    protected LoggerChannelFactoryInterface $loggerFactory,
    protected PathValidatorInterface $pathValidator,
    protected ContainerInterface $container,
  ) {}

  /**
   * The most visited pages.
   *
   * @param string[]|null $sites
   *   Site addresses; NULL for every County site.
   * @param string[] $own
   *   This site's addresses (Sites::current()).
   * @param string[] $hides
   *   Pages to leave out: paths on this site or full addresses.
   * @param int[] $pinned
   *   Content IDs already shown, left out here.
   *
   * @return array[]
   *   Each: title, url, site ('' on this site), tags.
   */
  public function items(int $count, int $days, ?array $sites, array $own, array $hides = [], array $pinned = []): array {
    $this->used($days);
    $hidden = [];
    foreach ($hides as $hide) {
      $hide = trim($hide);
      $hidden[PopularItems::key(str_starts_with($hide, '/') ? 'https://' . ($own[0] ?? '') . $hide : $hide)] = TRUE;
    }
    $out = [];
    $seen = array_fill_keys(array_map(static fn(int $nid): string => 'node:' . $nid, $pinned), TRUE);
    foreach ((array) ($this->store()->get((string) $days)['pages'] ?? []) as $page) {
      $here = in_array($page['host'], $own, TRUE);
      if ($sites !== NULL && !in_array($page['host'], $sites, TRUE)) {
        continue;
      }
      $url = 'https://' . $page['host'] . $page['path'];
      if (isset($hidden[PopularItems::key($url)]) || ($here && isset($hidden[PopularItems::key('https://' . ($own[0] ?? '') . $page['path'])]))) {
        continue;
      }
      $item = $here
        ? $this->ownPage($page)
        : ['title' => $page['title'], 'url' => $url, 'site' => $page['host'], 'tags' => [], 'id' => $page['host'] . '|' . mb_strtolower($page['title'])];
      if (!$item || isset($seen[$item['id']])) {
        continue;
      }
      $seen[$item['id']] = TRUE;
      $out[] = $item;
      if (count($out) >= $count) {
        break;
      }
    }
    return $out;
  }

  /**
   * A page of this site, with its title now; NULL when visitors can't open it.
   */
  protected function ownPage(array $page): ?array {
    try {
      $url = $this->pathValidator->getUrlIfValidWithoutAccessCheck($page['path']);
      if (!$url || !$url->isRouted()) {
        return NULL;
      }
      if (str_starts_with($url->getRouteName(), 'entity.taxonomy_term.')) {
        return NULL;
      }
      $visitor = new AnonymousUserSession();
      if ($url->getRouteName() === 'entity.node.canonical') {
        $node = $this->container->get('entity_type.manager')->getStorage('node')->load($url->getRouteParameters()['node'] ?? 0);
        return $node instanceof NodeInterface ? self::nodeItem($node) : NULL;
      }
      return $url->access($visitor)
        ? ['title' => $page['title'], 'url' => $page['path'], 'site' => '', 'tags' => [], 'id' => 'path:' . $page['path']]
        : NULL;
    }
    catch (\Throwable) {
      return NULL;
    }
  }

  /**
   * A list item for content on this site; NULL when visitors can't open it.
   */
  public static function nodeItem(NodeInterface $node): ?array {
    if (!$node->isPublished() || !$node->access('view', new AnonymousUserSession())) {
      return NULL;
    }
    return [
      'title' => (string) $node->label(),
      'url' => $node->toUrl()->toString(),
      'site' => '',
      'tags' => $node->getCacheTags(),
      'id' => 'node:' . $node->id(),
    ];
  }

  /**
   * The sites in the saved lists.
   *
   * @return string[]
   *   Site addresses.
   */
  public function sites(): array {
    $sites = [];
    foreach (self::DAY_CHOICES as $days) {
      foreach ((array) ($this->store()->get((string) $days)['pages'] ?? []) as $page) {
        $sites[$page['host']] = $page['host'];
      }
    }
    return array_values($sites);
  }

  /**
   * When a period was last read: checked, ok, message.
   */
  public function status(int $days): array {
    $saved = (array) $this->store()->get((string) $days);
    return ['checked' => (int) ($saved['checked'] ?? 0), 'ok' => (bool) ($saved['ok'] ?? FALSE), 'message' => (string) ($saved['message'] ?? '')];
  }

  /**
   * Notes that a block uses a period, so cron keeps it up.
   */
  public function used(int $days): void {
    $now = $this->time->getCurrentTime();
    if ($now - (int) $this->store()->get('used:' . $days, 0) > self::INTERVAL) {
      $this->store()->set('used:' . $days, $now);
    }
  }

  /**
   * Reads every used period that is a day old (cron).
   */
  public function refreshDue(): void {
    $now = $this->time->getCurrentTime();
    foreach (self::DAY_CHOICES as $days) {
      if ($now - (int) $this->store()->get('used:' . $days, 0) < self::USED_FOR && $now - $this->status($days)['checked'] >= self::INTERVAL) {
        $this->refresh($days);
      }
    }
  }

  /**
   * Reads one period from Google Analytics.
   */
  public function refresh(int $days): bool {
    $now = $this->time->getCurrentTime();
    $saved = (array) $this->store()->get((string) $days);
    try {
      if (!$this->container->has('meck_hero_search.ga4_client')) {
        throw new \RuntimeException('Google Analytics is not set up (Meck Hero Search is off)');
      }
      $key = $this->container->get('meck_hero_search.ga4_credentials')->get();
      if (!$key) {
        throw new \RuntimeException('no Google Analytics key is saved (Configuration > Meck Components > Keys and settings)');
      }
      $property = (string) $this->container->get('meck_hero_search.ga4_settings')->propertyId();
      $client = $this->container->get('meck_hero_search.ga4_client');
      $pages = self::rank(
        $client->report($key, $property, self::body($days)),
        $client->report($key, $property, self::goneBody()),
        $this->skipPaths(),
        $this->prefixes(),
      );
      if (!$pages) {
        throw new \RuntimeException('Google Analytics has no page views for these days');
      }
      $this->store()->set((string) $days, ['pages' => $pages, 'checked' => $now, 'ok' => TRUE, 'message' => count($pages) . ' pages']);
      if (($saved['pages'] ?? NULL) !== $pages) {
        $this->invalidator->invalidateTags([self::CACHE_TAG]);
      }
      return TRUE;
    }
    catch (\Throwable $e) {
      $this->store()->set((string) $days, ['pages' => (array) ($saved['pages'] ?? []), 'checked' => $now, 'ok' => FALSE, 'message' => $e->getMessage()]);
      $this->loggerFactory->get('meck_listing_filter')->notice('Popular pages not updated: @m. The last list is kept.', ['@m' => $e->getMessage()]);
      return FALSE;
    }
  }

  /**
   * Page views by site, path and title, most first.
   */
  public static function body(int $days): array {
    return [
      'dateRanges' => [['startDate' => $days . 'daysAgo', 'endDate' => 'yesterday']],
      'dimensions' => [['name' => 'hostName'], ['name' => 'pagePath'], ['name' => 'pageTitle']],
      'metrics' => [['name' => 'screenPageViews']],
      'dimensionFilter' => self::countyFilter(),
      'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => TRUE]],
      'limit' => (string) self::MAX_ROWS,
    ];
  }

  /**
   * Addresses that lately showed an error page: removed or unpublished.
   */
  public static function goneBody(): array {
    return [
      'dateRanges' => [['startDate' => '3daysAgo', 'endDate' => 'today']],
      'dimensions' => [['name' => 'hostName'], ['name' => 'pagePath']],
      'metrics' => [['name' => 'screenPageViews']],
      'dimensionFilter' => ['andGroup' => ['expressions' => [
        self::countyFilter(),
        ['filter' => ['fieldName' => 'pageTitle', 'stringFilter' => ['matchType' => 'PARTIAL_REGEXP', 'value' => 'not found|access denied', 'caseSensitive' => FALSE]]],
      ]]],
      'limit' => (string) self::MAX_ROWS,
    ];
  }

  /**
   * Only County addresses.
   */
  protected static function countyFilter(): array {
    return ['filter' => ['fieldName' => 'hostName', 'stringFilter' => ['matchType' => 'ENDS_WITH', 'value' => 'mecknc.gov', 'caseSensitive' => FALSE]]];
  }

  /**
   * The pages worth listing, most visited first.
   *
   * @param array[] $rows
   *   Report rows: dimensions host, path, title; metrics views.
   * @param array[] $gone
   *   Report rows of error pages: dimensions host, path.
   * @param string[] $skip
   *   Paths to leave out on every site (home and search pages).
   * @param string[] $prefixes
   *   Language prefixes; translated pages are left out.
   *
   * @return array[]
   *   Each: host, path, title.
   */
  public static function rank(array $rows, array $gone, array $skip = [], array $prefixes = []): array {
    $removed = [];
    foreach ($gone as $row) {
      $removed[self::host($row['dimensions'][0] ?? '') . mb_strtolower(self::path($row['dimensions'][1] ?? ''))] = TRUE;
    }
    $pages = [];
    foreach ($rows as $row) {
      $host = self::host($row['dimensions'][0] ?? '');
      $path = self::path($row['dimensions'][1] ?? '');
      $title = self::title($row['dimensions'][2] ?? '');
      if ($host === '' || $path === '/' || in_array(mb_strtolower($path), $skip, TRUE) || isset($removed[$host . mb_strtolower($path)])
        || preg_match(self::NOT_CONTENT, $path)
        || ($prefixes && in_array(strtolower(explode('/', $path)[1] ?? ''), $prefixes, TRUE))
        || $title === '' || preg_match('/' . self::ERRORS . '/iu', $title)) {
        continue;
      }
      // /About and /about are one page; the address used most is kept.
      $id = $host . mb_strtolower($path);
      $views = (int) ($row['metrics'][0] ?? 0);
      $pages[$id] ??= ['host' => $host, 'path' => $path, 'titles' => [], 'views' => 0];
      $pages[$id]['views'] += $views;
      // A browser's own translation changes the title: the usual one wins.
      $pages[$id]['titles'][$title] = ($pages[$id]['titles'][$title] ?? 0) + $views;
    }
    uasort($pages, static fn(array $a, array $b): int => $b['views'] <=> $a['views']);
    $out = [];
    $per_site = [];
    foreach ($pages as $page) {
      if (($per_site[$page['host']] = ($per_site[$page['host']] ?? 0) + 1) > self::PER_SITE) {
        continue;
      }
      arsort($page['titles']);
      $out[] = ['host' => $page['host'], 'path' => $page['path'], 'title' => (string) array_key_first($page['titles'])];
    }
    return $out;
  }

  /**
   * A live County address, or '' (Stage and Dev addresses).
   */
  protected static function host(string $host): string {
    $host = Sites::key('https://' . $host);
    return preg_match('/(?:^|[.-])(?:stage|staging|test|dev|qa|ode\d*)(?:[.-]|$)/', $host) || !str_ends_with($host, '.mecknc.gov') ? '' : $host;
  }

  /**
   * A path without its query or last slash.
   */
  protected static function path(string $path): string {
    return '/' . trim((string) preg_replace('/[?#].*$/', '', $path), '/');
  }

  /**
   * A page title without the site name at its end.
   */
  public static function title(string $title): string {
    $title = trim((string) preg_replace('/\s+/u', ' ', $title));
    if ($title === '(not set)') {
      return '';
    }
    $short = trim((string) preg_replace('/\s+\|\s+[^|]*$/u', '', $title));
    return $short !== '' ? $short : $title;
  }

  /**
   * Home and search pages.
   */
  protected function skipPaths(): array {
    $search = (string) $this->configFactory->get('meck_listing_filter.settings')->get('site_search.path');
    $front = (string) $this->configFactory->get('system.site')->get('page.front');
    return array_values(array_filter(array_map('mb_strtolower', ['/home', '/homepage', $search, $front])));
  }

  /**
   * Language prefixes in page addresses (es, vi...).
   */
  protected function prefixes(): array {
    return array_values(array_filter(array_map('strval', (array) $this->configFactory->get('language.negotiation')->get('url.prefixes'))));
  }

  /**
   * The key/value store.
   */
  protected function store() {
    return $this->keyValueFactory->get(self::COLLECTION);
  }

}
