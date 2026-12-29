<?php

declare(strict_types=1);

namespace Drupal\meck_services_cards;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Unicode;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\TypedData\ComplexDataInterface;
use Drupal\meck_listings_date\ListingSearch;
use Drupal\meck_news_listing\CardImage;
use Drupal\views\ResultRow;
use Drupal\views\Views;

/**
 * Service data for the Meck Services Cards block.
 *
 * Runs views.view.services_listing (the services listing search on the
 * Search API index "content": type service, published) on its Ungrouped
 * display (block_2, sorted by title) with its contextual filters: Age group,
 * Program type, Facility and Service type UUIDs, then the site hash. The
 * site hash filter is this site, or every county site when Services listing
 * is set to all sites (meck_search listing settings).
 *
 * Every field the old "Services listing" block (and the meck themes'
 * services listing) showed, all read from the index so services from other
 * county sites have them too:
 * - title, url, summary (Summary, as plain text);
 * - image: the service's Image. A service on this site uses its media (with
 *   its alt text); a service from another site uses the indexed image URL
 *   (decorative, as the title names the card);
 * - facilities: each referenced Facility's title and absolute URL, for the
 *   "This service is available at:" links;
 * - department: the Department term's name, URL (Department URL),
 *   description (processed) and image, for the department headings.
 *   Departments are matched by name, because term IDs differ between sites.
 */
class ServiceSource {

  public const VIEW = 'services_listing';
  public const DISPLAY = 'block_2';

  /**
   * Longest summary shown on a "short" card, in characters.
   */
  public const SUMMARY_LENGTH = 220;

  /**
   * Tags allowed in a department description (from the term's text format).
   */
  public const DESCRIPTION_TAGS = ['a', 'em', 'strong', 'b', 'i', 'p', 'br', 'ul', 'ol', 'li'];

  /**
   * Index fields read from each row: card key => [row properties, field id].
   */
  public const FIELDS = [
    'title' => [['entity:node/title'], 'title'],
    'url' => [['search_api_url|url', 'search_api_url'], 'url'],
    'summary' => [['entity:node/field_summary'], 'field_summary'],
    'image_url' => [['entity:node/field_image:entity:name'], 'field_image_url_name'],
    'image_style_url' => [['entity:node/field_image:entity:field_acquiadam_asset_image:entity:uri:url'], 'node__image_style__node_fid__277x177'],
    'department' => [['entity:node/field_department:entity:name'], 'department_name'],
    'department_url' => [['entity:node/field_department:entity:field_department_url'], 'field_department_url'],
    'department_description' => [['entity:node/field_department:entity:description:processed'], 'processed'],
    'department_image_url' => [['entity:node/field_department:entity:field_image:entity:name'], 'field_department_image_url_name'],
    'department_image_style_url' => [['entity:node/field_department:entity:field_image:entity:field_acquiadam_asset_image:entity:uri:url'], 'department__image_style__department_fid__1048x360'],
  ];

  /**
   * Multi-value index fields: card key => [row properties, field id].
   */
  public const MULTI_FIELDS = [
    'facility_titles' => [['entity:node/field_service_facility:entity:title'], 'field_service_facility_title'],
    'facility_urls' => [['entity:node/field_service_facility:entity:absolute_url'], 'field_service_facility_absolute_url'],
    // Shared keys and locations (scripts/meck-service-index-fields.php adds
    // these index fields); empty until then.
    'audience_keys' => [['entity:node/field_user_type:entity:field_meck_key'], 'meck_audience_key'],
    'category_keys' => [['entity:node/field_service_type:entity:field_meck_key'], 'meck_category_key'],
    'location_keys' => [['entity:node/field_meck_locations:key'], 'meck_location_key'],
    'location_titles' => [['entity:node/field_meck_locations:title'], 'meck_location_title'],
    // 1.4.2: the current Departments field (UUIDs of the shared department
    // terms). The old single Department field is empty on new content.
    'departments_uuid' => [['entity:node/field_departments:entity:uuid'], 'departments_uuid'],
    // 1.4.2: Service type names (already in the index), for the listing's
    // Category filter until services carry the shared category keys.
    'service_type_names' => [['entity:node/field_service_type:entity:name'], 'field_service_type_name'],
  ];

  /**
   * The Online location's key (Meck Service Locations).
   */
  public const ONLINE = 'online';

  /**
   * 1.7.6: read every county site, whatever Listing settings say.
   */
  protected bool $allSites = FALSE;

  public function __construct(protected CardImage $cardImage) {}

  /**
   * 1.7.6: every service of every county site, with images.
   *
   * A card lists the same service's addresses on other sites in 'also'.
   */
  public function allSitesCards(): array {
    $this->allSites = TRUE;
    try {
      return $this->cards(['all', 'all', 'all', 'all'], 0, TRUE);
    }
    finally {
      $this->allSites = FALSE;
    }
  }

  /**
   * Cards for the given filters.
   *
   * @param string[] $args
   *   Age group, Program type, Facility, Service type ("uuid+uuid" or "all").
   * @param int $limit
   *   Most cards to return; 0 for all.
   * @param bool $images
   *   Whether cards get their image.
   * @param bool $preview
   *   Whether this is a Layout Builder preview.
   * @param string[] $departments
   *   Department names to keep (any case); empty keeps every service.
   * @param bool $full_summary
   *   Whole summaries (as the old Services listing showed) instead of short.
   * @param string[] $locations
   *   1.6.0: Where offered keys to keep (a facility page address or
   *   "online"); empty keeps every service.
   */
  public function cards(array $args, int $limit = 0, bool $images = FALSE, bool $preview = FALSE, array $departments = [], bool $full_summary = FALSE, array $locations = []): array {
    $wanted = array_map(static fn(string $n): string => mb_strtolower(trim($n)), $departments);
    $out = [];
    $seen = [];
    foreach ($this->rows($args, $preview) as $row) {
      $card = $this->rowToCard($row, $images, $full_summary);
      if (!$card) {
        continue;
      }
      if ($wanted && !in_array(mb_strtolower($card['department']['name']), $wanted, TRUE)) {
        continue;
      }
      if ($locations && !array_intersect($card['location_keys'], $locations)) {
        continue;
      }
      // The same service published on two sites shows once.
      $key = mb_strtolower($card['title'] . '|' . $card['summary']);
      if (isset($seen[$key]) || isset($seen[$card['url']])) {
        if ($this->allSites && !isset($seen[$card['url']])) {
          $out[$seen[$key]]['also'][] = $card['url'];
          $seen[$card['url']] = $seen[$key];
        }
        continue;
      }
      $seen[$key] = $seen[$card['url']] = count($out);
      $out[] = $card;
      if ($limit > 0 && count($out) >= $limit) {
        break;
      }
    }
    return $out;
  }

  /**
   * A service page address as compared: https, lower case, no trailing /.
   */
  public static function normUrl(string $url): string {
    return strtolower(rtrim((string) preg_replace('~^http://~i', 'https://', trim($url)), '/'));
  }

  /**
   * Every service in the listing as a card, by normalized page address.
   *
   * For hand-picked cards: a row whose address is a service shows it live.
   *
   * @return array<string, array>
   *   normUrl() => card.
   */
  public function byUrl(bool $images = FALSE, bool $full_summary = FALSE): array {
    static $memo = [];
    $key = (int) $images . (int) $full_summary;
    if (!isset($memo[$key])) {
      $memo[$key] = [];
      foreach ($this->cards(['all', 'all', 'all', 'all'], 0, $images, FALSE, [], $full_summary) as $card) {
        $memo[$key][static::normUrl($card['url'])] ??= $card;
      }
    }
    return $memo[$key];
  }

  /**
   * Every department name with services in the listing, A to Z.
   *
   * For the Department filter and colors: names come from the index, so
   * departments whose terms live on another county site are offered too.
   *
   * @return array<string, string>
   *   Name => name.
   */
  public function departmentNames(): array {
    $cid = 'meck_services_cards:departments';
    $cache = \Drupal::cache();
    if ($hit = $cache->get($cid)) {
      return $hit->data;
    }
    $names = [];
    foreach ($this->rows(['all', 'all', 'all', 'all']) as $row) {
      $name = static::plain((string) static::rowValue($row, ...self::FIELDS['department']));
      if ($name === '') {
        $by_uuid = static::departmentNamesByUuid();
        foreach (static::rowValues($row, ...self::MULTI_FIELDS['departments_uuid']) as $uuid) {
          if (isset($by_uuid[$uuid])) {
            $name = $by_uuid[$uuid];
            break;
          }
        }
      }
      if ($name !== '') {
        $names[$name] = $name;
      }
    }
    uksort($names, 'strnatcasecmp');
    $cache->set($cid, $names, time() + 3600, ['search_api_list:content', 'config:meck_search.listing_settings']);
    return $names;
  }

  /**
   * This site's Department terms, by lower-case name.
   *
   * Each has its color (Department color, a palette ref), URL (Department
   * URL), description (processed) and image URL. Imported from www by
   * scripts/meck-www-departments.php, and used where the index has none, so
   * every department shows the same heading data on every site.
   *
   * @return array<string, array{color: string, url: string, description: string, image: string, tags: string[]}>
   *   The departments.
   */
  public function localDepartments(): array {
    static $cache = NULL;
    if ($cache !== NULL) {
      return $cache;
    }
    $cache = [];
    try {
      $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => DepartmentColorField::VOCABULARY]);
    }
    catch (\Throwable) {
      return $cache;
    }
    foreach ($terms as $term) {
      $color = $term->hasField(DepartmentColorField::FIELD) ? trim((string) $term->get(DepartmentColorField::FIELD)->value) : '';
      $url = '';
      if ($term->hasField('field_department_url') && !$term->get('field_department_url')->isEmpty()) {
        try {
          $url = $term->get('field_department_url')->first()->getUrl()->toString();
        }
        catch (\Throwable) {
          $url = '';
        }
      }
      $description = '';
      if ($term->hasField('description') && !$term->get('description')->isEmpty()) {
        $description = (string) ($term->get('description')->processed ?? '');
      }
      $image = '';
      $tags = $term->getCacheTags();
      if ($term->hasField('field_image') && ($media = $term->get('field_image')->entity)) {
        $data = $this->cardImage->forMedia($media);
        $image = (string) ($data['src'] ?? '');
        $tags = array_merge($tags, $data['tags'] ?? []);
      }
      $cache[mb_strtolower(static::plain((string) $term->label()))] = [
        'color' => preg_match('#^[a-z0-9_]+/[a-z0-9_]+$#', $color) ? $color : '',
        'url' => static::department(['department_url' => $url])['url'],
        'description' => static::department(['department_description' => $description])['description'],
        'image' => static::imageUrl($image),
        'tags' => $tags,
      ];
    }
    return $cache;
  }

  /**
   * 1.4.2: the department of the county site a page is on, or ''.
   *
   * Matches the page's host with the Department URL of the shared
   * department terms; a term whose URL is the site's home wins over one
   * that points into the site (Board of County Commissioners over Clerk to
   * the Board).
   */
  public static function departmentForUrl(string $url): string {
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    return static::departmentSites()[$host] ?? '';
  }

  /**
   * 1.7.6: department names by the web address in the department list.
   *
   * @return array<string, string>
   *   Host => department name.
   */
  public static function departmentSites(): array {
    static $hosts = NULL;
    if ($hosts === NULL) {
      $hosts = [];
      try {
        $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => DepartmentColorField::VOCABULARY, 'status' => 1]);
      }
      catch (\Throwable) {
        $terms = [];
      }
      foreach ($terms as $term) {
        if (!$term->hasField('field_department_url') || $term->get('field_department_url')->isEmpty()) {
          continue;
        }
        $uri = (string) $term->get('field_department_url')->first()->uri;
        $host = strtolower((string) parse_url($uri, PHP_URL_HOST));
        $name = static::plain((string) $term->label());
        if ($host === '' || $name === '') {
          continue;
        }
        $home = trim((string) parse_url($uri, PHP_URL_PATH), '/') === '';
        if (!isset($hosts[$host]) || ($home && !$hosts[$host]['home'])) {
          $hosts[$host] = ['name' => $name, 'home' => $home];
        }
      }
    }
    return array_map(static fn(array $h): string => $h['name'], $hosts);
  }

  /**
   * 1.4.2: published department term names by UUID (this site's copy of
   * County's shared department list).
   *
   * @return array<string, string>
   *   UUID => name.
   */
  public static function departmentNamesByUuid(): array {
    static $names = NULL;
    if ($names !== NULL) {
      return $names;
    }
    $names = [];
    try {
      $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => DepartmentColorField::VOCABULARY, 'status' => 1]);
    }
    catch (\Throwable) {
      return $names;
    }
    foreach ($terms as $term) {
      $name = static::plain((string) $term->label());
      if ($name !== '') {
        $names[$term->uuid()] = $name;
      }
    }
    return $names;
  }

  /**
   * Rows fetched per page from the index.
   *
   * With no pager the search returns only its first 100 rows (A to Z), and
   * Acquia Search refuses very large pages, so the rows are read in pages.
   */
  public const PAGE_SIZE = 200;

  /**
   * Most pages read (PAGE_SIZE x MAX_PAGES services).
   */
  public const MAX_PAGES = 15;

  /**
   * Every result row of the view, read page by page; none when the view is
   * missing or fails.
   *
   * @return \Drupal\views\ResultRow[]
   *   The rows.
   */
  protected function rows(array $args, bool $preview = FALSE): array {
    $rows = [];
    for ($page = 0; $page < self::MAX_PAGES; $page++) {
      $view = Views::getView(self::VIEW);
      // No $view->access() here: the view's access is "none", and its block
      // displays report no access outside a block placement. The old Services
      // listing block ran the view the same way.
      if (!$view || !$view->setDisplay(self::DISPLAY)) {
        return $rows;
      }
      // The display's "none" pager ignores setItemsPerPage(): swap in a
      // "some" pager for this page of rows.
      $view->display_handler->setOption('pager', [
        'type' => 'some',
        'options' => ['items_per_page' => self::PAGE_SIZE, 'offset' => $page * self::PAGE_SIZE],
      ]);
      $view->setArguments(array_values($args));
      $view->block_preview = $preview;
      // Read by the view's site argument (meck_search MeckSiteHash).
      $view->meck_all_sites = $this->allSites;
      try {
        // 1.4.4 (Mike, Dec. 7, 2026): the view asks the index only for the
        // fields it shows, so audience, category, location and the other
        // card fields came back empty. Ask for every field cards read.
        $view->build();
        if (isset($view->query) && method_exists($view->query, 'getSearchApiQuery') && ($query = $view->query->getSearchApiQuery())) {
          $wanted = array_map(static fn(array $f): string => $f[1], self::FIELDS + self::MULTI_FIELDS);
          $query->setOption('search_api_retrieved_field_values', array_values(array_unique(array_merge((array) $query->getOption('search_api_retrieved_field_values', []), $wanted))));
        }
        $view->execute();
      }
      catch (\Throwable $e) {
        \Drupal::logger('meck_services_cards')->warning('Services listing view failed: @m', ['@m' => $e->getMessage()]);
        ListingSearch::clearServerError();
        return $rows;
      }
      // The search server is down (or the IDE has none): log only.
      ListingSearch::clearServerError();
      array_push($rows, ...array_values($view->result));
      if (count($view->result) < self::PAGE_SIZE) {
        break;
      }
    }
    return $rows;
  }

  /**
   * Card data from one view row.
   */
  public function rowToCard(ResultRow $row, bool $images = FALSE, bool $full_summary = FALSE): ?array {
    $raw = [];
    foreach (self::FIELDS as $key => [$props, $field_id]) {
      $raw[$key] = static::rowValue($row, $props, $field_id);
    }
    foreach (self::MULTI_FIELDS as $key => [$props, $field_id]) {
      $raw[$key] = static::rowValues($row, $props, $field_id);
    }
    // 1.4.2: no name from the old Department field: the first of the
    // service's Departments, named from this site's copy of the shared
    // department terms (County's, matched by UUID on every site).
    if (static::plain((string) ($raw['department'] ?? '')) === '') {
      $names = static::departmentNamesByUuid();
      foreach ((array) ($raw['departments_uuid'] ?? []) as $uuid) {
        if (isset($names[$uuid])) {
          $raw['department'] = $names[$uuid];
          $local = $this->localDepartments()[mb_strtolower($names[$uuid])] ?? NULL;
          if ($local) {
            $raw['department_url'] ??= $local['url'];
            $raw['department_description'] ??= $local['description'];
          }
          break;
        }
      }
    }
    // Still none: the department whose site the service is on (Department
    // URL of the shared department terms; Mike, Dec. 7, 2026).
    if (static::plain((string) ($raw['department'] ?? '')) === '') {
      $raw['department'] = static::departmentForUrl((string) ($raw['url'] ?? ''));
    }
    $raw['image'] = NULL;
    if ($images && ($node = static::rowEntity($row))) {
      $raw['image'] = $this->cardImage->forNode($node);
    }
    return static::card($raw, $images, $full_summary);
  }

  /**
   * Card data from raw values, or NULL without a title or link.
   */
  public static function card(array $raw, bool $images = TRUE, bool $full_summary = FALSE): ?array {
    $title = static::plain((string) ($raw['title'] ?? ''));
    $url = trim((string) ($raw['url'] ?? ''));
    if ($title === '' || $url === '') {
      return NULL;
    }
    $summary = static::plain((string) ($raw['summary'] ?? ''));
    $image = $raw['image'] ?? NULL;
    if (is_array($image) && !empty($image['src'])) {
      $image = [
        'src' => (string) $image['src'],
        'alt' => (string) ($image['alt'] ?? ''),
        'width' => $image['width'] ?? NULL,
        'height' => $image['height'] ?? NULL,
      ] + (empty($image['srcset']) ? [] : ['srcset' => (string) $image['srcset']]);
    }
    elseif ($images && ($src = static::imageUrl($raw['image_style_url'] ?? NULL, $raw['image_url'] ?? NULL))) {
      // A service from another county site: its indexed image, decorative.
      $image = ['src' => $src, 'alt' => '', 'width' => NULL, 'height' => NULL];
    }
    else {
      $image = NULL;
    }
    return [
      'title' => $title,
      'url' => $url,
      'summary' => $full_summary ? $summary : Unicode::truncate($summary, self::SUMMARY_LENGTH, TRUE, TRUE),
      'image' => $images ? $image : NULL,
      'facilities' => static::locationFacilities($raw),
      'online' => in_array(self::ONLINE, static::keys((array) ($raw['location_keys'] ?? [])), TRUE),
      'location_keys' => static::locationKeys((array) ($raw['location_keys'] ?? [])),
      'audience_keys' => static::keys((array) ($raw['audience_keys'] ?? [])),
      'category_keys' => static::keys((array) ($raw['category_keys'] ?? [])),
      'service_types' => array_values(array_unique(array_filter(array_map(static fn($n): string => static::plain((string) $n), (array) ($raw['service_type_names'] ?? []))))),
      'department' => static::department($raw),
      'cache_tags' => is_array($raw['image'] ?? NULL) ? array_values($raw['image']['tags'] ?? []) : [],
    ];
  }

  /**
   * Department data from raw values: name, url, description and image.
   */
  public static function department(array $raw): array {
    $url = trim((string) ($raw['department_url'] ?? ''));
    if ($url !== '' && !preg_match('#^(https?://|/)#i', $url)) {
      $url = '';
    }
    $description = trim(Xss::filter((string) ($raw['department_description'] ?? ''), self::DESCRIPTION_TAGS));
    if (static::plain($description) === '') {
      $description = '';
    }
    $image = static::imageUrl($raw['department_image_style_url'] ?? NULL, $raw['department_image_url'] ?? NULL);
    return [
      'name' => static::plain((string) ($raw['department'] ?? '')),
      'url' => $url,
      'description' => $description,
      'image' => $image,
    ];
  }

  /**
   * The first http(s) image address among the candidates, or ''.
   */
  public static function imageUrl(mixed ...$candidates): string {
    foreach ($candidates as $candidate) {
      $url = trim((string) $candidate);
      if (preg_match('#^https?://\S+$#i', $url)) {
        return $url;
      }
    }
    return '';
  }

  /**
   * Facility links from the indexed titles and URLs, paired by position.
   *
   * Only http(s) addresses are kept; a facility listed twice shows once.
   *
   * @return array<int, array{title: string, url: string}>
   *   The links, in field order.
   */
  /**
   * Where offered keys (1.6.0): "online", or a facility page address in
   * https, lower case, without query or trailing slash (as Meck Service
   * Locations stores them).
   *
   * @return string[]
   *   Unique keys.
   */
  public static function locationKeys(array $values): array {
    $out = [];
    foreach ($values as $value) {
      $key = strtolower(trim((string) static::scalar($value)));
      // 1.6.0: "online" or a Facilities term UUID (meck_service_locations
      // 1.1.0); a page address (the older keys) is still read.
      if ($key === self::ONLINE || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $key)) {
        $out[$key] = $key;
        continue;
      }
      if (!preg_match('#^https?://#', $key)) {
        continue;
      }
      $key = (string) preg_replace('~^http://~', 'https://', $key);
      $key = substr(rtrim((string) strtok($key, '?#'), '/'), 0, 255);
      $out[$key] = $key;
    }
    return array_values($out);
  }

  /**
   * This site's Facilities terms (meck_service_locations 1.1.0), by UUID.
   *
   * @return array<string, array{title: string, url: string, address: string}>
   *   Empty when the list is not on this site.
   */
  public static function facilityTerms(): array {
    static $memo = NULL;
    if ($memo === NULL) {
      $memo = \Drupal::hasService('meck_service_locations.facilities') ? \Drupal::service('meck_service_locations.facilities')->all() : [];
    }
    return $memo;
  }

  /**
   * Facility links: from Meck Service Locations when indexed, else Facility.
   */
  public static function locationFacilities(array $raw): array {
    $keys = array_values((array) ($raw['location_keys'] ?? []));
    $titles = array_values((array) ($raw['location_titles'] ?? []));
    // Each location has a key and a title, so the two lists line up; if
    // they do not, fall back to the old Facility field.
    if ($keys && count($keys) === count($titles)) {
      $urls = [];
      $names = [];
      $terms = static::facilityTerms();
      foreach ($keys as $i => $key) {
        $key = strtolower((string) static::scalar($key));
        if ($key === self::ONLINE) {
          continue;
        }
        // A Facilities term: this site's copy of County's term gives the
        // current name and page.
        if (isset($terms[$key])) {
          if ($terms[$key]['url'] !== '') {
            $names[] = $terms[$key]['title'];
            $urls[] = $terms[$key]['url'];
          }
          continue;
        }
        $urls[] = $key;
        $names[] = $titles[$i];
      }
      return static::facilities($names, $urls);
    }
    return static::facilities((array) ($raw['facility_titles'] ?? []), (array) ($raw['facility_urls'] ?? []));
  }

  /**
   * Shared keys (lowercase letters, digits, - and _), unique, in order.
   *
   * @return string[]
   *   The keys.
   */
  public static function keys(array $values): array {
    $out = [];
    foreach ($values as $value) {
      $key = strtolower(trim((string) static::scalar($value)));
      if ($key !== '' && preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/', $key)) {
        $out[$key] = $key;
      }
    }
    return array_values($out);
  }

  /**
   * Facility links from titles and addresses (same order).
   */
  public static function facilities(array $titles, array $urls): array {
    $titles = array_values($titles);
    $urls = array_values($urls);
    $out = [];
    foreach ($titles as $i => $title) {
      $title = static::plain((string) static::scalar($title));
      $url = trim((string) static::scalar($urls[$i] ?? NULL));
      if ($title === '' || !preg_match('#^https?://#i', $url) || isset($out[$url])) {
        continue;
      }
      $out[$url] = ['title' => $title, 'url' => $url];
    }
    return array_values($out);
  }

  /**
   * Cards grouped by department, groups sorted by name.
   *
   * Each group carries its department's URL, description and image (from
   * the first card that has each). Services with no department come last, in
   * a group with no name.
   *
   * @return array<int, array{name: string, url: string, description: string, image: string, cards: array}>
   *   The groups.
   */
  public static function group(array $cards): array {
    $groups = [];
    foreach ($cards as $card) {
      $dept = (array) ($card['department'] ?? []) + ['name' => '', 'url' => '', 'description' => '', 'image' => ''];
      $name = (string) $dept['name'];
      $groups[$name] ??= ['name' => $name, 'url' => '', 'description' => '', 'image' => '', 'cards' => []];
      foreach (['url', 'description', 'image'] as $key) {
        if ($groups[$name][$key] === '' && (string) $dept[$key] !== '') {
          $groups[$name][$key] = (string) $dept[$key];
        }
      }
      $groups[$name]['cards'][] = $card;
    }
    uksort($groups, static function ($a, $b): int {
      $a = (string) $a;
      $b = (string) $b;
      if ($a === '' || $b === '') {
        return $a === '' ? ($b === '' ? 0 : 1) : -1;
      }
      return strnatcasecmp($a, $b);
    });
    return array_values($groups);
  }

  /**
   * Plain text from stored HTML: tags removed, entities decoded, spaces
   * collapsed. Old-site summaries are indexed as markup such as
   * "<p>Text&nbsp;</p>".
   */
  public static function plain(string $value): string {
    $text = Html::decodeEntities(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], ' ', $value)));
    $text = preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text;
    return trim($text);
  }

  /**
   * The index fields a card reads, for a query's retrieved field values.
   *
   * 1.4.5: index queries that build cards ask Solr for these fields only.
   * Without the option every result also carries its whole rendered page
   * (rendered_item, about 50-270 KB each), which ran out of memory when a
   * page listing every facility was itself rendered for the index.
   *
   * @param string[] $extra
   *   More field IDs the caller reads.
   *
   * @return string[]
   *   Field IDs.
   */
  public static function cardFieldIds(array $extra = []): array {
    $ids = array_merge(array_column(self::FIELDS, 1), array_column(self::MULTI_FIELDS, 1), $extra);
    return array_values(array_unique($ids));
  }

  /**
   * The node behind a Search API row, when it is on this site.
   */
  public static function rowEntity(ResultRow $row): ?FieldableEntityInterface {
    $object = NULL;
    if (isset($row->_item) && is_object($row->_item) && method_exists($row->_item, 'getOriginalObject')) {
      try {
        $object = $row->_item->getOriginalObject(FALSE);
      }
      catch (\Throwable) {
        $object = NULL;
      }
    }
    if ($object instanceof ComplexDataInterface && method_exists($object, 'getValue')) {
      $object = $object->getValue();
    }
    if (!$object && isset($row->_entity)) {
      $object = $row->_entity;
    }
    return $object instanceof FieldableEntityInterface ? $object : NULL;
  }

  /**
   * The first value of a row property, else of the index field.
   */
  protected static function rowValue(ResultRow $row, array $keys, string $field_id): ?string {
    foreach ($keys as $key) {
      if (isset($row->{$key}) && ($value = static::scalar($row->{$key})) !== NULL) {
        return $value;
      }
    }
    if (isset($row->_item) && is_object($row->_item) && method_exists($row->_item, 'getField')) {
      $field = $row->_item->getField($field_id, FALSE);
      if ($field) {
        return static::scalar($field->getValues());
      }
    }
    return NULL;
  }

  /**
   * Every value of a row property, else of the index field.
   *
   * @return string[]
   *   The values as strings (empty ones dropped).
   */
  protected static function rowValues(ResultRow $row, array $keys, string $field_id): array {
    $raw = NULL;
    foreach ($keys as $key) {
      if (isset($row->{$key})) {
        $raw = $row->{$key};
        break;
      }
    }
    if ($raw === NULL && isset($row->_item) && is_object($row->_item) && method_exists($row->_item, 'getField')) {
      $field = $row->_item->getField($field_id, FALSE);
      $raw = $field ? $field->getValues() : NULL;
    }
    $out = [];
    foreach (is_array($raw) ? $raw : [$raw] as $value) {
      if (($text = static::scalar($value)) !== NULL) {
        $out[] = $text;
      }
    }
    return $out;
  }

  /**
   * A string from a row value (first item; text objects use getText()).
   */
  protected static function scalar(mixed $value): ?string {
    if (is_array($value)) {
      $value = $value ? reset($value) : NULL;
    }
    if (is_object($value) && method_exists($value, 'getText')) {
      $value = $value->getText();
    }
    if (is_object($value) && method_exists($value, '__toString')) {
      $value = (string) $value;
    }
    return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : NULL;
  }

}
