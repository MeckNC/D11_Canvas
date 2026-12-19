<?php

declare(strict_types=1);

namespace Drupal\searchstax_test_mock_http\Plugin\SolrConnector;

use Drupal\search_api_solr\Plugin\SolrConnector\StandardSolrConnector;
use Drupal\searchstax\Plugin\SolrConnector\SearchStaxConnector;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a test connector for our migration tests.
 *
 * @see searchstax_test_mock_http_search_api_solr_connector_info_alter()
 */
class MockHttpStandardSolrConnector extends StandardSolrConnector {

  use SearchStaxMockSolrConnectorTrait;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    $plugin = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $plugin->httpClient = $container->get('http_client');
    $plugin->keyValueFactory = $container->get('keyvalue');
    return $plugin;
  }

  /**
   * {@inheritdoc}
   */
  public function getSolrVersion($force_auto_detect = FALSE) {
    // If the mock HTTP client has not been set up yet, return a dummy value.
    // This is necessary since this method is called on some versions of the
    // Search API Solr module when saving config entities as part of a module
    // install.
    $data_dir = $this->keyValueFactory->get('searchstax_test_mock_http')
      ->get('data_dir');
    if (!$data_dir || !is_dir($data_dir)) {
      return SearchStaxConnector::SEARCHSTAX_MINIMUM_SOLR_VERSION;
    }

    return parent::getSolrVersion($force_auto_detect);
  }

}
