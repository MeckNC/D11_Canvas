<?php

declare(strict_types=1);

namespace Drupal\searchstax_test_mock_http\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\searchstax_test_mock_http\Plugin\SolrConnector\MockHttpStandardSolrConnector;
use Drupal\searchstax_test_mock_http\Plugin\SolrConnector\SearchStaxMockHttpSolrConnector;

/**
 * Hook implementations for searchstax_test_mock_http.
 */
class Hooks {

  /**
   * Implements hook_search_api_solr_connector_info_alter().
   */
  #[Hook('search_api_solr_connector_info_alter')]
  public function searchApiSolrConnectorInfoAlter(array &$definitions): void {
    $definitions['searchstax']['class'] = SearchStaxMockHttpSolrConnector::class;
    $definitions['standard']['class'] = MockHttpStandardSolrConnector::class;
  }

}
