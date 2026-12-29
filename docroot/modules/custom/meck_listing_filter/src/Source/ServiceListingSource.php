<?php

declare(strict_types=1);

namespace Drupal\meck_listing_filter\Source;

use Drupal\meck_listing_filter\ListingSourceInterface;
use Drupal\meck_listing_filter\Query;
use Drupal\meck_services_cards\ServiceSource;

/**
 * Services, from the services listing search.
 *
 * Every county site (1.9.0); each block picks all of them or some (Sites).
 *
 * Facets: Department, Facility, Audience and Category. Department and
 * Facility come from the index today (Facility from Meck Service Locations
 * once indexed, with Online). Audience and Category appear once services
 * carry the shared keys from Appearance > Meck Service Categories and the
 * index has them (scripts/meck-service-index-fields.php adds
 * meck_audience_key, meck_category_key, meck_location_key and
 * meck_location_title); labels come from the shared lists, so a hidden or
 * removed option never shows. Until then those groups are not shown.
 */
class ServiceListingSource implements ListingSourceInterface {

  public function __construct(protected ServiceSource $services) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'services';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Services';
  }

  /**
   * {@inheritdoc}
   */
  public function nouns(): array {
    return ['service', 'services'];
  }

  /**
   * {@inheritdoc}
   */
  public function facets(): array {
    return [
      'department' => ['label' => 'Department'],
      'facility' => ['label' => 'Facility'],
      'audience' => ['label' => 'Audience'],
      'category' => ['label' => 'Category'],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function cardLayout(): string {
    // 1.4.0 (Mike, Dec. 7, 2026): grid cards with the grid and list views,
    // like Park and Historic Landmark Search.
    return 'grid';
  }

  /**
   * {@inheritdoc}
   */
  public function items(): array {
    $labels = ['audience' => [], 'category' => []];
    if (\Drupal::hasService('meck_service_categories.lists')) {
      $lists = \Drupal::service('meck_service_categories.lists');
      $labels = ['audience' => $lists->options('audiences'), 'category' => $lists->options('categories')];
    }
    $out = [];
    foreach ($this->services->allSitesCards() as $card) {
      // 1.4.0 (Mike, Dec. 7, 2026): county services only. A service with
      // no county department (outside organizations listed on a resource
      // directory) is left out.
      if (trim((string) ($card['department']['name'] ?? '')) === '') {
        continue;
      }
      $out[] = static::item($card, $labels);
    }
    return $out;
  }

  /**
   * A snapshot item from a Meck Services Cards card.
   *
   * @param array $card
   *   The card.
   * @param array $labels
   *   Shared list labels: ['audience' => [key => label], 'category' => ...].
   */
  public static function item(array $card, array $labels = []): array {
    $facets = ['department' => [], 'facility' => [], 'audience' => [], 'category' => []];
    $department = trim((string) ($card['department']['name'] ?? ''));
    if ($department !== '') {
      $facets['department'][Query::optionKey($department)] = $department;
    }
    foreach ((array) ($card['facilities'] ?? []) as $facility) {
      $title = trim((string) ($facility['title'] ?? ''));
      if ($title !== '') {
        $facets['facility'][Query::optionKey($title)] = $title;
      }
    }
    if (!empty($card['online'])) {
      $facets['facility'][Query::optionKey('Online')] = 'Online';
    }
    // Shared keys from the index, labelled from the shared lists.
    foreach (['audience' => 'audience_keys', 'category' => 'category_keys'] as $group => $field) {
      foreach ((array) ($card[$field] ?? []) as $key) {
        if (is_string($key) && isset($labels[$group][$key])) {
          $facets[$group][$key] = (string) $labels[$group][$key];
        }
      }
    }
    // 1.4.2: no shared category keys yet: the Service type names.
    if (!$facets['category']) {
      foreach ((array) ($card['service_types'] ?? []) as $name) {
        $name = trim((string) $name);
        if ($name !== '') {
          $facets['category'][Query::optionKey($name)] = $name;
        }
      }
    }
    // Older cards with key => label pairs.
    foreach (['audience' => 'audiences', 'category' => 'categories_shared'] as $group => $field) {
      foreach ((array) ($card[$field] ?? []) as $key => $label) {
        if (is_string($key) && preg_match(Query::KEY_PATTERN, $key) && trim((string) $label) !== '') {
          $facets[$group][$key] = trim((string) $label);
        }
      }
    }
    $image = $card['image'] ?? NULL;
    return [
      'id' => ServiceSource::normUrl((string) $card['url']),
      'title' => (string) $card['title'],
      'url' => (string) $card['url'],
      'summary' => (string) ($card['summary'] ?? ''),
      'image' => is_array($image) && !empty($image['src']) ? [
        'src' => (string) $image['src'],
        'alt' => (string) ($image['alt'] ?? ''),
      ] : NULL,
      'address' => '',
      'tag' => '',
      'icons' => [],
      'facets' => array_filter($facets),
      'text' => '',
    ] + (empty($card['also']) ? [] : ['also' => array_values((array) $card['also'])]);
  }

}
