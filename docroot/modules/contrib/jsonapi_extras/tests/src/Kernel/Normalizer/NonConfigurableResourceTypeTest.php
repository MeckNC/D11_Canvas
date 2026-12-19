<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi_extras\Kernel\Normalizer;

use Drupal\Tests\jsonapi\Kernel\JsonapiKernelTestBase;
use Drupal\jsonapi\JsonApiResource\ResourceObject;
use Drupal\jsonapi\ResourceType\ResourceType;
use Drupal\jsonapi\ResourceType\ResourceTypeAttribute;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Ensures the normalizers cope with resource types that are not configurable.
 *
 * Other modules can replace or decorate the resource type repository and
 * return plain resource types, which do not have field enhancers.
 *
 * @group jsonapi_extras
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
class NonConfigurableResourceTypeTest extends JsonapiKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'jsonapi',
    'jsonapi_extras',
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
  }

  /**
   * Creates a resource type that does not extend ConfigurableResourceType.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $bundle
   *   The bundle.
   * @param string $class
   *   The entity class.
   * @param string $field_name
   *   The name of the one field to expose.
   */
  protected function createResourceType(string $entity_type_id, string $bundle, string $class, string $field_name): ResourceType {
    $internal = FALSE;
    $locatable = TRUE;
    $mutable = TRUE;
    $versionable = FALSE;
    return new ResourceType($entity_type_id, $bundle, $class, $internal, $locatable, $mutable, $versionable, [
      $field_name => new ResourceTypeAttribute($field_name),
    ]);
  }

  /**
   * Normalizing a content entity skips field enhancers.
   *
   * @covers \Drupal\jsonapi_extras\Normalizer\FieldItemNormalizer::normalize
   */
  public function testNormalizeContentEntity(): void {
    $resource_type = $this->createResourceType('node', 'article', Node::class, 'title');
    $node = Node::create(['type' => 'article', 'title' => 'Test']);
    $node->save();

    $normalization = $this->container->get('jsonapi.serializer')
      ->normalize(ResourceObject::createFromEntity($resource_type, $node), 'api_json')
      ->getNormalization();

    $this->assertSame('Test', $normalization['attributes']['title']);
  }

  /**
   * Normalizing a config entity skips field enhancers.
   *
   * @covers \Drupal\jsonapi_extras\Normalizer\ResourceObjectNormalizer::normalize
   */
  public function testNormalizeConfigEntity(): void {
    $resource_type = $this->createResourceType('node_type', 'node_type', NodeType::class, 'name');

    $normalization = $this->container->get('jsonapi.serializer')
      ->normalize(ResourceObject::createFromEntity($resource_type, NodeType::load('article')), 'api_json')
      ->getNormalization();

    $this->assertSame('Article', $normalization['attributes']['name']);
  }

  /**
   * Denormalizing a content entity input skips field enhancers.
   *
   * @covers \Drupal\jsonapi_extras\Normalizer\ContentEntityDenormalizer::prepareInput
   */
  public function testDenormalizeContentEntity(): void {
    $resource_type = $this->createResourceType('node', 'article', Node::class, 'title');

    $this->assertSame(
      ['title' => ['value' => 'Test']],
      $this->prepareInput('serializer.normalizer.content_entity.jsonapi_extras', ['title' => ['value' => 'Test']], $resource_type)
    );
  }

  /**
   * Denormalizing a config entity input skips field enhancers.
   *
   * @covers \Drupal\jsonapi_extras\Normalizer\ConfigEntityDenormalizer::prepareInput
   */
  public function testDenormalizeConfigEntity(): void {
    $resource_type = $this->createResourceType('node_type', 'node_type', NodeType::class, 'name');

    $this->assertSame(
      ['name' => 'Test'],
      $this->prepareInput('serializer.normalizer.config_entity.jsonapi_extras', ['name' => 'Test'], $resource_type)
    );
  }

  /**
   * Calls the protected prepareInput() of a denormalizer service.
   *
   * @param string $service_id
   *   The denormalizer service ID.
   * @param array $data
   *   The input data.
   * @param \Drupal\jsonapi\ResourceType\ResourceType $resource_type
   *   The resource type.
   *
   * @return array
   *   The prepared input.
   */
  protected function prepareInput(string $service_id, array $data, ResourceType $resource_type): array {
    $denormalizer = $this->container->get($service_id);
    $method = new \ReflectionMethod($denormalizer, 'prepareInput');
    return $method->invoke($denormalizer, $data, $resource_type);
  }

}
