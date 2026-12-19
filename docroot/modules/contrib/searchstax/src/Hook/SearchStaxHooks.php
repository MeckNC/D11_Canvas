<?php

declare(strict_types=1);

namespace Drupal\searchstax\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\AdminContext;
use Drupal\search_api\Entity\Server;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
use Drupal\search_api\Query\QueryInterface;
use Drupal\search_api\Query\ResultSet;
use Drupal\search_api_page\SearchApiPageInterface;
use Drupal\search_api_solr\Event\SearchApiSolrEvents;
use Drupal\searchstax\Service\SearchStaxServiceInterface;
use Psr\Log\LoggerInterface;
use Solarium\Core\Query\QueryInterface as SolariumQueryInterface;

/**
 * Hook implementations for the SearchStax module.
 */
class SearchStaxHooks {

  /**
   * The SearchStax utility service.
   */
  protected SearchStaxServiceInterface $utility;

  /**
   * The admin context.
   */
  protected AdminContext $adminContext;

  /**
   * The logger channel.
   */
  protected LoggerInterface $logger;

  public function __construct(
    SearchStaxServiceInterface $utility,
    AdminContext $adminContext,
    LoggerInterface $logger
  ) {
    $this->utility = $utility;
    $this->adminContext = $adminContext;
    $this->logger = $logger;
  }

  /**
   * Implements hook_preprocess_HOOK() for the "views_view" template.
   */
  #[Hook('preprocess_views_view')]
  public function preprocessViewsView(&$variables): void {
    // Don't track any requests on admin pages. (In particular, this helps avoid
    // tracking in the Views "live preview".)
    if ($this->adminContext->isAdminRoute()) {
      return;
    }
    // Same if tracking is disabled for this role.
    $cache = CacheableMetadata::createFromRenderArray($variables);
    $is_tracking_disabled = $this->utility->isTrackingDisabled($cache);
    $cache->applyTo($variables);
    if ($is_tracking_disabled) {
      return;
    }
    /** @var \Drupal\views\ViewExecutable $view */
    $view = $variables['view'] ?? NULL;
    // Double-check we have a view object.
    if (!$view) {
      return;
    }
    // Only look at Search API views.
    $query_plugin = $view->getQuery();
    if (!$query_plugin instanceof SearchApiQuery) {
      return;
    }
    // Only process searches with associated search display and fulltext keys.
    $query = $query_plugin->getSearchApiQuery();
    if (!$query) {
      return;
    }
    $keys = $this->utility->getQueryKeys($query);
    if (!$keys) {
      return;
    }
    if ($this->utility->addTracking($query->getResults(), $variables, $keys)) {
      $variables['attributes']['data-searchstax-results'] = $query->getSearchId();
    }
  }

  /**
   * Implements hook_search_api_page_alter().
   *
   * Adds the necessary results information to the page to be able to track
   * search result clicks.
   */
  #[Hook('search_api_page_alter')]
  public function searchApiPageAlter(
    array &$build,
    ?ResultSet $query_result = NULL,
    ?SearchApiPageInterface $search_api_page = NULL
  ): void {
    // This alter hook is also called if no search was performed (yet). In this
    // case, we of course ignore this page.
    if (!$query_result) {
      return;
    }
    // Same if tracking is disabled for this role.
    $cache = CacheableMetadata::createFromRenderArray($build);
    $is_tracking_disabled = $this->utility->isTrackingDisabled($cache);
    $cache->applyTo($build);
    if ($is_tracking_disabled) {
      return;
    }
    // Check whether the query has any keys set.
    $query = $query_result->getQuery();
    $keys = $this->utility->getQueryKeys($query);
    if (!$keys) {
      return;
    }
    // Include results information to be able to track clicks.
    if ($this->utility->addTracking($query_result, $build, $keys)) {
      // Add a wrapper div with "data-searchstax-results" attribute.
      $search_id = Html::escape($query->getSearchId());
      $build['#prefix'] = "<div data-searchstax-results=\"{$search_id}\">";
      $build['#suffix'] = '</div>';
    }
  }

  /**
   * Implements hook_search_api_solr_query_alter().
   *
   * Present as a fallback to our event subscriber for versions of the Search
   * API Solr module that do not support events yet.
   *
   * @see \Drupal\searchstax\Service\SearchStax::alterSolrQuery()
   */
  #[Hook('search_api_solr_query_alter')]
  public function searchApiSolrQueryAlter(
    SolariumQueryInterface $solarium_query,
    QueryInterface $query
  ): void {
    // In case the event exists, we only act on that and this hook
    // implementation does nothing. (In versions 4.3+ of the Search API Solr
    // module, this function will not even be called anymore, as the hook was
    // removed.)
    if (!class_exists(SearchApiSolrEvents::class)) {
      $this->utility->alterSolrQuery($solarium_query, $query);
    }
  }

  /**
   * Implements hook_search_api_solr_config_files_alter().
   */
  #[Hook('search_api_solr_config_files_alter')]
  public function searchApiSolrConfigFilesAlter(
    array &$files,
    string $lucene_match_version,
    string $server_id = ''
  ): void {
    // Make sure to only handle SearchStax servers.
    $server = Server::load($server_id);
    if (!$server || !$this->utility->isSearchstaxSolr($server->getBackendConfig())) {
      return;
    }
    $files_to_alter = [
      'solrconfig.xml' => [
        'doc_type' => 'config',
        'insert_after' => '&extra;',
        'files' => [
          'solrconfig_studio',
          'solrconfig_studio_extra',
          'solrconfig_studio_spellcheck',
          'solrconfig_studio_suggestors',
        ],
      ],
      'schema.xml' => [
        'doc_type' => 'schema',
        'insert_after' => '&extratypes;',
        'files' => [
          'searchstudio_schema',
        ],
      ],
    ];
    foreach ($files_to_alter as $file => $info) {
      if (empty($files[$file])) {
        $this->logger->warning(
          'Could not find file "@file" in Solr config files. Includes for SearchStudio handlers will need to be added manually.',
          [
            '@file' => $file,
          ],
        );
        continue;
      }
      if (!preg_match("/(<!DOCTYPE {$info['doc_type']}.*?)]>/s", $files[$file], $m)) {
        $this->logger->warning(
          'File "@file" in Solr config files did not have the expected structure and could not be processed. Includes for SearchStudio handlers will need to be added manually.',
          [
            '@file' => $file,
          ],
        );
        continue;
      }
      $entity_defs = [];
      $entities = [];
      foreach ($info['files'] as $key) {
        $entity_defs[] = "  <!ENTITY {$key} SYSTEM \"{$key}.xml\">\n";
        $entities[] = "  &{$key};\n";
      }
      $entity_defs = implode('', $entity_defs);
      $entities = implode('', $entities);
      $files[$file] = str_replace($m[1], $m[1] . $entity_defs, $files[$file]);
      $search = $info['insert_after'];
      $files[$file] = str_replace($search, $search . "\n\n" . $entities, $files[$file]);
    }
  }

}
