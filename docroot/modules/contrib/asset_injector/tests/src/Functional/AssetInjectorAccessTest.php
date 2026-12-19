<?php

namespace Drupal\Tests\asset_injector\Functional;

use Drupal\asset_injector\Entity\AssetInjectorJs;
use Drupal\Component\Serialization\Json;
use Drupal\Core\Url;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that asset entities are not exposed to users without permission.
 *
 * @package Drupal\Tests\asset_injector\Functional
 */
#[Group('asset_injector')]
#[RunTestsInSeparateProcesses]
class AssetInjectorAccessTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Modules to install.
   *
   * @var array
   */
  protected static $modules = ['asset_injector', 'jsonapi', 'serialization'];

  /**
   * The test asset.
   *
   * @var \Drupal\asset_injector\Entity\AssetInjectorJs
   */
  protected $asset;

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    parent::setUp();

    $this->asset = AssetInjectorJs::create([
      'id' => 'access_test',
      'label' => 'Access test',
      'code' => 'var accessTest;',
      'conditions' => [
        'request_path' => [
          'id' => 'request_path',
          'pages' => '/admin/internal-dashboard',
          'negate' => TRUE,
        ],
      ],
    ]);
    $this->asset->save();
  }

  /**
   * Tests the asset is attached but not viewable without permission.
   */
  public function testViewAccess() {
    $anonymous = \Drupal::entityTypeManager()
      ->getStorage('user')
      ->load(0);
    $this->assertFalse($this->asset->access('view', $anonymous));

    $account = $this->drupalCreateUser();
    $this->assertFalse($this->asset->access('view', $account));

    $admin = $this->drupalCreateUser(['administer js assets injector']);
    $this->assertTrue($this->asset->access('view', $admin));

    // The asset is still attached to pages for users without permission.
    $this->drupalGet('<front>');
    $this->assertSession()->responseContains('asset_injector/js/access_test-');

    // JSON:API must not expose the asset to users without permission.
    $url = Url::fromUri('base:/jsonapi/asset_injector_js/asset_injector_js');
    foreach ([NULL, $account] as $user) {
      if ($user) {
        $this->drupalLogin($user);
      }
      $response = Json::decode($this->drupalGet($url, [
        'headers' => ['Accept' => 'application/vnd.api+json'],
      ]));
      $this->assertEmpty($response['data'] ?? []);
      $this->assertSession()->responseNotContains('var accessTest;');
      $this->assertSession()->responseNotContains('/admin/internal-dashboard');
    }
  }

}
