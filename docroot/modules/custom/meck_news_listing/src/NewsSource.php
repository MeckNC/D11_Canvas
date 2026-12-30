<?php

declare(strict_types=1);

namespace Drupal\meck_news_listing;

use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\ComplexDataInterface;
use Drupal\meck_listings_date\ListingDateFormatter;
use Drupal\meck_listings_date\ListingSearch;
use Drupal\views\ResultRow;
use Drupal\views\Views;

/**
 * News data for the Meck News Listing block.
 *
 * Runs the same view the Datum blocks run (views.view.news_listing on the
 * Search API index "content": type news, published, sorted by Published
 * Date, newest first) with the same contextual filters (News Category and
 * Facility UUIDs, then the site hash) and the same displays:
 * block_2 (4 items), block_3 (6 items), block_1 (10 per page, full pager).
 * Rows are read the same way the meck theme reads them.
 *
 * The card shows the same news card data the Datum card (card-news-simple)
 * shows, all from existing News fields (node edit form in parentheses):
 * - date pill: field_published_date (Published Date), for example
 *   "Wednesday, Nov. 18" in the current year.
 * - tag ("Department Tag" in Figma): field_news_category names (News
 *   Category): the index field news_category_name, else the terms here by
 *   UUID, else the names news.mecknc.gov publishes (RemoteCategories), so
 *   news from another county site shows them; the News type has no
 *   department field.
 * - title: title (Title).
 * - image: field_image (Image), only with "Display images".
 */
class NewsSource {

  /**
   * The Datum view.
   */
  public const VIEW = 'news_listing';

  /**
   * The index field holding the News Category names.
   *
   * Added in 1.0.4 so cards for news from another county site show the
   * category.
   */
  public const CATEGORY_NAME_FIELD = 'news_category_name';

  /**
   * Sort by choices (search row): key => [label, index field => order].
   *
   * Relevance applies only with keywords; without them it is Newest first.
   */
  public const SORTS = [
    'relevance' => ['Relevance', [ListingSearch::RELEVANCE => 'DESC', 'field_published_date' => 'DESC']],
    'newest' => ['Newest first', ['field_published_date' => 'DESC']],
    'oldest' => ['Oldest first', ['field_published_date' => 'ASC']],
  ];


  /**
   * Display => [items, full pager] (from views.view.news_listing).
   *
   * 1.0.8: grid_3x3 is 9 cards without a pager. It runs the block_1 display
   * (the same query) with the page size set to 9, so the view config does
   * not change.
   */
  public const DISPLAYS = [
    'block_2' => [4, FALSE],
    'block_3' => [6, FALSE],
    'grid_3x3' => [9, FALSE],
    'block_1' => [10, TRUE],
  ];

  /**
   * Layouts that run another view display: layout => view display.
   */
  public const VIEW_DISPLAY = [
    'grid_3x3' => 'block_1',
  ];

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityRepositoryInterface $entityRepository,
    protected CardImage $cardImage,
    protected ListingDateFormatter $dateFormatter,
    protected ?RemoteCategories $remoteCategories = NULL,
  ) {}

  /**
   * News for one display.
   *
   * @param string $display
   *   The display: block_2, block_3, grid_3x3 or block_1.
   * @param string[] $args
   *   News Category and Facility ("uuid+uuid" or "all").
   * @param bool $preview
   *   Whether this is a Layout Builder preview.
   * @param bool $images
   *   Whether cards get their image ("Display images").
   *
   * @return array{items: array<int, array>, total: int, pager: bool}
   *   Card data, the total and whether a pager was set up.
   */
  public function page(string $display, array $args, bool $preview = FALSE, bool $images = FALSE, array $departments = [], string $keys = '', string $sort = '', int $per_page = 0): array {
    $display = isset(self::DISPLAYS[$display]) ? $display : 'block_2';
    // 1.5.0: $per_page stories a page with a pager (the paged display).
    if ($per_page > 0) {
      $display = 'block_1';
    }
    $view_display = self::VIEW_DISPLAY[$display] ?? $display;
    $view = Views::getView(self::VIEW);
    if (!$view || !$view->setDisplay($view_display) || !$view->access($view_display)) {
      return ['items' => [], 'total' => 0, 'pager' => FALSE];
    }
    if ($view_display !== $display) {
      // A fixed number of items, no pager (grid_3x3).
      $view->display_handler->setOption('pager', ['type' => 'some', 'options' => ['items_per_page' => self::DISPLAYS[$display][0], 'offset' => 0]]);
    }
    $args = array_values($args);
    // 1.4.5 (Mike, Dec. 10, 2026): filters are inclusive: a story with any
    // ticked News Category OR any ticked department is listed. The
    // categories go to meck_search's site filter (MeckSiteHash) instead of
    // the view's category argument, which would narrow the departments.
    if (($args[0] ?? 'all') !== 'all' && class_exists('\\Drupal\\meck_search\\SiteScope')) {
      $view->meck_categories = explode('+', (string) $args[0]);
      $args[0] = 'all';
    }
    if ($per_page > 0) {
      $view->setItemsPerPage($per_page);
    }
    // 1.5.0: the total for "Displaying 1 - 6 of 54", with or without a pager.
    $view->get_total_rows = TRUE;
    $view->setArguments($args);
    $view->block_preview = $preview;
    // meck_search SiteScope: County News stories only for these departments.
    $view->meck_departments = $departments;
    try {
      // 1.4.0: the search row's keywords and Sort by.
      if ($keys !== '' || isset(self::SORTS[$sort])) {
        ListingSearch::apply($view, $keys, self::SORTS[$sort][1] ?? self::SORTS['relevance'][1]);
      }
      $view->execute();
      // 1.6.1: Search API does not throw when the server fails (no token on
      // the IDE, an outage): it aborts the query and returns no rows.
      if (method_exists($view->query, 'shouldAbort') && $view->query->shouldAbort()) {
        throw new \RuntimeException('the search query was aborted (search server unavailable)');
      }
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_news_listing')->warning('News listing view failed: @m. Showing this site\'s own news instead.', ['@m' => $e->getMessage()]);
      // 1.6.0: the search server is down or unreachable (the IDE has no
      // SearchStax token): this site's own published news from the
      // database, so the list is not empty.
      ListingSearch::clearServerError();
      return $this->localPage($display, $args, $images, $keys, $sort, $per_page);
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
      'pager' => self::DISPLAYS[$display][1],
      'range' => ListingSearch::range($view, count($out)),
    ];
  }

  /**
   * This site's own news from the database, when the search server fails.
   *
   * Same items as the view as far as the database allows: News and Meck
   * News, published, in the current language when translated, newest
   * Published Date first, the ticked News Categories and facilities, title
   * keywords. County News shared from other sites comes only through search,
   * so it is left out; departments (a search filter) are not applied.
   *
   * @return array{items: array<int, array>, total: int, pager: bool}
   */
  public function localPage(string $display, array $args, bool $images = FALSE, string $keys = '', string $sort = '', int $per_page = 0): array {
    $empty = ['items' => [], 'total' => 0, 'pager' => FALSE];
    try {
      $storage = $this->entityTypeManager->getStorage('node');
      $bundles = array_intersect(['news', 'meck_news'], array_keys(\Drupal::service('entity_type.bundle.info')->getBundleInfo('node')));
      if (!$bundles) {
        return $empty;
      }
      $query = $storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', $bundles, 'IN')
        ->condition('status', 1);
      $fields = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions('node');
      $args = array_values($args);
      foreach ([0 => 'field_news_category', 1 => 'field_facility'] as $i => $field) {
        $value = (string) ($args[$i] ?? 'all');
        if ($value !== 'all' && $value !== '' && isset($fields[$field])) {
          $target = $fields[$field]->getSetting('target_type') ?: 'taxonomy_term';
          $ids = $this->entityTypeManager->getStorage($target)->getQuery()
            ->accessCheck(FALSE)
            ->condition('uuid', explode('+', $value), 'IN')
            ->execute();
          if (!$ids) {
            return $empty;
          }
          $query->condition($field, array_values($ids), 'IN');
        }
      }
      if ($keys !== '') {
        $query->condition('title', $keys, 'CONTAINS');
      }
      $direction = $sort === 'oldest' ? 'ASC' : 'DESC';
      if (isset($fields['field_published_date'])) {
        $query->sort('field_published_date', $direction);
      }
      $query->sort('created', $direction);
      $total = (int) (clone $query)->count()->execute();
      $size = $per_page > 0 ? $per_page : (self::DISPLAYS[$display][0] ?? 4);
      $pager = $per_page > 0 || !empty(self::DISPLAYS[$display][1]);
      if ($pager) {
        $query->pager($size);
      }
      else {
        $query->range(0, $size);
      }
      $items = [];
      foreach ($storage->loadMultiple($query->execute()) as $node) {
        $node = $this->entityRepository->getTranslationFromContext($node);
        $categories = [];
        if ($node->hasField('field_news_category')) {
          foreach ($node->get('field_news_category')->referencedEntities() as $term) {
            $categories[] = (string) $this->entityRepository->getTranslationFromContext($term)->label();
          }
        }
        $date = $node->hasField('field_published_date') && !$node->get('field_published_date')->isEmpty()
          ? (string) $node->get('field_published_date')->value
          : (int) $node->getCreatedTime();
        $card = $this->card([
          'title' => $node->label(),
          'url' => $node->toUrl()->toString(),
          'date' => $date,
          'categories' => $categories,
          'summary' => $node->hasField('field_summary') ? (string) $node->get('field_summary')->value : NULL,
          'image' => $images ? $this->cardImage->forNode($node) : NULL,
        ]);
        if ($card) {
          $card['cache_tags'][] = 'node:' . $node->id();
          $items[] = $card;
        }
      }
      return ['items' => $items, 'total' => $total, 'pager' => $pager, 'range' => ListingSearch::localRange($total, count($items), $size, $pager)];
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_news_listing')->warning('Local news fallback failed: @m', ['@m' => $e->getMessage()]);
      return $empty;
    }
  }

  /**
   * Card data from one view row (the meck theme's row keys).
   */
  public function rowToCard(ResultRow $row, bool $images = FALSE): ?array {
    // 1. The names stored in the index (news_category_name), so news from
    // another county site shows its category here too.
    $categories = static::indexValues($row, self::CATEGORY_NAME_FIELD);
    // 2. The row value, 3. the terms on this site by UUID.
    foreach ($categories ? [] : (array) ($row->{'entity:node/field_news_category:entity:name'} ?? []) as $name) {
      if (is_scalar($name) && trim((string) $name) !== '') {
        $categories[] = trim((string) $name);
      }
    }
    if (!$categories) {
      // Every category UUID on the row (news can have several).
      $uuids = static::indexValues($row, 'uuid_6');
      if (!$uuids && ($uuid = $this->rowValue($row, ['entity:node/field_news_category:entity:uuid'], 'uuid_6'))) {
        $uuids = [$uuid];
      }
      foreach ($uuids as $uuid) {
        $term = $this->entityRepository->loadEntityByUuid('taxonomy_term', $uuid);
        if ($term) {
          $categories[] = (string) $term->label();
        }
      }
      // 4. News from another county site: the names published by the news
      // site (RemoteCategories), for UUIDs with no term here.
      if (!$categories && $uuids && $this->remoteCategories) {
        $categories = $this->remoteCategories->names($uuids);
      }
    }
    $image = NULL;
    if ($images && ($node = static::rowEntity($row))) {
      $image = $this->cardImage->forNode($node);
    }
    return $this->card([
      'title' => $this->rowValue($row, ['entity:node/title'], 'title'),
      'url' => $this->rowValue($row, ['search_api_url|url', 'search_api_url'], 'url'),
      'date' => $this->rowValue($row, ['entity:node/field_published_date'], 'field_published_date'),
      'categories' => $categories,
      'summary' => $this->rowValue($row, ['entity:node/field_summary'], 'field_summary'),
      'image' => $image,
    ]);
  }

  /**
   * The card image of a News node (existing Image field), or NULL.
   */
  public function imageFor(FieldableEntityInterface $node): ?array {
    return $this->cardImage->forNode($node);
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
   *   The title, url, date (timestamp or date string), categories
   *   and image (from CardImage, or NULL).
   *
   * @return array|null
   *   title, url, iso, date_text ("Monday, April 13, 2026"),
   *   category, image, cache_tags; NULL without a title or link.
   */
  public function card(array $raw): ?array {
    $title = trim((string) ($raw['title'] ?? ''));
    $url = trim((string) ($raw['url'] ?? ''));
    if ($title === '' || $url === '') {
      return NULL;
    }
    $tz = date_default_timezone_get();
    $date = $raw['date'] ?? NULL;
    $ts = NULL;
    if (is_int($date) || (is_string($date) && ctype_digit($date))) {
      $ts = (int) $date;
    }
    elseif (is_string($date) && $date !== '') {
      // Datetime fields store UTC without an offset.
      $parsed = date_create($date, new \DateTimeZone('UTC'));
      $ts = $parsed ? $parsed->getTimestamp() : NULL;
    }
    $published = $ts === NULL ? NULL : (new \DateTimeImmutable('@' . $ts))->setTimezone(new \DateTimeZone($tz));
    $image = $raw['image'] ?? NULL;
    return [
      'title' => $title,
      'url' => $url,
      'iso' => $published?->format('Y-m-d') ?? '',
      'date_text' => $published ? $this->dateFormatter->date($published) : '',
      // 1.0.7: a story with no News Category is tagged "News Release".
      // 1.6.2: category names in the page's language, as site text
      // (translated by drush meck-canvas:translate-site).
      'category' => implode(', ', array_map([static::class, 'siteText'], (array) ($raw['categories'] ?? []))) ?: (string) new TranslatableMarkup('News Release'),
      // 1.4.0: the Summary field, as plain text (list cards).
      'summary' => ListingSearch::summary(isset($raw['summary']) ? (string) $raw['summary'] : NULL),
      'image' => is_array($image) && !empty($image['src']) ? [
        'src' => (string) $image['src'],
        // 1.7.6: smaller copies, so each screen loads the size it shows.
        'srcset' => (string) ($image['srcset'] ?? ''),
        'alt' => (string) ($image['alt'] ?? ''),
        'width' => $image['width'] ?? NULL,
        'height' => $image['height'] ?? NULL,
      ] : NULL,
      'cache_tags' => is_array($image) ? array_values($image['tags'] ?? []) : [],
    ];
  }

  /**
   * A category name in the page's language, as County site text.
   *
   * The same context as the theme's _meck_uswds_site_text(), so
   * meck-canvas:translate-site translates it once it is seen on a page.
   */
  public static function siteText(mixed $text): string {
    $text = trim((string) $text);
    if ($text === '' || !\Drupal::moduleHandler()->moduleExists('locale')) {
      return $text;
    }
    $manager = \Drupal::languageManager();
    if (!$manager->isMultilingual() || $manager->getCurrentLanguage()->getId() === $manager->getDefaultLanguage()->getId()) {
      return $text;
    }
    return (string) new TranslatableMarkup($text, [], ['context' => 'meck site text']);
  }

  /**
   * All values of an index field on a row (from the search server), or [].
   */
  public static function indexValues(ResultRow $row, string $field_id): array {
    $out = [];
    if (isset($row->_item) && is_object($row->_item) && method_exists($row->_item, 'getField')) {
      $field = $row->_item->getField($field_id, FALSE);
      foreach ($field ? (array) $field->getValues() : [] as $value) {
        if (is_scalar($value) && trim((string) $value) !== '') {
          $out[] = trim((string) $value);
        }
      }
    }
    return array_values(array_unique($out));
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
