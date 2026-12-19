<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi_extras\Kernel\Normalizer;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Tests\jsonapi\Kernel\JsonapiKernelTestBase;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\jsonapi_extras\ResourceType\ConfigurableResourceType;
use Drupal\jsonapi_extras_test\ContextRecorderEnhancer;
use Drupal\node\Entity\NodeType;

/**
 * Ensures enhancers receive field context when denormalizing input.
 *
 * @coversDefaultClass \Drupal\jsonapi_extras\Normalizer\ContentEntityDenormalizer
 * @group jsonapi_extras
 *
 * @see https://www.drupal.org/project/jsonapi_extras/issues/3541582
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
class ContentEntityDenormalizerContextTest extends JsonapiKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'jsonapi',
    'jsonapi_extras',
    'jsonapi_extras_test',
    'node',
    'serialization',
    'system',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installSchema('node', ['node_access']);

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    // A single-cardinality field and a multi-cardinality field, so both
    // branches of prepareInput() are exercised.
    $this->createField('field_single', 1);
    $this->createField('field_multi', FieldStorageConfig::CARDINALITY_UNLIMITED);
  }

  /**
   * The enhancer receives entity_type, bundle and field_name for both fields.
   *
   * @covers ::prepareInput
   */
  public function testEnhancerReceivesContextForSingleAndMultiValueFields(): void {
    $enhancer = new ContextRecorderEnhancer([], 'context_recorder', []);

    // Stub the resource type: prepareInput() only needs identity metadata and
    // an enhancer for each field. This deliberately avoids the enhancer plugin
    // manager so the test targets the denormalizer logic in isolation.
    $resource_type = $this->createStub(ConfigurableResourceType::class);
    $resource_type->method('getEntityTypeId')->willReturn('node');
    $resource_type->method('getBundle')->willReturn('article');
    $resource_type->method('getInternalName')->willReturnArgument(0);
    $resource_type->method('isFieldEnabled')->willReturn(TRUE);
    $resource_type->method('getFieldEnhancer')->willReturn($enhancer);

    $denormalizer = $this->container->get('serializer.normalizer.content_entity.jsonapi_extras');
    $method = new \ReflectionMethod($denormalizer, 'prepareInput');
    $method->invoke($denormalizer, [
      'field_single' => ['value' => 'single'],
      'field_multi' => [['value' => 'a'], ['value' => 'b']],
    ], $resource_type);

    $this->assertArrayHasKey('field_single', $enhancer->received, 'Enhancer was invoked for the single-cardinality field.');
    $this->assertSame([
      'entity_type' => 'node',
      'bundle' => 'article',
      'field_name' => 'field_single',
    ], $enhancer->received['field_single']);

    $this->assertArrayHasKey('field_multi', $enhancer->received, 'Enhancer was invoked for the multi-cardinality field.');
    $this->assertSame([
      'entity_type' => 'node',
      'bundle' => 'article',
      'field_name' => 'field_multi',
    ], $enhancer->received['field_multi']);
  }

  /**
   * Creates a string field on the article node type.
   *
   * @param string $field_name
   *   The field machine name.
   * @param int $cardinality
   *   The field cardinality.
   */
  protected function createField(string $field_name, int $cardinality): void {
    FieldStorageConfig::create([
      'field_name' => $field_name,
      'entity_type' => 'node',
      'type' => 'string',
      'cardinality' => $cardinality,
    ])->save();
    FieldConfig::create([
      'field_name' => $field_name,
      'entity_type' => 'node',
      'bundle' => 'article',
    ])->save();
  }

}
