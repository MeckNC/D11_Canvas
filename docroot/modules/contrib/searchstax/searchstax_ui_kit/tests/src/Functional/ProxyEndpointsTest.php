<?php

namespace Drupal\Tests\searchstax_ui_kit\Functional;

use Drupal\searchstax_test_mock_http\MockHttpTestTrait;
use Drupal\searchstax_ui_kit\AppInterface;
use Drupal\searchstax_ui_kit\Entity\App;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\searchstax\Functional\TestAssertionsTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests functionality of the proxy endpoints.
 *
 * @group searchstax
 */
#[RunTestsInSeparateProcesses]
#[Group('searchstax')]
class ProxyEndpointsTest extends BrowserTestBase {

  use MockHttpTestTrait;
  use TestAssertionsTrait;

  /**
   * The directory holding the mock HTTP requests and responses.
   */
  protected const DATA_DIR = __DIR__ . '/../../data';

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'dblog',
    'searchstax_test_mock_http',
    'searchstax_ui_kit',
  ];

  /**
   * The test app.
   */
  protected AppInterface $testApp;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->setDataDirectory(static::DATA_DIR);

    $this->testApp = App::create([
      'label' => 'Test app',
      'id' => 'test_app',
      'status' => TRUE,
      'model' => 'test1',
      'searchURL' => 'https://searchcloud-2-us-east-1.searchstax.com/12345/test_app-123/emselect',
      'suggesterURL' => 'https://searchcloud-2-us-east-1.searchstax.com/12345/test_app-123_suggester/emsuggest',
      'authType' => 'token',
      'searchAuth' => '12345abcde',
      'analyticsBaseUrl' => 'https://analytics-us.searchstax.com',
      'trackApiKey' => '0987654321test',
      'relatedSearchesURL' => 'https://app.searchstax.com/api/v1/123/related-search/',
      'relatedSearchesAPIKey' => '24680foobar',
      // Use the JSON endpoint since testing an event stream response would be a
      // bit of a pain.
      'questionURL' => 'https://search-ai-us.searchstax.com/api/v1/123/answer/json/',
      'geocodingURL' => 'https://geocoding.searchstax.com/forward?app_id=123',
    ]);
    $this->testApp->save();
  }

  /**
   * Tests functionality of the proxy endpoints.
   */
  public function testProxyEndpoints(): void {
    $this->sendProxyRequest('search', [
      'q' => 'foo',
      'fl' => 'bar',
    ], 'search-1');
    $this->sendProxyRequest('suggest', [
      'q' => 'foo',
    ], 'suggest-1');
    $this->sendProxyRequest('related_searches', [
      'search' => 'foo',
    ], 'related-searches-1');
    $this->sendProxyRequest('question', [
      'q' => 'What is foobar?',
    ], 'question-1');
    $this->sendProxyRequest('geocoding', [
      'location' => '95139',
      'components' => 'country:US',
    ], 'geocoding-1');

    // Try overriding of "model" and "language".
    $this->sendProxyRequest('search', [
      'q' => 'foo',
      'fl' => 'bar',
      'model' => 'test2',
      'language' => 'fr',
    ], 'search-2');

    // Change auth type to "Basic".
    $this->testApp->set('authType', 'basic');
    $this->testApp->set('searchAuth', 'YXBwMTA4NDoxMjM0NTY=');
    $this->testApp->save();

    $this->sendProxyRequest('search', [
      'q' => 'foo',
      'fl' => 'bar',
    ], 'search-3');

    // Remove the Related Searches endpoint.
    $this->testApp->set('relatedSearchesURL', '');
    $this->testApp->save();

    // The Related Searches endpoint should now return a 404, but should not log
    // a warning or error.
    $this->drupalGet("/searchstax-ui-kit/proxy-request/test_app/related_searches", [
      'query' => [
        'search' => 'foo',
      ],
    ]);
    $this->assertNoWarningsLogged();
    $this->assertSession()->statusCodeEquals(404);
    $body = $this->getSession()->getPage()->getContent();
    $response = static::jsonDecode($body);
    $this->assertEquals([
      'error' => 'Not Found',
    ], $response);
  }

  /**
   * Sends a request to a proxy endpoint.
   *
   * @param string $endpoint
   *   The endpoint to which to send.
   * @param array $query
   *   (optional) Query parameters to set.
   * @param string|null $expected_request
   *   (optional) The key of the expected mock HTTP request.
   *
   * @return array
   *   The JSON result returned by the endpoint.
   */
  protected function sendProxyRequest(
    string $endpoint,
    array $query = [],
    ?string $expected_request = NULL
  ): array {
    $this->drupalGet("/searchstax-ui-kit/proxy-request/test_app/$endpoint", [
      'query' => $query,
    ]);
    $this->assertNoWarningsLogged();
    $this->assertSession()->statusCodeEquals(200);
    $body = $this->getSession()->getPage()->getContent();
    $response = static::jsonDecode($body);
    if ($expected_request !== NULL) {
      $this->assertHttpRequests([$expected_request]);
      $expected_response = static::jsonDecode(file_get_contents(static::DATA_DIR
        . "/responses/$expected_request/body.json"));
      $this->assertEquals($expected_response, $response);
    }
    return $response;
  }

  /**
   * Decodes the given JSON string into an associative array.
   *
   * @param string $json
   *   The JSON string.
   *
   * @return mixed
   *   The decoded JSON.
   *
   * @throws \JsonException
   *   Thrown in case of invalid JSON or other problems.
   */
  protected static function jsonDecode(string $json) {
    return json_decode($json, TRUE, 512, JSON_THROW_ON_ERROR);
  }

}
