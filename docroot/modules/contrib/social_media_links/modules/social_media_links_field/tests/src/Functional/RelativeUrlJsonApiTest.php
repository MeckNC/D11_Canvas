<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links_field\Functional;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Url;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\Tests\BrowserTestBase;
use GuzzleHttp\RequestOptions;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\ResponseInterface;

/**
 * Tests that JSON:API does not accept a full URL for a prefixed platform.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class RelativeUrlJsonApiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'basic_auth',
    'entity_test',
    'jsonapi',
    'social_media_links_field',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The user sending the requests.
   *
   * @var \Drupal\user\Entity\User
   */
  private $account;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    FieldStorageConfig::create([
      'field_name' => 'social',
      'entity_type' => 'entity_test',
      'type' => 'social_media_links_field',
    ])->save();
    FieldConfig::create([
      'field_name' => 'social',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
      'settings' => ['iconset' => 'fontawesome:2x', 'platforms' => []],
    ])->save();

    $this->config('jsonapi.settings')->set('read_only', FALSE)->save();
    $this->account = $this->drupalCreateUser(['administer entity_test content']);
    $this->rebuildAll();
  }

  /**
   * Tests creating an entity through JSON:API.
   */
  public function testPost(): void {
    $response = $this->post([
      'platform_values' => [
        'twitter' => ['value' => 'https://twitter.com/drupal'],
      ],
    ]);
    $this->assertSame(422, $response->getStatusCode());
    $this->assertStringContainsString('You should enter only the relative part', (string) $response->getBody());

    $response = $this->post(['platform' => 'twitter', 'value' => 'https://twitter.com/drupal']);
    $this->assertSame(422, $response->getStatusCode());
    $this->assertStringContainsString('You should enter only the relative part', (string) $response->getBody());

    // The contact platform generates its URL prefix, which must not break the
    // response with leaked cacheability metadata.
    $values = [
      'twitter' => ['value' => 'drupal'],
      'contact' => ['value' => 'contact'],
      'website' => ['value' => 'https://www.drupal.org'],
    ];
    $response = $this->post(['platform_values' => $values]);
    $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());
    $document = Json::decode((string) $response->getBody());
    $entity = EntityTest::load($document['data']['attributes']['drupal_internal__id']);
    $this->assertSame($values, $entity->get('social')->first()->get('platform_values')->getValue());
  }

  /**
   * Sends a POST request creating a test entity.
   *
   * @param array $item
   *   The value of the social media links field.
   *
   * @return \Psr\Http\Message\ResponseInterface
   *   The response.
   */
  private function post(array $item): ResponseInterface {
    $url = Url::fromUri('base:/jsonapi/entity_test/entity_test')->setAbsolute()->toString();
    return $this->getHttpClient()->request('POST', $url, [
      RequestOptions::HTTP_ERRORS => FALSE,
      RequestOptions::AUTH => [$this->account->getAccountName(), $this->account->passRaw],
      RequestOptions::HEADERS => [
        'Accept' => 'application/vnd.api+json',
        'Content-Type' => 'application/vnd.api+json',
      ],
      RequestOptions::BODY => Json::encode([
        'data' => [
          'type' => 'entity_test--entity_test',
          'attributes' => [
            'name' => 'Test',
            'social' => $item,
          ],
        ],
      ]),
    ]);
  }

}
