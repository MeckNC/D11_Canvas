<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi_extras\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the JSON:API Extras config subscriber.
 *
 * @group jsonapi_extras
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
class ConfigSubscriberTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'file',
    'jsonapi',
    'jsonapi_extras',
    'serialization',
    'system',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['jsonapi_extras']);
  }

  /**
   * Tests that changing the path prefix rebuilds routes on the new container.
   */
  public function testPathPrefixChange(): void {
    $this->config('jsonapi_extras.settings')
      ->set('path_prefix', 'api')
      ->save();

    // The subscriber rebuilt the container, so read the routes from the new
    // one.
    $route = \Drupal::service('router.route_provider')->getRouteByName('jsonapi.resource_list');
    $this->assertSame('/api', $route->getPath());
  }

}
