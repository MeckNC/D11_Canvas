<?php

namespace Drupal\Tests\jsonapi_defaults\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Tests\jsonapi_extras\Functional\JsonApiExtrasFunctionalTestBase;
use Drupal\jsonapi_extras\Entity\JsonapiResourceConfig;

/**
 * Tests that default includes are applied to cached requests as well.
 *
 * The jsonapi_defaults_include_test module records the request's "include"
 * argument in a response header on the RESPONSE event, emulating such a module
 * without depending on it.
 *
 * @group jsonapi_extras
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
class JsonApiDefaultsIncludeCacheTest extends JsonApiExtrasFunctionalTestBase {

  /**
   * The response header exposing the request include argument.
   */
  const INCLUDE_HEADER = 'X-Jsonapi-Defaults-Include';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'jsonapi_defaults',
    'jsonapi_defaults_include_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Disable the internal Page Cache so the response served on a cache hit
    // comes from Dynamic Page Cache, which re-runs the request pipeline (and
    // thus response subscribers) instead of returning a fully rendered page.
    // This mirrors a typical decoupled setup.
    \Drupal::service('module_installer')->uninstall(['page_cache']);
    $this->resetAll();
  }

  /**
   * {@inheritdoc}
   */
  protected static function overrideResources() {
    JsonapiResourceConfig::create([
      'id' => 'node--article',
      'third_party_settings' => [
        'jsonapi_defaults' => [
          'default_include' => ['tags'],
        ],
      ],
      'disabled' => FALSE,
      'path' => 'articles',
      'resourceType' => 'articles',
      'resourceFields' => [
        'field_tags' => [
          'fieldName' => 'field_tags',
          'publicName' => 'tags',
          'enhancer' => ['id' => ''],
          'disabled' => FALSE,
        ],
      ],
    ])->save();
  }

  /**
   * The default include must be present on the request for cached responses.
   */
  public function testDefaultIncludeSurvivesCache() {
    $this->createDefaultContent(1, 3, TRUE, TRUE, static::IS_NOT_MULTILINGUAL);

    // First request is a cache miss: the default include is applied to the
    // request and visible to response subscribers.
    $this->drupalGet('/api/articles');
    $this->assertSession()->responseHeaderEquals('X-Drupal-Dynamic-Cache', 'MISS');
    $this->assertSession()->responseHeaderEquals(self::INCLUDE_HEADER, 'tags');

    // Second request is a cache hit: the controller does not run, but the
    // default include must still be present on the request.
    $this->drupalGet('/api/articles');
    $this->assertSession()->responseHeaderEquals('X-Drupal-Dynamic-Cache', 'HIT');
    $this->assertSession()->responseHeaderEquals(self::INCLUDE_HEADER, 'tags');
  }

}
