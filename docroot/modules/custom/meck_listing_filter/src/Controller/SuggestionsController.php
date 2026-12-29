<?php

declare(strict_types=1);

namespace Drupal\meck_listing_filter\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\meck_listing_filter\IconMarkup;
use Drupal\meck_listing_filter\Query;
use Drupal\meck_listing_filter\Searcher;
use Drupal\meck_listing_filter\Sites;
use Drupal\meck_listing_filter\Snapshot;
use Drupal\meck_listing_filter\SourceManager;
use Drupal\meck_listing_filter\Suggestions;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /meck-listing-filter/suggestions/{source}: the Keyword box list.
 *
 * Built from the saved copy only (never from SearchStax, and never builds a
 * copy), cached until the copy or the synonyms change. Titles, page
 * addresses and filter labels that are already public on the listing page.
 */
final class SuggestionsController implements ContainerInjectionInterface {

  public function __construct(
    protected SourceManager $sources,
    protected Snapshot $snapshot,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('meck_listing_filter.sources'),
      $container->get('meck_listing_filter.snapshot'),
      $container->get('config.factory'),
    );
  }

  /**
   * The suggestions for one listing.
   */
  public function suggestions(string $source, ?Request $request = NULL): Response {
    $listing = $this->sources->get($source);
    $meta = (new CacheableMetadata())
      ->addCacheTags([Snapshot::cacheTag($source), 'config:meck_listing_filter.settings'])
      ->addCacheContexts(['url.query_args:sites'])
      ->setCacheMaxAge(3600);
    if (!$listing) {
      $response = new CacheableJsonResponse(['error' => 'No such listing.'], 404);
    }
    else {
      $synonyms = Searcher::parseSynonyms((string) $this->configFactory->get('meck_listing_filter.settings')->get('synonyms'));
      $suggestions = Suggestions::build(Sites::filter($this->snapshot->peek($source), Sites::fromParameter($request?->query->all()['sites'] ?? NULL)), $listing->facets(), $synonyms);
      // Amenity icons drawn here, so the browser only places our markup.
      foreach ($suggestions as &$suggestion) {
        if (!empty($suggestion['icon'])) {
          $markup = IconMarkup::render((string) $suggestion['icon']);
          $suggestion['icon_html'] = $markup ? (string) $markup : '';
        }
        unset($suggestion['icon']);
      }
      unset($suggestion);
      $response = new CacheableJsonResponse([
        'source' => $source,
        'suggestions' => $suggestions,
      ]);
      $response->setPublic();
      $response->setMaxAge(3600);
    }
    $response->headers->set('X-Content-Type-Options', 'nosniff');
    $response->headers->set('X-Robots-Tag', 'noindex');
    $response->addCacheableDependency($meta);
    return $response;
  }

  /**
   * Option counts and the number of matches for the filters ticked so far.
   *
   * 1.5.0: the filter form asks for these as boxes are ticked, so the counts
   * beside the options change before Apply. Same rules as the listing
   * (Searcher::run on the saved copy), so they match what Apply shows.
   */
  public function counts(string $source, Request $request): Response {
    $listing = $this->sources->get($source);
    $meta = (new CacheableMetadata())
      ->addCacheTags([Snapshot::cacheTag($source), 'config:meck_listing_filter.settings'])
      ->addCacheContexts(['url.query_args'])
      ->setCacheMaxAge(3600);
    if (!$listing) {
      $response = new CacheableJsonResponse(['error' => 'No such listing.'], 404);
    }
    else {
      $synonyms = Searcher::parseSynonyms((string) $this->configFactory->get('meck_listing_filter.settings')->get('synonyms'));
      $query = Query::fromParameters($request->query->all());
      $result = Searcher::run(Sites::filter($this->snapshot->peek($source), Sites::fromParameter($request->query->all()['sites'] ?? NULL)), $listing->facets(), $query, 1, $synonyms);
      $facets = [];
      foreach ($result['facets'] as $key => $group) {
        $facets[$key] = [];
        foreach ($group['options'] as $option) {
          $facets[$key][(string) $option['key']] = (int) $option['count'];
        }
      }
      $response = new CacheableJsonResponse([
        'source' => $source,
        'total' => (int) $result['total'],
        'facets' => $facets,
      ]);
      $response->setPublic();
      $response->setMaxAge(3600);
    }
    $response->headers->set('X-Content-Type-Options', 'nosniff');
    $response->headers->set('X-Robots-Tag', 'noindex');
    $response->addCacheableDependency($meta);
    return $response;
  }

}
