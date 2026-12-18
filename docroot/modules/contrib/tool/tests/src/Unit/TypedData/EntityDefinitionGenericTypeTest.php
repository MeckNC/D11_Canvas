<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\TypedData;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\UnitTestCase;
use Drupal\tool\TypedData\EntityInputDefinition;
use Drupal\tool\TypedData\EntityOutputDefinition;

/**
 * Tests the entity definition family rejects the generic 'entity' type.
 *
 * Prefixing it would build 'entity:entity', an entity type that does not
 * exist, so the failure would otherwise surface far from the declaration -
 * when typed data first instantiates the definition (#3583063).
 *
 * @group tool
 */
class EntityDefinitionGenericTypeTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);
  }

  /**
   * Tests an entity input definition rejects the generic 'entity' type.
   *
   * @covers \Drupal\tool\TypedData\EntityDefinitionBase::normalizeEntityDataType
   */
  public function testInputDefinitionRejectsGenericEntityType(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage("Declare a generic entity that accepts any entity type with an InputDefinition or OutputDefinition of data type 'entity' instead.");
    new EntityInputDefinition('entity', 'Thing', 'A thing.');
  }

  /**
   * Tests an entity output definition rejects the generic 'entity' type.
   *
   * One guard in the shared base covers the whole family.
   *
   * @covers \Drupal\tool\TypedData\EntityDefinitionBase::normalizeEntityDataType
   */
  public function testOutputDefinitionRejectsGenericEntityType(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('declares a concrete entity type');
    new EntityOutputDefinition('entity', 'Thing', 'A thing.');
  }

  /**
   * Tests a concrete entity type is still accepted, bare or prefixed.
   *
   * @covers \Drupal\tool\TypedData\EntityDefinitionBase::normalizeEntityDataType
   */
  public function testConcreteEntityTypeIsAccepted(): void {
    $this->assertSame('entity:node', (new EntityInputDefinition('node', 'Node', 'A node.'))->getDataType());
    $this->assertSame('entity:node', (new EntityInputDefinition('entity:node', 'Node', 'A node.'))->getDataType());
    $this->assertSame('entity:node', (new EntityOutputDefinition('node', 'Node', 'A node.'))->getDataType());
  }

}
