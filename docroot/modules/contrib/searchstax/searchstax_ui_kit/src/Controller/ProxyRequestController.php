<?php

namespace Drupal\searchstax_ui_kit\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Utility\Error;
use Drupal\searchstax_ui_kit\AppInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Uri as Psr7Uri;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Provides proxy endpoints for SearchStax apps.
 */
class ProxyRequestController extends ControllerBase {

  /**
   * Information about all endpoints currently supported by this controller.
   */
  public const ENDPOINTS = [
    'search' => [
      'url_property' => 'searchURL',
    ],
    'suggest' => [
      'url_property' => 'suggesterURL',
    ],
    'related_searches' => [
      'url_property' => 'relatedSearchesURL',
    ],
    'question' => [
      'url_property' => 'questionURL',
    ],
    'geocoding' => [
      'url_property' => 'geocodingURL',
    ],
  ];

  /**
   * The HTTP client.
   */
  protected ClientInterface $httpClient;

  /**
   * The "searchstax_ui_kit" logger channel.
   */
  protected LoggerInterface $logger;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    $controller = parent::create($container);

    $controller->httpClient = $container->get('http_client');
    $controller->logger = $container->get('logger.factory')->get('searchstax_ui_kit');

    return $controller;
  }

  /**
   * Page callback: Proxies a request to a SearchStax app's endpoint.
   *
   * @param \Drupal\searchstax_ui_kit\AppInterface $searchstax_ui_kit_app
   *   The SearchStax app.
   * @param string $endpoint
   *   The endpoint identifier.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The HTTP request.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The response returned by the SearchStax endpoint, or an error response in
   *   case the endpoint could not be reached.
   */
  public function proxyRequest(
    AppInterface $searchstax_ui_kit_app,
    string $endpoint,
    Request $request
  ): Response {
    try {
      $proxy_url = $this->getEndpointUrl($searchstax_ui_kit_app, $endpoint);
      // Add any GET parameters from the original request.
      $query_string = $request->getQueryString();
      // Add model (if configured) and language.
      $add_query = [
        'model' => $searchstax_ui_kit_app->get('model'),
        'language' => $this->languageManager()->getCurrentLanguage()->getId(),
      ];
      foreach ($add_query as $key => $value) {
        if ($value === NULL) {
          continue;
        }
        // If the parameter is already present in the request, keep it and do
        // not overwrite.
        $regex = "/(?<=&|^)$key=[^&]/";
        if (preg_match($regex, $query_string)) {
          continue;
        }
        // Otherwise, add our value.
        if ($query_string !== NULL) {
          $query_string .= '&';
        }
        $query_string .= "$key=$value";
      }
      if ($query_string !== NULL) {
        $proxy_url = $this->addQueryStringToUri(new Psr7Uri($proxy_url), $query_string);
      }

      // Just pass on a select few headers.
      $proxy_headers = array_intersect_key(
        $request->headers->all(),
        array_flip(['accept', 'accept-encoding']),
      );

      $proxy_request = new Psr7Request(
        $request->getMethod(),
        $proxy_url,
        $proxy_headers,
        $request->getContent(TRUE),
      );
      $proxy_request = $this->modifyProxyRequest($proxy_request, $searchstax_ui_kit_app, $endpoint);

      $proxy_response = $this->httpClient->send($proxy_request, ['http_errors' => FALSE]);

      return new Response(
        $proxy_response->getBody(),
        $proxy_response->getStatusCode(),
        $proxy_response->getHeaders(),
      );
    }
    catch (HttpException $e) {
      $data['error'] = $e->getMessage();
      return new JsonResponse($data, $e->getStatusCode());
    }
    // Since GuzzleException is an interface, IDEs might complain that it is not
    // being caught if we'd just catch \Exception.
    catch (\Exception | GuzzleException $e) {
      // @todo Remove once we depend on Drupal 10.1+.
      if (method_exists(Error::class, 'logException')) {
        Error::logException($this->logger, $e);
      }
      else {
        /* @noinspection PhpUndefinedFunctionInspection */
        watchdog_exception('searchstax_ui_kit', $e);
      }
      return new JsonResponse(['error' => 'An internal error occurred.'], 500);
    }
  }

  /**
   * Retrieves a specific SearchStax app endpoint.
   *
   * @param \Drupal\searchstax_ui_kit\AppInterface $app
   *   The app.
   * @param string $endpoint
   *   The identifier of the endpoint. One of the keys of self::ENDPOINTS.
   *
   * @return string
   *   The URL of the endpoint.
   *
   * @throws NotFoundHttpException
   *   Thrown in case the endpoint is unknown or was not configured.
   *
   * @see self::ENDPOINTS
   */
  protected function getEndpointUrl(AppInterface $app, string $endpoint): string {
    if (!empty(self::ENDPOINTS[$endpoint]['url_property'])) {
      $url = $app->get(self::ENDPOINTS[$endpoint]['url_property']);
      if ($url) {
        return $url;
      }
    }
    throw new NotFoundHttpException('Not Found');
  }

  /**
   * Appends a query string to a URL.
   *
   * @param UriInterface $url
   *   The old URL.
   * @param string $query_string
   *   The query string to append. Has to be properly URL-encoded.
   *
   * @return UriInterface
   *   The modified URL.
   */
  protected function addQueryStringToUri(UriInterface $url, string $query_string): UriInterface {
    $old_query_string = $url->getQuery();
    if ($old_query_string === '') {
      $new_query_string = $query_string;
    }
    else {
      $new_query_string = "$old_query_string&{$query_string}";
    }
    return $url->withQuery($new_query_string);
  }

  /**
   * Modifies the proxy request according to the endpoint.
   *
   * @param Psr7Request $request
   *   The request.
   * @param AppInterface $app
   *   The SearchStax app.
   * @param string $endpoint
   *   The identifier of the endpoint. One of the keys of self::ENDPOINTS.
   *
   * @return Psr7Request
   *   The modified request.
   *
   * @throws \HttpResponseException
   *   Thrown in case the endpoint is unknown.
   */
  protected function modifyProxyRequest(
    Psr7Request $request,
    AppInterface $app,
    string $endpoint
  ): Psr7Request {
    switch ($endpoint) {

      case 'geocoding':
      case 'related_searches':
        $api_key = $app->get('relatedSearchesAPIKey');
        if ($api_key) {
          $prefix = $endpoint === 'geocoding' ? 'Token ' : '';
          $request = $request->withHeader('Authorization', "$prefix$api_key");
        }
        return $request;

      case 'search':
      case 'suggest':
      case 'question':
        $auth_type = $app->get('authType');
        $auth_value = $app->get('searchAuth');
        if ($auth_type && $auth_value) {
          $auth_type = ucfirst($auth_type);
          $request = $request->withHeader('Authorization', "$auth_type $auth_value");
        }
        return $request;

      default:
        throw new \HttpResponseException('Not Found', 404);

    }
  }

}
