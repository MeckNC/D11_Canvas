<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\TypedData;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Tests\UnitTestCase;
use Drupal\tool\TypedData\EntityInputDefinition;
use Drupal\tool\TypedData\EntityOutputDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;

/**
 * Tests the OutputDefinition family and its type boundary (#3583015).
 *
 * @group tool
 */
class OutputDefinitionCreateTest extends UnitTestCase {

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
   * Tests creating a scalar output definition.
   *
   * @covers \Drupal\tool\TypedData\OutputDefinition::create
   */
  public function testCreateScalar(): void {
    $definition = OutputDefinition::create('string');
    $this->assertInstanceOf(OutputDefinition::class, $definition);
    $this->assertSame('string', $definition->getDataType());
  }

  /**
   * Tests the entity branch returns an output definition.
   *
   * @covers \Drupal\tool\TypedData\OutputDefinition::create
   */
  public function testCreateEntityReturnsOutputDefinition(): void {
    $definition = OutputDefinition::create('entity:node');
    $this->assertInstanceOf(EntityOutputDefinition::class, $definition);
    $this->assertInstanceOf(OutputDefinitionInterface::class, $definition);
    $this->assertSame('entity:node', $definition->getDataType());
  }

  /**
   * Tests the entity factory accepts both prefixed and bare forms.
   *
   * @covers \Drupal\tool\TypedData\EntityOutputDefinition::create
   */
  public function testEntityCreateNormalizesPrefix(): void {
    $this->assertSame('entity:node', EntityOutputDefinition::create('node')->getDataType());
    $this->assertSame('entity:node', EntityOutputDefinition::create('entity:node')->getDataType());
  }

  /**
   * Tests the structured definition factories construct their own class.
   *
   * @covers \Drupal\tool\TypedData\MapOutputDefinition::create
   * @covers \Drupal\tool\TypedData\ListOutputDefinition::create
   */
  public function testStructuredCreateFactories(): void {
    $map = MapOutputDefinition::create();
    $this->assertInstanceOf(MapOutputDefinition::class, $map);
    $this->assertSame('map', $map->getDataType());

    $list = ListOutputDefinition::create();
    $this->assertInstanceOf(ListOutputDefinition::class, $list);
    $this->assertSame('list', $list->getDataType());
  }

  /**
   * Tests the constructor argument order matches InputDefinition.
   *
   * @covers \Drupal\tool\TypedData\OutputDefinition::__construct
   */
  public function testConstructorMirrorsInputDefinition(): void {
    $definition = new OutputDefinition('integer', 'Count', 'How many.', FALSE, 3, ['Range' => ['min' => 0]]);
    $this->assertSame('integer', $definition->getDataType());
    $this->assertSame('Count', $definition->getLabel());
    $this->assertSame('How many.', $definition->getDescription());
    $this->assertFalse($definition->isRequired());
    $this->assertSame(3, $definition->getDefaultValue());
    $this->assertArrayHasKey('Range', $definition->getConstraints());
  }

  /**
   * Tests map properties must be output definitions.
   *
   * @covers \Drupal\tool\TypedData\MapOutputDefinition::__construct
   */
  public function testMapRejectsCoreProperty(): void {
    $this->expectException(\InvalidArgumentException::class);
    new MapOutputDefinition('Report', 'A report.', property_definitions: [
      'summary' => new ContextDefinition('string', 'Summary'),
    ]);
  }

  /**
   * Tests the map setter enforces the same boundary as its constructor.
   *
   * @covers \Drupal\tool\TypedData\MapOutputDefinition::setPropertyDefinitions
   */
  public function testMapSetterRejectsCoreProperty(): void {
    $this->expectException(\InvalidArgumentException::class);
    (new MapOutputDefinition('Report', 'A report.'))->setPropertyDefinitions([
      'summary' => new ContextDefinition('string', 'Summary'),
    ]);
  }

  /**
   * Tests the single-property setter enforces the same boundary.
   *
   * @covers \Drupal\tool\TypedData\MapDefinitionBase::setPropertyDefinition
   */
  public function testMapPropertySetterRejectsInputProperty(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Property definitions must be instances of OutputDefinitionInterface.');
    (new MapOutputDefinition('Report', 'A report.'))->setPropertyDefinition('summary', new InputDefinition('string', 'Summary', 'S.'));
  }

  /**
   * Tests the list setter enforces the same boundary as its constructor.
   *
   * @covers \Drupal\tool\TypedData\ListOutputDefinition::setItemDefinition
   */
  public function testListSetterRejectsCoreItem(): void {
    $this->expectException(\TypeError::class);
    (new ListOutputDefinition('Tags', 'Tags.'))->setItemDefinition(new ContextDefinition('string', 'Tag'));
  }

  /**
   * Tests a list without an item definition still yields an output item.
   *
   * @covers \Drupal\tool\TypedData\ListOutputDefinition::getItemDefinition
   */
  public function testListDefaultItemIsOutputDefinition(): void {
    $item = (new ListOutputDefinition('Tags', 'Tags.'))->getItemDefinition();
    $this->assertInstanceOf(OutputDefinition::class, $item);
    $this->assertSame('any', $item->getDataType());
  }

  /**
   * Tests the conversion keeps an existing description and constraints.
   *
   * @covers \Drupal\tool\TypedData\OutputDefinition::fromInputDefinition
   */
  public function testConversionKeepsDescriptionAndConstraints(): void {
    $input = new InputDefinition('integer', 'Count', 'How many.', TRUE, 3, ['Range' => ['min' => 0]]);
    $output = OutputDefinition::fromInputDefinition($input, 'count');
    $this->assertSame('How many.', (string) $output->getDescription());
    $this->assertSame(3, $output->getDefaultValue());
    $this->assertSame(['Range' => ['min' => 0]], $output->getConstraints());
  }

  /**
   * Tests the conversion falls back to the output name without a label.
   *
   * @covers \Drupal\tool\TypedData\OutputDefinition::fromInputDefinition
   */
  public function testConversionUsesNameWithoutLabel(): void {
    $output = OutputDefinition::fromInputDefinition(new InputDefinition('string', '', ''), 'result');
    $this->assertSame('result', (string) $output->getLabel());
    $this->assertSame('The result output.', (string) $output->getDescription());
  }

  /**
   * Tests the synthesized description does not HTML-escape the label.
   *
   * @covers \Drupal\tool\TypedData\OutputDefinition::fromInputDefinition
   */
  public function testConversionSynthesizedDescriptionIsNotEscaped(): void {
    $output = OutputDefinition::fromInputDefinition(new InputDefinition('string', "Node's title & summary", ''), 'summary');
    $description = (string) $output->getDescription();
    $this->assertSame("The Node's title & summary output.", $description);
    $this->assertStringNotContainsString('&#039;', $description);
    $this->assertStringNotContainsString('&amp;', $description);
  }

  /**
   * Tests the conversion converts entity definitions to the entity class.
   *
   * @covers \Drupal\tool\TypedData\OutputDefinition::fromInputDefinition
   */
  public function testConversionConvertsEntity(): void {
    $input = new EntityInputDefinition('node', new TranslatableMarkup('Node'), '', TRUE, NULL, ['Bundle' => ['article']]);
    $output = OutputDefinition::fromInputDefinition($input, 'node');
    $this->assertInstanceOf(EntityOutputDefinition::class, $output);
    $this->assertSame('entity:node', $output->getDataType());
    $this->assertSame(['Bundle' => ['article']], $output->getConstraints());
    $this->assertSame('The Node output.', (string) $output->getDescription());
  }

  /**
   * Tests the conversion keeps the structure of input-family definitions.
   *
   * Definitions match by their typed-data parents, so a map input converts
   * to a map output that keeps its properties.
   *
   * @covers \Drupal\tool\TypedData\OutputDefinition::fromInputDefinition
   */
  public function testConversionConvertsInputFamily(): void {
    $map = new MapInputDefinition('Report', 'R.', property_definitions: [
      'summary' => new InputDefinition('string', 'Summary', 'S.'),
    ]);
    $output = OutputDefinition::fromInputDefinition($map, 'report');
    $this->assertInstanceOf(MapOutputDefinition::class, $output);
    $summary = $output->getPropertyDefinition('summary');
    $this->assertInstanceOf(OutputDefinition::class, $summary);
    $this->assertSame('string', $summary->getDataType());

    $list = new ListInputDefinition('Tags', 'T.', item_definition: new InputDefinition('string', 'Tag', 'T.'));
    $output = OutputDefinition::fromInputDefinition($list, 'tags');
    $this->assertInstanceOf(ListOutputDefinition::class, $output);
    $this->assertSame('string', $output->getItemDefinition()->getDataType());

    $output = OutputDefinition::fromInputDefinition(new EntityInputDefinition('node', 'Node', 'N.'), 'node');
    $this->assertInstanceOf(EntityOutputDefinition::class, $output);
    $this->assertSame('entity:node', $output->getDataType());
  }

}
