<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_search_suggest\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\meck_search_suggest\Env;
use Drupal\meck_search_suggest\SuggestSettings;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The 15 Keys and settings entries (lock section 4) and their checks.
 *
 * @group meck_search_suggest
 */
#[Group('meck_search_suggest')]
class SuggestSettingsTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);
  }

  /**
   * Ids, SearchStax's labels, secret flags, and one tab per environment.
   */
  public function testDefinitions(): void {
    $defs = SuggestSettings::definitions();
    $expected = [
      'meck_search_suggest.autosuggest_endpoint_dev' => ['Auto-Suggest API (Dev)', FALSE, 'dev'],
      'meck_search_suggest.autosuggest_token_dev' => ['Read Only token (Dev)', TRUE, 'dev'],
      'meck_search_suggest.index_token_dev' => ['Read & Write token (Dev)', TRUE, 'dev'],
      'meck_search_suggest.tracking_key_dev' => ['Tracking Key (Dev)', TRUE, 'dev'],
      'meck_search_suggest.search_endpoint_dev' => ['Search API (Dev)', FALSE, 'dev'],
      'meck_search_suggest.autosuggest_endpoint_stage' => ['Auto-Suggest API (Stage)', FALSE, 'stage'],
      'meck_search_suggest.autosuggest_token_stage' => ['Read Only token (Stage)', TRUE, 'stage'],
      'meck_search_suggest.index_token_stage' => ['Read & Write token (Stage)', TRUE, 'stage'],
      'meck_search_suggest.tracking_key_stage' => ['Tracking Key (Stage)', TRUE, 'stage'],
      'meck_search_suggest.search_endpoint_stage' => ['Search API (Stage)', FALSE, 'stage'],
      'meck_search_suggest.autosuggest_endpoint_prod' => ['Auto-Suggest API (Prod)', FALSE, 'prod'],
      'meck_search_suggest.autosuggest_token_prod' => ['Read Only token (Prod)', TRUE, 'prod'],
      'meck_search_suggest.index_token_prod' => ['Read & Write token (Prod)', TRUE, 'prod'],
      'meck_search_suggest.tracking_key_prod' => ['Tracking Key (Prod)', TRUE, 'prod'],
      'meck_search_suggest.search_endpoint_prod' => ['Search API (Prod)', FALSE, 'prod'],
      'meck_search_suggest.popular_api_url' => ['Popular Searches Endpoint', FALSE, 'prod'],
      'meck_search_suggest.popular_app_id' => ['App ID', FALSE, 'prod'],
      'meck_search_suggest.popular_api_key' => ['Discovery API Key', TRUE, 'prod'],
    ];
    $this->assertSame(array_keys($expected), array_keys($defs));
    foreach ($expected as $id => [$title, $secret, $env]) {
      $this->assertSame($title, (string) $defs[$id]['title'], $id);
      $this->assertSame($secret, $defs[$id]['secret'], $id);
      $this->assertSame(SuggestSettings::ENV_GROUPS[$env], (string) $defs[$id]['group'], $id);
    }
    // The tabs sort Dev, Stage, Production by name.
    $groups = array_values(SuggestSettings::ENV_GROUPS);
    $sorted = $groups;
    sort($sorted);
    $this->assertSame($groups, $sorted);
  }

  /**
   * 1.2.0: the app ID can be read from the Popular Searches Endpoint.
   */
  public function testAppIdFromUrl(): void {
    $this->assertSame('8118', SuggestSettings::appIdFromUrl('https://app.searchstax.com/api/v1/8118/popular-search/'));
    $this->assertNull(SuggestSettings::appIdFromUrl('https://analytics2-us.searchstax.com/'));
  }

  /**
   * Validation rules; messages never repeat the value.
   */
  public function testValidate(): void {
    $ok = 'https://searchcloud-34-us-east-1.searchstax.com/12345/countydev-12686/emsuggest';
    $this->assertNull(SuggestSettings::validateEndpoint($ok));
    foreach ([
      'http://searchcloud-34-us-east-1.searchstax.com/1/c/emsuggest',
      'https://searchstax.com.evil.example/1/c/emsuggest',
      'https://searchcloud-34-us-east-1.searchstax.com/1/c/select',
      'https://user:pw@searchcloud-34-us-east-1.searchstax.com/1/c/emsuggest',
      'not a url secretvalue',
    ] as $bad) {
      $error = SuggestSettings::validateEndpoint($bad);
      $this->assertNotNull($error, $bad);
      $this->assertStringNotContainsString('secretvalue', $error);
      $this->assertStringNotContainsString('evil', $error);
    }
    $this->assertNull(SuggestSettings::validatePopularUrl('https://app.searchstax.com/api/v1/'));
    $this->assertNotNull(SuggestSettings::validatePopularUrl('https://app.searchstax.co/api'));
    $this->assertNotNull(SuggestSettings::validatePopularUrl('http://app.searchstax.com/api'));
    $this->assertNull(SuggestSettings::validateAppId('12694'));
    $this->assertNotNull(SuggestSettings::validateAppId('12a94'));
  }

  /**
   * Without the Acquia detector the env is local, which reads _dev.
   *
   * The auto-suggest entries follow the collection it searches (_prod).
   */
  public function testEnvFallback(): void {
    $env = new Env();
    if (!class_exists(Env::DETECTOR)) {
      $this->assertSame('local', $env->name());
    }
    $this->assertContains($env->suffix(), ['dev', 'stage', 'prod']);
    $this->assertSame('dev', Env::SUFFIX['local']);
    $this->assertSame(['local' => 'prod', 'dev' => 'dev', 'stage' => 'prod', 'prod' => 'prod'], Env::SEARCH_SUFFIX);
    $this->assertContains($env->searchSuffix(), ['dev', 'prod']);
  }

}
