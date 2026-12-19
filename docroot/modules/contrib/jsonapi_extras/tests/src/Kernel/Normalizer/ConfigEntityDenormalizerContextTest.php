<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi_extras\Kernel\Normalizer;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Tests\jsonapi\Kernel\JsonapiKernelTestBase;
use Drupal\jsonapi_extras\ResourceType\ConfigurableResourceType;
use Drupal\jsonapi_extras_test\ContextRecorderEnhancer;

/**
 * Ensures enhancers receive field context when denormalizing config input.
 *
 * @coversDefaultClass \Drupal\jsonapi_extras\Normalizer\ConfigEntityDenormalizer
 * @group jsonapi_extras
 *
 * @see https://www.drupal.org/project/jsonapi_extras/issues/3541582
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
class ConfigEntityDenormalizerContextTest extends JsonapiKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'jsonapi',
    'jsonapi_extras',
    'jsonapi_extras_test',
    'serialization',
    'system',
    'user',
  ];

  /**
   * The enhancer receives entity_type, bundle and field_name for the field.
   *
   * @covers ::prepareInput
   */
  public function testEnhancerReceivesContext(): void {
    $enhancer = new ContextRecorderEnhancer([], 'context_recorder', []);

    // Stub the resource type: prepareInput() only needs identity metadata and
    // an enhancer for the field. This deliberately avoids the enhancer plugin
    // manager so the test targets the denormalizer logic in isolation. Unlike
    // the content path, the config path has no field storage definitions, so
    // there is no single- vs multi-value branching to exercise.
    $resource_type = $this->createStub(ConfigurableResourceType::class);
    $resource_type->method('getEntityTypeId')->willReturn('jsonapi_resource_config');
    $resource_type->method('getBundle')->willReturn('jsonapi_resource_config');
    $resource_type->method('getInternalName')->willReturnArgument(0);
    $resource_type->method('getFieldEnhancer')->willReturn($enhancer);

    $denormalizer = $this->container->get('serializer.normalizer.config_entity.jsonapi_extras');
    $method = new \ReflectionMethod($denormalizer, 'prepareInput');
    $method->invoke($denormalizer, [
      'field_config' => ['value' => 'example'],
    ], $resource_type);

    $this->assertArrayHasKey('field_config', $enhancer->received, 'Enhancer was invoked for the config field.');
    $this->assertSame([
      'entity_type' => 'jsonapi_resource_config',
      'bundle' => 'jsonapi_resource_config',
      'field_name' => 'field_config',
    ], $enhancer->received['field_config']);
  }

}
