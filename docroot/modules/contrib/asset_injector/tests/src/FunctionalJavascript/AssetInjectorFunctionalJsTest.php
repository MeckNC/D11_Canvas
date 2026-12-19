<?php

declare(strict_types=1);

namespace Drupal\Tests\asset_injector\FunctionalJavascript;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\asset_injector\Entity\AssetInjectorCss;
use Drupal\asset_injector\Entity\AssetInjectorJs;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;

/**
 * Tests the general Asset Injector functionality.
 */
#[Group('asset_injector')]
#[RunTestsInSeparateProcesses]
final class AssetInjectorFunctionalJsTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['asset_injector', 'test_page_test'];

  /**
   * {@inheritdoc}
   */
  protected $failOnJavascriptConsoleErrors = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->config('system.site')->set('page.front', '/test-page')->save();
  }

  /**
   * Tests whether injected JS works correctly.
   */
  public function testInjectedJs() {
    // Create a disabled JS injector that marks the front page when it runs.
    AssetInjectorJs::create([
      'type' => 'asset_injector_js',
      'id' => 'test_js',
      'label' => 'test_js',
      'status' => FALSE,
      'code' => "document.documentElement.setAttribute('data-asset-injector-test', 'loaded');",
      'conditions' => [
        'request_path' => [
          'id' => 'request_path',
          'negate' => FALSE,
          'pages' => '<front>',
        ],
      ],
    ])->save();
    $script = "document.documentElement.getAttribute('data-asset-injector-test') === 'loaded'";

    // A disabled injector must not run.
    $this->drupalGet('<front>');
    $this->assertFalse($this->getSession()->evaluateScript($script));

    AssetInjectorJs::load('test_js')->enable()->save();

    // The request path condition keeps it off other pages.
    $this->drupalGet('/admin');
    $this->assertFalse($this->getSession()->evaluateScript($script));

    // It runs on the front page.
    $this->drupalGet('<front>');
    $this->assertJsCondition($script);
  }

  /**
   * Tests whether injected CSS works correctly.
   */
  public function testInjectedCss() {
    // Create a new CSS injector and set an alert for the front page.
    AssetInjectorCss::create([
      'type' => 'asset_injector_css',
      'id' => 'test_css',
      'label' => 'test_css',
      'status' => TRUE,
      'code' => 'body {background-color: #000000 !important;}',
      'conditions' => [
        'request_path' => [
          'id' => 'request_path',
          'negate' => FALSE,
          'pages' => '<front>',
        ],
      ],
    ])->save();
    $script = "(function(){
        return window.getComputedStyle(document.body, null).getPropertyValue('background-color') === 'rgb(0, 0, 0)';
    })();";
    // Go to a page that should not have been modified and check the CSS.
    $this->drupalGet('/admin');
    $this->assertFalse($this->getSession()->evaluateScript($script));
    // Go to the front page and see if the CSS is modified.
    $this->drupalGet('<front>');
    $this->assertTrue($this->getSession()->evaluateScript($script));
    // Disable the injector and check that the CSS is gone.
    AssetInjectorCss::load('test_css')->disable()->save();
    $this->drupalGet('<front>');
    $this->assertFalse($this->getSession()->evaluateScript($script));
  }

}
