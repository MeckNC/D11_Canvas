<?php

namespace Drupal\searchstax_test_mock_http\Plugin\SolrConnector;

use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use GuzzleHttp\Psr7\HttpFactory;
use Http\Factory\Guzzle\RequestFactory;
use Http\Factory\Guzzle\StreamFactory;
use Psr\Http\Client\ClientInterface;
use Solarium\Client as SolariumClient;
use Solarium\Core\Client\Adapter\Psr18Adapter;
use Solarium\Core\Client\Endpoint;

/**
 * Provides a common implementation for our two mock Solr connector plugins.
 */
trait SearchStaxMockSolrConnectorTrait {

  /**
   * The HTTP client.
   */
  protected ClientInterface $httpClient;

  /**
   * The key-value factory.
   */
  protected KeyValueFactoryInterface $keyValueFactory;

  /**
   * {@inheritdoc}
   */
  protected function createClient(array &$configuration): SolariumClient {
    if (class_exists(HttpFactory::class)) {
      $request_factory = $stream_factory = new HttpFactory();
    }
    else {
      $request_factory = new RequestFactory();
      $stream_factory = new StreamFactory();
    }
    return new SolariumClient(
      new Psr18Adapter($this->httpClient, $request_factory, $stream_factory),
      $this->eventDispatcher,
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function useTimeout(string $timeout = self::QUERY_TIMEOUT, ?Endpoint $endpoint = NULL): void {}

}
