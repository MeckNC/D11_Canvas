<?php

namespace Drupal\Tests\searchstax_ui_kit\Functional;

use Drupal\Core\Url;
use Drupal\searchstax_ui_kit\AppInterface;
use Drupal\searchstax_ui_kit\Entity\App;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\searchstax\Functional\TestAssertionsTrait;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests creating, viewing, editing and deleting of apps via the admin UI.
 *
 * @group searchstax
 */
#[RunTestsInSeparateProcesses]
#[Group('searchstax')]
class AppCrudAdminUiTest extends BrowserTestBase {

  use TestAssertionsTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'searchstax_ui_kit',
  ];

  /**
   * The admin user used for this test.
   */
  protected UserInterface $adminUser;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Add the Local Tasks and Local Actions blocks to enable normal navigation.
    $settings = [
      'theme' => 'stark',
      'region' => 'help',
    ];
    $this->placeBlock('local_tasks_block', $settings);
    $this->placeBlock('local_actions_block', $settings);

    $this->adminUser = $this->drupalCreateUser(['administer site configuration']);
  }

  /**
   * Tests creating, viewing, editing and deleting of apps via the admin UI.
   */
  public function testAppCrudAdminUi(): void {
    $this->drupalLogin($this->adminUser);

    $assert = $this->assertSession();
    $this->drupalGet('/admin/config/search/searchstax-ui-kit');
    $assert->pageTextContains('There are no SearchStax apps yet.');

    $this->clickLink('Add app');
    $assert->pageTextContains('Add SearchStax app');

    $this->submitForm([
      'label' => 'Test app',
      'id' => 'test_app',
      'status' => TRUE,
      'model' => 'test1',
      'searchURL' => 'https://searchcloud-2-us-east-1.searchstax.com/12345/test_app-123/emselect',
      'suggesterURL' => 'https://searchcloud-2-us-east-1.searchstax.com/12345/test_app-123_suggester/emsuggest',
      'authType' => 'token',
      'searchAuth_basic_user' => '',
      'searchAuth_basic_password' => '',
      'searchAuth_token' => '12345abcde',
      'analyticsBaseUrl' => 'https://analytics-us.searchstax.com',
      'trackApiKey' => '0987654321test',
      'relatedSearchesURL' => 'https://app.searchstax.com/api/v1/123/related-search/',
      'relatedSearchesAPIKey' => '24680foobar',
      'questionURL' => 'https://search-ai-us.searchstax.com/api/v1/123/answer/',
      'geocodingURL' => 'https://geocoding.searchstax.com/forward?app_id=123',
    ], 'Save');
    $assert->pageTextContains('The app was successfully saved.');
    $assert->pageTextContains('Test app');
    $assert->pageTextContains('App is enabled');
    $assert->pageTextContains('Proxy endpoints are available for this app.');

    $app = App::load('test_app');
    $this->assertInstanceOf(AppInterface::class, $app);
    $expected = [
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
      'questionURL' => 'https://search-ai-us.searchstax.com/api/v1/123/answer/',
      'geocodingURL' => 'https://geocoding.searchstax.com/forward?app_id=123',
    ];
    $actual = array_intersect_key($app->toArray(), $expected);
    $this->assertEquals($expected, $actual);

    $proxy_json = $assert->elementExists('css', '#edit-proxy > pre')->getText();
    $parsed_proxy_json = json_decode($proxy_json, TRUE, 512, JSON_THROW_ON_ERROR);
    $url = Url::fromRoute(
      'searchstax_ui_kit.proxy_request',
      ['searchstax_ui_kit_app' => 'test_app'],
    )
      ->setAbsolute();
    $this->assertEquals([
      'analyticsBaseUrl' => 'https://analytics-us.searchstax.com',
      'trackApiKey' => '0987654321test',
      'searchURL' => $url->setRouteParameter('endpoint', 'search')->toString(),
      'suggesterURL' => $url->setRouteParameter('endpoint', 'suggest')->toString(),
      'relatedSearchesURL' => $url->setRouteParameter('endpoint', 'related_searches')->toString(),
      'questionURL' => $url->setRouteParameter('endpoint', 'question')->toString(),
      'geocodingURL' => $url->setRouteParameter('endpoint', 'geocoding')->toString(),
    ], $parsed_proxy_json);

    $raw_json = $assert->elementExists('css', '#edit-raw > pre')->getText();
    $magic_langcode = "(drupalSettings && drupalSettings.path && drupalSettings.path.currentLanguage) || 'en'";
    $this->assertStringContainsString($magic_langcode, $raw_json);
    $raw_json = str_replace($magic_langcode, '"###LANGUAGE###"', $raw_json);
    $parsed_raw_json = json_decode($raw_json, TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertEquals([
      'model' => 'test1',
      'language' => '###LANGUAGE###',
      'searchURL' => 'https://searchcloud-2-us-east-1.searchstax.com/12345/test_app-123/emselect',
      'suggesterURL' => 'https://searchcloud-2-us-east-1.searchstax.com/12345/test_app-123_suggester/emsuggest',
      'authType' => 'token',
      'searchAuth' => '12345abcde',
      'analyticsBaseUrl' => 'https://analytics-us.searchstax.com',
      'trackApiKey' => '0987654321test',
      'relatedSearchesURL' => 'https://app.searchstax.com/api/v1/123/related-search/',
      'relatedSearchesAPIKey' => '24680foobar',
      'questionURL' => 'https://search-ai-us.searchstax.com/api/v1/123/answer/',
      'geocodingURL' => 'https://geocoding.searchstax.com/forward?app_id=123',
    ], $parsed_raw_json);

    $this->drupalGet('/admin/config/search/searchstax-ui-kit');
    $assert->pageTextNotContains('There are no SearchStax apps yet.');
    $assert->pageTextContains('Test app');

    $this->clickLink('Disable');
    $this->submitForm([], 'Disable');
    $assert->pageTextContains('The SearchStax app Test app has been disabled.');

    $this->assertStringEndsWith('/admin/config/search/searchstax-ui-kit', $this->getUrl());
    $this->clickLink('Test app');
    $assert->pageTextContains('App is disabled');
    $assert->pageTextContains('The proxy endpoints for this app are not available.');
    $assert->elementNotExists('css', '#edit-proxy > pre');

    $this->clickLink('Enable');
    $assert->pageTextContains('The SearchStax app Test app has been enabled.');
    $assert->pageTextContains('App is enabled');

    $this->clickLink('Edit');
    $input = $assert->elementExists('css', 'input[name="searchAuth_basic_user"]');
    $this->assertEquals('', $input->getValue());
    $input = $assert->elementExists('css', 'input[name="searchAuth_basic_password"]');
    $this->assertEquals('', $input->getValue());
    $input = $assert->elementExists('css', 'input[name="searchAuth_token"]');
    $this->assertEquals('12345abcde', $input->getValue());
    $this->submitForm([
      'authType' => 'basic',
      'searchAuth_basic_user' => 'app1084',
      'searchAuth_basic_password' => '123456',
      'searchAuth_token' => '12345abcde',
    ], 'Save');
    $assert->pageTextContains('The app was successfully saved.');

    $app = App::load('test_app');
    $this->assertInstanceOf(AppInterface::class, $app);
    $expected = [
      'label' => 'Test app',
      'id' => 'test_app',
      'status' => TRUE,
      'model' => 'test1',
      'searchURL' => 'https://searchcloud-2-us-east-1.searchstax.com/12345/test_app-123/emselect',
      'suggesterURL' => 'https://searchcloud-2-us-east-1.searchstax.com/12345/test_app-123_suggester/emsuggest',
      'authType' => 'basic',
      'searchAuth' => 'YXBwMTA4NDoxMjM0NTY=',
      'analyticsBaseUrl' => 'https://analytics-us.searchstax.com',
      'trackApiKey' => '0987654321test',
      'relatedSearchesURL' => 'https://app.searchstax.com/api/v1/123/related-search/',
      'relatedSearchesAPIKey' => '24680foobar',
      'questionURL' => 'https://search-ai-us.searchstax.com/api/v1/123/answer/',
      'geocodingURL' => 'https://geocoding.searchstax.com/forward?app_id=123',
    ];
    $actual = array_intersect_key($app->toArray(), $expected);
    $this->assertEquals($expected, $actual);

    $this->clickLink('Edit');
    $input = $assert->elementExists('css', 'input[name="searchAuth_basic_user"]');
    $this->assertEquals('app1084', $input->getValue());
    $input = $assert->elementExists('css', 'input[name="searchAuth_basic_password"]');
    $this->assertEquals('123456', $input->getValue());
    $input = $assert->elementExists('css', 'input[name="searchAuth_token"]');
    $this->assertEquals('', $input->getValue());
    $this->clickLink('Delete');
    $this->submitForm([], 'Delete');
    $assert->pageTextContains('The SearchStax app Test app has been deleted.');

    $this->assertStringEndsWith('/admin/config/search/searchstax-ui-kit', $this->getUrl());
    $assert->pageTextContains('There are no SearchStax apps yet.');
  }

}
