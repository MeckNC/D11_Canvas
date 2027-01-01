<?php

declare(strict_types=1);

namespace Drupal\meck_events_listing;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\TypedData\ComplexDataInterface;
use Drupal\meck_listings_date\ListingDateFormatter;
use Drupal\meck_listings_date\ListingSearch;
use Drupal\views\ResultRow;
use Drupal\views\Views;

/**
 * Event data for the Meck Events Listing block.
 *
 * Runs the same view the Datum blocks run (views.view.event_listing on the
 * Search API index "content": type event, published, end date today or
 * later, sorted by the next event date, ascending) with the same contextual
 * filters (Event Category, Facility, Age Group, Program Type UUIDs, then
 * the site hash). Rows are read the same way the meck theme reads them
 * (meck_preprocess_views_view()) and turned into card data.
 *
 * Every card element comes from a field the Event type already has (node
 * edit form in parentheses):
 * - title: title (Title).
 * - date and time: event_date, the next occurrence of field_event_datetime
 *   (Date and Time > Event datetime).
 * - location: linked Facility titles (field_facility) followed by the
 *   Address (field_event_address).
 * - image: field_image (Image), only with "Display images".
 */
class EventSource {

  /**
   * Attendance values (field_event_attendance) => band label.
   */
  public const ATTENDANCE = [
    'in_person' => 'In person',
    'online' => 'Online',
    // 1.4.0: "Hybrid", as in Figma Events (32:7193).
    'hybrid' => 'Hybrid',
  ];

  /**
   * Meeting status => band label (1.6.4).
   *
   * Takes the place of the Attendance label on a card. The site never says
   * "cancelled" (the Clerk's wording, Dec. 13, 2026), even when an editor or
   * Legistar wrote it in the title.
   */
  public const STATUS = [
    'not_held' => 'Will not be held',
    'postponed' => 'Postponed',
  ];

  /**
   * Attendance values => Schema.org eventAttendanceMode.
   */
  public const ATTENDANCE_SCHEMA = [
    'in_person' => 'https://schema.org/OfflineEventAttendanceMode',
    'online' => 'https://schema.org/OnlineEventAttendanceMode',
    'hybrid' => 'https://schema.org/MixedEventAttendanceMode',
  ];

  /**
   * The Datum view and its displays.
   */
  public const VIEW = 'event_listing';

  /**
   * Index fields read for events another site indexed (1.4.2). The view's
   * display does not list Attendance, so the server did not return it and
   * every such card had an empty band.
   */
  public const RETRIEVED = ['field_event_attendance', 'field_event_address'];

  /**
   * Sort by choices (search row): key => [label, index field => order].
   *
   * Relevance applies only with keywords; without them it is Soonest first.
   */
  public const SORTS = [
    'relevance' => ['Relevance', [ListingSearch::RELEVANCE => 'DESC', 'event_date' => 'ASC']],
    'soonest' => ['Soonest first', ['event_date' => 'ASC']],
    'latest' => ['Latest first', ['event_date' => 'DESC']],
  ];

  /**
   * The "Event listing" display (EventsViewsBlock): full pager.
   */
  public const DISPLAY_PAGER = 'block_1';

  /**
   * The "Events component" display (EventComponentsViewsBlock): no pager.
   */
  public const DISPLAY_NO_PAGER = 'block_2';

  public function __construct(
    protected CardImage $cardImage,
    protected ListingDateFormatter $dateFormatter,
  ) {}

  /**
   * One page of events for the List view.
   *
   * @param string[] $args
   *   The four contextual filter values ("uuid+uuid" or "all").
   * @param int $items
   *   Items per page (Datum "Number to display").
   * @param bool $pager
   *   TRUE for the "Event listing" display (full pager), FALSE for the
   *   "Events component" display (first N only).
   * @param bool $preview
   *   Whether this is a Layout Builder preview.
   * @param bool $images
   *   Whether cards get their image ("Display images").
   *
   * @return array{items: array<int, array>, total: int, pager: bool}
   *   Card data, the total and whether a pager was set up.
   */
  public function page(array $args, int $items, bool $pager, bool $preview = FALSE, bool $images = FALSE, array $departments = [], string $keys = '', string $sort = ''): array {
    $display = $pager ? self::DISPLAY_PAGER : self::DISPLAY_NO_PAGER;
    $view = $this->view($display, $args, $preview, $departments);
    if (!$view) {
      return ['items' => [], 'total' => 0, 'pager' => FALSE];
    }
    $view->setItemsPerPage(max(1, $items));
    // 1.7.0: the total for "Displaying 1 - 6 of 54", with or without a pager.
    $view->get_total_rows = TRUE;
    try {
      // 1.4.2: the Attendance band for events another site indexed.
      ListingSearch::retrieve($view, self::RETRIEVED);
      // 1.4.0: the search row's keywords and Sort by.
      if ($keys !== '' || isset(self::SORTS[$sort])) {
        ListingSearch::apply($view, $keys, self::SORTS[$sort][1] ?? self::SORTS['relevance'][1]);
      }
      $view->execute();
      static::checkAborted($view);
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_events_listing')->warning('Event listing view failed: @m. Showing this site\'s own events instead.', ['@m' => $e->getMessage()]);
      // 1.8.0: the search server is down or unreachable (the IDE has no
      // SearchStax token): this site's own upcoming events.
      ListingSearch::clearServerError();
      return $this->localPage($args, $items, $pager, $images, $keys);
    }
    $out = [];
    foreach ($view->result as $row) {
      if ($card = $this->rowToCard($row, $images)) {
        $out[] = $card;
      }
    }
    return [
      'items' => $out,
      'total' => (int) ($view->total_rows ?? count($out)),
      'pager' => $pager,
      'range' => ListingSearch::range($view, count($out)),
    ];
  }

  /**
   * Upcoming events for the Grid view (same filters and sort, no pager).
   *
   * @return array<int, array>
   *   Card data.
   */
  public function upcoming(array $args, int $max, bool $preview = FALSE, bool $images = FALSE, array $departments = [], string $keys = ''): array {
    $view = $this->view(self::DISPLAY_NO_PAGER, $args, $preview, $departments);
    if (!$view) {
      return [];
    }
    $view->setItemsPerPage(max(1, $max));
    $view->setOffset(0);
    try {
      ListingSearch::retrieve($view, self::RETRIEVED);
      // 1.4.0: the Grid view shows the same keyword matches as the list.
      if ($keys !== '') {
        ListingSearch::apply($view, $keys, []);
      }
      $view->execute();
      static::checkAborted($view);
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_events_listing')->warning('Event listing view failed: @m. Showing this site\'s own events instead.', ['@m' => $e->getMessage()]);
      ListingSearch::clearServerError();
      return $this->localPage($args, $max, FALSE, $images, $keys)['items'];
    }
    $out = [];
    foreach ($view->result as $row) {
      if ($card = $this->rowToCard($row, $images)) {
        $out[] = $card;
      }
    }
    return $out;
  }

  /**
   * Throws when Search API aborted the query.
   *
   * Search API does not throw when the server fails: it aborts the query
   * and returns no rows.
   */
  protected static function checkAborted($view): void {
    if (isset($view->query) && method_exists($view->query, 'shouldAbort') && $view->query->shouldAbort()) {
      throw new \RuntimeException('the search query was aborted (search server unavailable)');
    }
  }

  /**
   * This site's own upcoming events from the database (search is down).
   *
   * Meck Event (and Event) nodes, published, with an occurrence that ends
   * now or later, in the current language when translated, soonest first,
   * one card per event (its next occurrence). Event Category and facility
   * filters apply; Calendar events from other sites and the department, age
   * group and program type filters come only through search.
   *
   * @return array{items: array<int, array>, total: int, pager: bool}
   */
  public function localPage(array $args, int $items, bool $pager, bool $images = FALSE, string $keys = ''): array {
    $empty = ['items' => [], 'total' => 0, 'pager' => FALSE];
    try {
      $etm = \Drupal::entityTypeManager();
      $repository = \Drupal::service('entity.repository');
      $storage = $etm->getStorage('node');
      $bundles = array_intersect(['meck_event', 'event'], array_keys(\Drupal::service('entity_type.bundle.info')->getBundleInfo('node')));
      $fields = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions('node');
      if (!$bundles || !isset($fields['field_event_datetime'])) {
        return $empty;
      }
      $now = \Drupal::time()->getRequestTime();
      $query = $storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', $bundles, 'IN')
        ->condition('status', 1)
        ->condition('field_event_datetime.end_value', $now, '>=');
      $args = array_values($args);
      foreach ([0 => 'field_event_category', 1 => 'field_facility'] as $i => $field) {
        $value = (string) ($args[$i] ?? 'all');
        if ($value !== 'all' && $value !== '' && isset($fields[$field])) {
          $target = $fields[$field]->getSetting('target_type') ?: 'taxonomy_term';
          $ids = $etm->getStorage($target)->getQuery()->accessCheck(FALSE)
            ->condition('uuid', explode('+', $value), 'IN')->execute();
          if (!$ids) {
            return $empty;
          }
          $query->condition($field, array_values($ids), 'IN');
        }
      }
      if ($keys !== '') {
        $query->condition('title', $keys, 'CONTAINS');
      }
      $cards = [];
      foreach (array_chunk(array_values($query->execute()), 50) as $chunk) {
        foreach ($storage->loadMultiple($chunk) as $node) {
          $node = $repository->getTranslationFromContext($node);
          $next = NULL;
          foreach ($node->get('field_event_datetime') as $occurrence) {
            $end = static::timestamp($occurrence->end_value ?? $occurrence->value);
            $start = static::timestamp($occurrence->value);
            if ($end !== NULL && $end >= $now && ($next === NULL || $start < $next[0])) {
              $next = [$start, static::timestamp($occurrence->end_value)];
            }
          }
          if ($next === NULL) {
            continue;
          }
          $card = $this->card([
            'id' => 'node-' . $node->id(),
            'title' => $node->label(),
            'url' => $node->toUrl()->toString(),
            'start' => $next[0],
            'end' => $next[1],
          ] + $this->nodeValues($node, $images));
          if ($card) {
            $card['cache_tags'][] = 'node:' . $node->id();
            $cards[] = [$next[0], $card];
          }
        }
      }
      usort($cards, static fn($a, $b) => $a[0] <=> $b[0]);
      $total = count($cards);
      $offset = $pager ? max(0, (int) \Drupal::service('pager.parameters')->findPage()) * max(1, $items) : 0;
      if ($pager) {
        \Drupal::service('pager.manager')->createPager($total, max(1, $items));
      }
      $shown = array_column(array_slice($cards, $offset, max(1, $items)), 1);
      return [
        'items' => $shown,
        'total' => $total,
        'pager' => $pager,
        'range' => ListingSearch::localRange($total, count($shown), max(1, $items), $pager),
      ];
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_events_listing')->warning('Local events fallback failed: @m', ['@m' => $e->getMessage()]);
      return $empty;
    }
  }

  /**
   * The Datum view on a display, with arguments, or NULL.
   */
  protected function view(string $display, array $args, bool $preview, array $departments = []) {
    $view = Views::getView(self::VIEW);
    if (!$view || !$view->setDisplay($display) || !$view->access($display)) {
      return NULL;
    }
    $args = array_values($args);
    // 1.6.0 (Mike, Dec. 10, 2026): Event Categories and Departments add up.
    // The categories go to meck_search's site filter (MeckSiteHash), which
    // shows Calendar events in the categories OR the departments, instead of
    // the view's category argument, which would narrow both.
    if (($args[0] ?? 'all') !== 'all') {
      $view->meck_categories = explode('+', (string) $args[0]);
      $args[0] = 'all';
    }
    $view->setArguments($args);
    $view->block_preview = $preview;
    // meck_search SiteScope: Calendar events for these departments.
    $view->meck_departments = $departments;
    return $view;
  }

  /**
   * Card data from one view row (the meck theme's row keys).
   */
  public function rowToCard(ResultRow $row, bool $images = FALSE): ?array {
    $raw = [
      'title' => $this->rowValue($row, ['entity:node/title'], 'title'),
      'url' => $this->rowValue($row, ['search_api_url|url', 'search_api_url'], 'url'),
      'start' => $this->rowValue($row, ['event_date'], 'event_date'),
    ];
    $raw['id'] = $raw['url'] ?? '';
    // Get the original field items for ordered facility links and address
    // components, and for the media reference.
    $node = static::rowEntity($row);
    if ($node) {
      $raw = array_merge($raw, $this->nodeValues($node, $images));
      // The index may select a later occurrence of a recurring event.
      $start = static::timestamp($raw['start']);
      if ($start !== NULL && $node->hasField('field_event_datetime')) {
        foreach ($node->get('field_event_datetime') as $occurrence) {
          if (static::timestamp($occurrence->value) === $start) {
            $raw['end'] = $occurrence->end_value;
            break;
          }
        }
      }
    }
    else {
      // Events from other sites (shared index): use the indexed address and
      // facility names. Facility pages live on the other site, so no links.
      $raw['address'] = static::cleanAddress((string) $this->rowValue($row, [], 'field_event_address'));
      $raw['attendance'] = (string) $this->rowValue($row, [], 'field_event_attendance');
      $raw['facilities'] = [];
      if (isset($row->_item) && is_object($row->_item) && method_exists($row->_item, 'getField')) {
        $field = $row->_item->getField('field_facility_title', FALSE);
        foreach ($field ? (array) $field->getValues() : [] as $value) {
          $value = is_object($value) && method_exists($value, 'getText') ? $value->getText() : $value;
          if (is_scalar($value) && trim((string) $value) !== '') {
            $raw['facilities'][] = ['title' => trim((string) $value), 'url' => ''];
          }
        }
      }
    }
    return $this->card($raw);
  }

  /**
   * An address without its country, and without the preset city alone.
   */
  public static function cleanAddress(string $address): string {
    $parts = array_values(array_filter(array_map('trim', explode(',', $address)), 'strlen'));
    while ($parts && preg_match('/^(united states( of america)?|u\.?s\.?a?\.?)$/i', end($parts))) {
      array_pop($parts);
    }
    $text = implode(', ', $parts);
    return preg_match('/^charlotte,\s*nc$/i', $text) ? '' : $text;
  }

  /**
   * A Google Maps search link for a place.
   */
  public static function mapUrl(string $place): string {
    $place = trim($place);
    return $place === '' ? '' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($place);
  }

  /**
   * Values read straight from an Event node (existing fields only).
   *
   * @return array
   *   Address, ordered Facility links, cache metadata and optional image.
   */
  public function nodeValues(FieldableEntityInterface $node, bool $images): array {
    $cache = CacheableMetadata::createFromObject($node);
    $address = '';
    if ($node->hasField('field_event_address') && !$node->get('field_event_address')->isEmpty()) {
      $field = $node->get('field_event_address');
      $access = $field->access('view', NULL, TRUE);
      $cache->addCacheableDependency($access);
      if ($access->isAllowed()) {
        $address = static::cleanAddress(static::addressText($field->first()->getValue()));
      }
    }
    $facilities = [];
    if ($node->hasField('field_facility')) {
      $field = $node->get('field_facility');
      $access = $field->access('view', NULL, TRUE);
      $cache->addCacheableDependency($access);
      if ($access->isAllowed()) {
        foreach ($field->referencedEntities() as $facility) {
          $access = $facility->access('view', NULL, TRUE);
          $cache->addCacheableDependency($facility)->addCacheableDependency($access);
          if ($access->isAllowed()) {
            $url = $facility->toUrl()->toString(TRUE);
            $cache->addCacheableDependency($url);
            $facilities[] = [
              'title' => (string) $facility->label(),
              'url' => $url->getGeneratedUrl(),
            ];
          }
        }
      }
    }
    $attendance = '';
    if ($node->hasField('field_event_attendance') && !$node->get('field_event_attendance')->isEmpty()) {
      $attendance = (string) $node->get('field_event_attendance')->value;
    }
    return [
      'attendance' => $attendance,
      'address' => $address,
      'facilities' => $facilities,
      'location_cache' => $cache,
      'image' => $images ? $this->cardImage->forNode($node) : NULL,
    ];
  }

  /**
   * One-line address, ignoring the preset Charlotte, NC, US alone.
   *
   * @param array $a
   *   Address field item values (organization, address_line1-3, locality,
   *   administrative_area, postal_code).
   */
  public static function addressText(array $a): string {
    [$organization, $line1, $line2, $line3, $place, $state, $zip] = array_map(
      static fn(string $key): string => trim((string) ($a[$key] ?? '')),
      [
        'organization',
        'address_line1',
        'address_line2',
        'address_line3',
        'locality',
        'administrative_area',
        'postal_code',
      ],
    );
    $street = array_filter([$organization, $line1, $line2, $line3], static fn(string $part): bool => $part !== '');
    if (!$street && $place === 'Charlotte' && $state === 'NC' && $zip === '' && ($a['country_code'] ?? 'US') === 'US') {
      return '';
    }
    return implode(', ', array_filter([...$street, $place, trim($state . ' ' . $zip)], static fn(string $part): bool => $part !== ''));
  }

  /**
   * Whether a result item comes from a datasource on this site.
   *
   * Items another site indexed (calendar--entity:node, countynews--…) can't
   * be loaded here; trying makes Search API log an error for every row.
   */
  protected static function localItem(object $item): bool {
    try {
      return !method_exists($item, 'getIndex') || $item->getIndex()->isValidDatasource($item->getDatasourceId());
    }
    catch (\Throwable) {
      return FALSE;
    }
  }

  /**
   * The node behind a Search API row, when it can be loaded.
   */
  public static function rowEntity(ResultRow $row): ?FieldableEntityInterface {
    $object = $row->_object ?? NULL;
    if (!$object && isset($row->_item) && is_object($row->_item) && method_exists($row->_item, 'getOriginalObject') && static::localItem($row->_item)) {
      try {
        $object = $row->_item->getOriginalObject();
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
   * Card data from raw values.
   *
   * @param array $raw
   *   The id, title, url, start and optional end (timestamps or date strings),
   *   address, facility links, location cache metadata and image (or NULL).
   *
   * @return array|null
   *   id, title, url, date (Y-m-d, site time zone), iso, date_text,
   *   time_text, facilities, address, image and cache metadata;
   *   NULL without a title or link.
   */
  public function card(array $raw): ?array {
    [$status, $title] = static::status(trim((string) ($raw['title'] ?? '')));
    $url = trim((string) ($raw['url'] ?? ''));
    if ($title === '' || $url === '') {
      return NULL;
    }
    $start = static::timestamp($raw['start'] ?? NULL);
    $end = static::timestamp($raw['end'] ?? NULL);
    $tz = new \DateTimeZone(date_default_timezone_get());
    $startsAt = $start === NULL ? NULL : (new \DateTimeImmutable('@' . $start))->setTimezone($tz);
    $endsAt = $end === NULL ? NULL : (new \DateTimeImmutable('@' . $end))->setTimezone($tz);
    $image = $raw['image'] ?? NULL;
    $address = static::cleanAddress((string) ($raw['address'] ?? ''));
    $facilities = $raw['facilities'] ?? [];
    $place = $address;
    if ($place === '' && $facilities) {
      $place = $facilities[0]['title'] . ', Mecklenburg County, NC';
    }
    return [
      'id' => (string) ($raw['id'] ?? $url),
      'title' => $title,
      'url' => $url,
      'date' => $startsAt?->format('Y-m-d') ?? '',
      'iso' => $startsAt?->format('c') ?? '',
      'date_text' => $startsAt ? $this->dateFormatter->date($startsAt) : '',
      'time_text' => !$startsAt ? '' : ($this->dateFormatter->isAllDay($startsAt, $endsAt) ? (string) t('All day') : $this->dateFormatter->time($startsAt, $endsAt)),
      'facilities' => $facilities,
      'address' => $address,
      'map_url' => static::mapUrl($place),
      'attendance' => isset(static::ATTENDANCE[$raw['attendance'] ?? '']) ? $raw['attendance'] : '',
      'attendance_text' => isset(static::ATTENDANCE[$raw['attendance'] ?? '']) ? (string) t(static::ATTENDANCE[$raw['attendance']]) : '',
      'status' => $status,
      'status_text' => $status === '' ? '' : (string) t(static::STATUS[$status]),
      'location_cache' => $raw['location_cache'] ?? new CacheableMetadata(),
      'image' => is_array($image) && !empty($image['src']) ? [
        'src' => (string) $image['src'],
        'alt' => (string) ($image['alt'] ?? ''),
        'width' => $image['width'] ?? NULL,
        'height' => $image['height'] ?? NULL,
      ] : NULL,
      'cache_tags' => is_array($image) ? array_values($image['tags'] ?? []) : [],
    ];
  }

  /**
   * A meeting's status from its title, and the title without the marker.
   *
   * Legistar imports (meck_legistar) start the title with "Will not be held:"
   * or "Postponed:"; editors have written "Cancelled: …", "CANCELED - …" or
   * "… (Cancelled)". The marker is taken off the card title, so a card never
   * says "cancelled"; the band says "Will not be held" instead.
   *
   * @return array{0: string, 1: string}
   *   The status key ('not_held', 'postponed' or '') and the card title.
   */
  public static function status(string $title): array {
    $words = '(will\s+not\s+be\s+held|cancel+ed|postponed)';
    $status = '';
    $clean = $title;
    if (preg_match('/^\s*' . $words . '\s*[:\-\x{2013}\x{2014}]\s*(.+)$/iu', $title, $m)) {
      $status = $m[1];
      $clean = $m[2];
    }
    elseif (preg_match('/^(.+?)\s*(?:[\-\x{2013}\x{2014}:]\s*' . $words . '|\(\s*' . $words . '\s*\))\s*$/iu', $title, $m)) {
      $status = ($m[2] ?? '') !== '' ? $m[2] : $m[3];
      $clean = $m[1];
    }
    if ($status === '') {
      return ['', $title];
    }
    return [stripos($status, 'postpone') === 0 ? 'postponed' : 'not_held', trim($clean)];
  }

  /**
   * A Unix timestamp from a timestamp or date string.
   */
  public static function timestamp(mixed $value): ?int {
    if ($value === NULL || $value === '' || $value === FALSE) {
      return NULL;
    }
    if (is_int($value) || (is_string($value) && ctype_digit($value))) {
      return (int) $value;
    }
    $t = strtotime((string) $value);
    return $t === FALSE ? NULL : $t;
  }

  /**
   * The first value of a row property (theme keys), else the index field.
   */
  protected function rowValue(ResultRow $row, array $keys, string $field_id): ?string {
    foreach ($keys as $key) {
      if (isset($row->{$key})) {
        $value = static::scalar($row->{$key});
        if ($value !== NULL) {
          return $value;
        }
      }
    }
    if ($field_id !== '' && isset($row->_item) && is_object($row->_item) && method_exists($row->_item, 'getField')) {
      $field = $row->_item->getField($field_id, FALSE);
      if ($field) {
        return static::scalar($field->getValues());
      }
    }
    return NULL;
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
    if ($value === NULL || $value === '' || $value === FALSE || !is_scalar($value)) {
      return NULL;
    }
    return (string) $value;
  }

}
