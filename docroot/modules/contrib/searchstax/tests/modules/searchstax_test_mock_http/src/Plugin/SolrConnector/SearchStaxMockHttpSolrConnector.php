<?php

declare(strict_types=1);

namespace Drupal\searchstax_test_mock_http\Plugin\SolrConnector;

use Drupal\searchstax\Plugin\SolrConnector\SearchStaxConnector;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a test connector for our migration tests.
 *
 * @see \Drupal\searchstax_test_mock_http\Hook\Hooks::searchApiSolrConnectorInfoAlter()
 */
class SearchStaxMockHttpSolrConnector extends SearchStaxConnector {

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

}
