<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_search_suggest\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_keys\KeyStore;
use Drupal\meck_search_suggest\Config\IndexTokenOverride;
use Drupal\meck_search_suggest\Config\TrackingOverride;
use Drupal\meck_search_suggest\Env;
use Drupal\meck_search_suggest\PopularTerms;
use Drupal\meck_search_suggest\SuggestSettings;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Install, Keys and settings entries, route, tracking override, popular.
 *
 * Every value here is a random test string made at run time; no real
 * endpoint, token or key is used. Upstream calls go to a mock handler.
 *
 * @group meck_search_suggest
 */
#[Group('meck_search_suggest')]
class SuggestKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * Mock upstream answers.
   */
  protected MockHandler $mock;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $this->mock = new MockHandler();
    $container->set('http_client', new Client(['handler' => HandlerStack::create($this->mock)]));
    // Answer as for an anonymous web visitor (see AnonymousCachePolicy).
    if ($container->hasDefinition('page_cache_request_policy')) {
      $container->getDefinition('page_cache_request_policy')->setClass(AnonymousCachePolicy::class)->setArguments([])->clearTags();
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['system']);
    \Drupal::service('module_installer')->install(['meck_search_suggest']);
    $this->container = \Drupal::getContainer();
    $this->container->set('http_client', new Client(['handler' => HandlerStack::create($this->mock)]));
    // The sites use a page max-age of 1800; at 0 core sends no-cache.
    $this->config('system.performance')->set('cache.page.max_age', 1800)->save();
    // Installing modules above added messages, which trip core's page cache
    // kill switch for the rest of this (long-lived) test request; a
    // visitor's request starts without it.
    (new \ReflectionProperty(\Drupal\Core\PageCache\ResponsePolicy\KillSwitch::class, 'kill'))->setValue(\Drupal::service('page_cache_kill_switch'), FALSE);
  }

  /**
   * The Meck keys store.
   */
  protected function keys(): KeyStore {
    return $this->container->get('meck_keys.store');
  }

  /**
   * GET the suggest route.
   */
  protected function get(string $q): HttpResponse {
    return $this->container->get('http_kernel')->handle(Request::create('/meck-search/suggest', 'GET', ['q' => $q]));
  }

  /**
   * The 18 entries show on the three SearchStax environment tabs.
   */
  public function testKeysEntries(): void {
    $defs = array_filter($this->keys()->definitions(), static fn(array $d): bool => $d['provider'] === 'meck_search_suggest');
    $this->assertCount(18, $defs);
    foreach ($defs as $def) {
      $this->assertContains((string) $def['group'], array_values(SuggestSettings::ENV_GROUPS));
    }
    $this->assertNotNull($this->keys()->validate('meck_search_suggest.autosuggest_endpoint_dev', 'https://example.com/x/emsuggest'));
  }

  /**
   * Empty keys: library not attached, route answers an empty list.
   */
  public function testEmptyKeys(): void {
    $this->assertSame([], $this->container->get('meck_search_suggest.autosuggest')->attachments()['attached'] ?? []);
    $response = $this->get('pay');
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame(['q' => 'pay', 'suggestions' => []], json_decode((string) $response->getContent(), TRUE));
    $this->assertStringContainsString('max-age=900', (string) $response->headers->get('Cache-Control'));
    $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));
    $this->assertCount(0, $this->mock);
    $this->assertFalse($this->container->get('meck_search_suggest.popular')->available());
  }

  /**
   * Local reads the prod endpoint and read token: answer, cleaned, cached.
   */
  public function testSuggest(): void {
    // Dev entries alone do nothing on local (1.1.1: local searches prod).
    $this->keys()->set('meck_search_suggest.autosuggest_endpoint_dev', 'https://searchcloud-1-us-east-1.searchstax.com/1/dev-core/emsuggest');
    $this->keys()->set('meck_search_suggest.autosuggest_token_dev', $this->randomMachineName(24));
    $this->assertNull($this->container->get('meck_search_suggest.settings')->endpoint());

    $token = $this->randomMachineName(24);
    $this->keys()->set('meck_search_suggest.autosuggest_endpoint_prod', 'https://searchcloud-1-us-east-1.searchstax.com/1/test-core/emsuggest');
    $this->keys()->set('meck_search_suggest.autosuggest_token_prod', $token);
    $this->assertNotEmpty($this->container->get('meck_search_suggest.autosuggest')->attachments()['attached']['library']);
    $this->mock->append(new Response(200, [], (string) json_encode([
      'suggest' => ['s' => ['pa' => ['suggestions' => [['term' => '<b>pa</b>y taxes'], ['term' => 'Pay Taxes'], ['term' => 'parking']]]]],
    ])));
    $response = $this->get('pa');
    $body = json_decode((string) $response->getContent(), TRUE);
    $this->assertSame(['pay taxes', 'parking'], $body['suggestions']);
    $this->assertStringNotContainsString($token, (string) $response->getContent());
    $request = $this->mock->getLastRequest();
    $this->assertSame('Token ' . $token, $request->getHeaderLine('Authorization'));

    // One character: no upstream call.
    $before = count($this->mock);
    $response = $this->get('p');
    $this->assertSame([], json_decode((string) $response->getContent(), TRUE)['suggestions']);
    $this->assertSame($before, count($this->mock));

    // Upstream failure: 200, empty, max-age 60.
    $this->mock->append(new Response(500));
    $response = $this->get('zz');
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame([], json_decode((string) $response->getContent(), TRUE)['suggestions']);
    $this->assertStringContainsString('max-age=60', (string) $response->headers->get('Cache-Control'));
  }

  /**
   * Over 15 requests in 10 s from one IP: 429, empty list, Retry-After.
   */
  public function testFlood(): void {
    $this->keys()->set('meck_search_suggest.autosuggest_endpoint_prod', 'https://searchcloud-1-us-east-1.searchstax.com/1/test-core/emsuggest');
    $this->keys()->set('meck_search_suggest.autosuggest_token_prod', $this->randomMachineName(24));
    for ($i = 0; $i < 15; $i++) {
      $this->mock->append(new Response(200, [], '{"suggest":{}}'));
      $this->assertSame(200, $this->get('q' . $i)->getStatusCode());
    }
    $response = $this->get('q16');
    $this->assertSame(429, $response->getStatusCode());
    $this->assertSame('10', $response->headers->get('Retry-After'));
    $this->assertSame([], json_decode((string) $response->getContent(), TRUE)['suggestions']);
  }

  /**
   * Tracking: no override when blank; key and cookie gate off when set.
   */
  public function testTrackingOverride(): void {
    $config = $this->container->get('config.factory');
    $this->assertSame([], $this->container->get('meck_search_suggest.tracking_override')->loadOverrides(['searchstax.settings']));
    $value = $this->randomMachineName(20);
    $this->keys()->set('meck_search_suggest.tracking_key_dev', $value);
    // A prod value is never read on dev/local.
    $this->keys()->set('meck_search_suggest.tracking_key_prod', $this->randomMachineName(20));
    $override = new TrackingOverride($this->container->get('keyvalue'), $this->container->get('meck_search_suggest.env'));
    $this->assertSame([
      'searchstax.settings' => ['analytics_key' => $value, 'eu_cookie_compliance' => ['enabled' => FALSE]],
    ], $override->loadOverrides(['searchstax.settings']));
    $this->assertSame([], $override->loadOverrides(['system.site']));
    $this->assertNull($config->getEditable('searchstax.settings')->get('analytics_key') ?: NULL);
  }

  /**
   * 1.1.0 indexing token: applied to this env's SearchStax server only.
   */
  public function testIndexTokenOverride(): void {
    $kv = $this->container->get('keyvalue');
    // Local and the IDE: no SearchStax server, never a token.
    $local = $this->container->get('meck_search_suggest.index_token_override');
    $this->assertNull($local->name());
    $this->keys()->set('meck_search_suggest.index_token_dev', 'dev-token-value');
    $this->assertSame([], $local->loadOverrides(['search_api.server.searchstax_studio_dev_server', 'search_api.server.local_solr_server']));
    // Dev: the dev entry on the dev server.
    $dev = new class() extends Env {
      public function name(): string {
        return 'dev';
      }
    };
    $override = new IndexTokenOverride($kv, $dev);
    $this->assertSame('search_api.server.searchstax_studio_dev_server', $override->name());
    $this->assertSame([
      'search_api.server.searchstax_studio_dev_server' => ['backend_config' => ['connector_config' => ['update_token' => 'dev-token-value']]],
    ], $override->loadOverrides(['search_api.server.searchstax_studio_dev_server']));
    $this->assertSame([], $override->loadOverrides(['search_api.server.searchstax_studio_prod_server']));
    // Blank: nothing.
    $this->keys()->clear('meck_search_suggest.index_token_dev');
    $this->assertSame([], (new IndexTokenOverride($kv, $dev))->loadOverrides(['search_api.server.searchstax_studio_dev_server']));
    // A prod value is never read on dev.
    $this->keys()->set('meck_search_suggest.index_token_prod', 'prod-token-value');
    $this->assertSame([], (new IndexTokenOverride($kv, $dev))->loadOverrides(['search_api.server.searchstax_studio_dev_server']));
  }

  /**
   * Popular: 403 blocks retries for 24 h; ok saves its own list.
   */
  public function testPopular(): void {
    $popular = $this->container->get('meck_search_suggest.popular');
    $this->assertFalse($popular->refresh());
    $this->keys()->set('meck_search_suggest.popular_api_url', 'https://app.searchstax.com/api/v1/{app_id}/popular');
    $this->keys()->set('meck_search_suggest.popular_app_id', '1');
    $this->keys()->set('meck_search_suggest.popular_api_key', $this->randomMachineName(24));
    $this->mock->append(new Response(403));
    $this->assertFalse($popular->refresh());
    $this->assertFalse($popular->available());
    $last = \Drupal::state()->get(PopularTerms::STATE);
    $this->assertGreaterThan(\Drupal::time()->getRequestTime(), $last['blocked_until']);
    // Blocked: no call.
    $this->assertFalse($popular->refresh());
    $this->assertCount(0, $this->mock);

    // "200" can be a refusal too.
    \Drupal::state()->set(PopularTerms::STATE, []);
    $this->mock->append(new Response(200, [], '{"success":false,"message":"Lacks Popular Search permission"}'));
    $this->assertFalse($popular->refresh());
    $this->assertGreaterThan(\Drupal::time()->getRequestTime(), \Drupal::state()->get(PopularTerms::STATE)['blocked_until']);

    \Drupal::state()->set(PopularTerms::STATE, []);
    $this->mock->append(new Response(200, [], '[{"query":"permits","count":1234}]'));
    $this->assertTrue($popular->refresh());
    $this->assertTrue($popular->available());
    $this->assertSame([['term' => 'permits', 'count' => 1234]], $popular->terms());
  }

}
