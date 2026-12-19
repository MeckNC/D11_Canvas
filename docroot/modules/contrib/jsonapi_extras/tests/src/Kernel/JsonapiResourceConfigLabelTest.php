<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi_extras\Kernel;

use Drupal\Core\Entity\Controller\EntityController;
use Drupal\Core\Routing\RouteMatch;
use Drupal\KernelTests\KernelTestBase;
use Drupal\jsonapi_extras\Entity\JsonapiResourceConfig;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that JsonapiResourceConfig provides a runtime label.
 *
 * @group jsonapi_extras
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
class JsonapiResourceConfigLabelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'file',
    'jsonapi',
    'jsonapi_extras',
    'entity_test',
    'serialization',
    'user',
    'system',
    'text',
    'field',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
  }

  /**
   * Creates an unsaved resource config.
   */
  protected function createConfig(array $values = []): JsonapiResourceConfig {
    return JsonapiResourceConfig::create($values + [
      'id' => 'entity_test--entity_test',
      'disabled' => FALSE,
      'path' => 'entity_test/entity_test',
      'resourceType' => 'entity_test--entity_test',
      'resourceFields' => [],
    ]);
  }

  /**
   * Tests label() is non-empty without any stored label.
   */
  public function testLabelIsNotEmpty(): void {
    $this->assertSame('entity_test--entity_test', $this->createConfig()->label());
    // Falls back to the ID when there is no resource type.
    $config = $this->createConfig(['resourceType' => '']);
    $this->assertSame('entity_test--entity_test', $config->label());
  }

  /**
   * Tests the edit route title resolves without a form #title.
   */
  public function testEditTitleResolves(): void {
    $config = $this->createConfig();
    $config->save();
    $route = $this->container->get('router.route_provider')
      ->getRouteByName('entity.jsonapi_resource_config.edit_form');
    $this->assertNotEmpty($route->getDefault('_title_callback'));
    $title = $this->container->get('class_resolver')
      ->getInstanceFromDefinition(EntityController::class)
      ->editTitle(new RouteMatch('entity.jsonapi_resource_config.edit_form', $route, ['jsonapi_resource_config' => $config], ['jsonapi_resource_config' => 'entity_test--entity_test']));
    $this->assertNotEmpty((string) $title);
    $this->assertStringContainsString('entity_test--entity_test', (string) $title);
  }

  /**
   * Tests saving, loading and config import work without a label key.
   *
   * Guards against a regression of #3265286.
   */
  public function testSaveAndImportWithoutLabelKey(): void {
    $entity_type = $this->container->get('entity_type.manager')
      ->getDefinition('jsonapi_resource_config');
    $this->assertFalse($entity_type->hasKey('label'));
    $this->assertNotContains('label', $entity_type->get('config_export'));

    $this->createConfig()->save();
    $stored = $this->config('jsonapi_extras.jsonapi_resource_config.entity_test--entity_test')->get();
    $this->assertArrayNotHasKey('label', $stored);

    $storage = $this->container->get('entity_type.manager')->getStorage('jsonapi_resource_config');
    $storage->resetCache();
    $loaded = $storage->load('entity_test--entity_test');
    $this->assertSame('entity_test--entity_test', $loaded->label());

    // Round trip via the config importer storage mapping.
    $data = $stored;
    $data['path'] = 'changed/path';
    $storage->resetCache();
    $loaded = $storage->createFromStorageRecord($data);
    $this->assertNotEmpty($loaded->label());
    $this->assertSame('changed/path', $loaded->get('path'));
    $storage->updateFromStorageRecord($storage->load('entity_test--entity_test'), $data)->save();
    $storage->resetCache();
    $this->assertSame('changed/path', $storage->load('entity_test--entity_test')->get('path'));
  }

}
