<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData;

use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the effective definition rebuild used for storage and validation.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class EffectiveDataDefinitionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool'];

  /**
   * The rebuilt data definition carries typed data's default constraints.
   *
   * Validation reads the constraints of the definition the stored typed
   * data was created from, so the defaults must be merged there while the
   * declared definition's getConstraints() stays author-only.
   */
  public function testDataDefinitionCarriesDefaults(): void {
    $definition = new InputDefinition('integer', 'Count', 'How many.', constraints: ['Range' => ['min' => 1]]);
    $this->assertSame(['Range' => ['min' => 1]], $definition->getConstraints());

    $data_definition = EffectiveDataDefinition::createFrom($definition);
    $this->assertSame(['Range' => ['min' => 1]], $definition->getConstraints());
    $this->assertTrue($definition->isRequired());
    $this->assertNotSame($data_definition, EffectiveDataDefinition::createFrom($definition));
    $this->assertNotSame($definition, $data_definition);
    $constraints = $data_definition->getConstraints();
    $this->assertArrayHasKey('PrimitiveType', $constraints);
    $this->assertArrayHasKey('NotNull', $constraints);
    $this->assertSame(['min' => 1], $constraints['Range']);
    $this->assertSame('Count', (string) $data_definition->getLabel());
    $this->assertTrue($data_definition->isRequired());
  }

  /**
   * Map properties reach the rebuilt map, each rebuilt in turn.
   */
  public function testMapPropertiesAreCopied(): void {
    $definition = new MapInputDefinition('Map', 'Map.', property_definitions: [
      'count' => new InputDefinition('integer', 'Count', 'Count.'),
    ]);
    $data_definition = EffectiveDataDefinition::createFrom($definition);
    $this->assertInstanceOf(MapDataDefinition::class, $data_definition);
    $count = $data_definition->getPropertyDefinition('count');
    $this->assertSame('integer', $count->getDataType());
    $this->assertArrayHasKey('NotNull', $count->getConstraints());
  }

  /**
   * A map input property carries its declared default; others carry none.
   */
  public function testMapPropertyCarriesDeclaredDefault(): void {
    $definition = new MapInputDefinition('Map', 'Map.', property_definitions: [
      'count' => new InputDefinition('integer', 'Count', 'Count.', default_value: 5),
      'label' => new InputDefinition('string', 'Label', 'Label.'),
    ]);
    $data_definition = EffectiveDataDefinition::createFrom($definition);
    $this->assertInstanceOf(MapDataDefinition::class, $data_definition);
    $this->assertSame(5, $data_definition->getPropertyDefinition('count')->getSetting(EffectiveDataDefinition::DEFAULT_VALUE_SETTING));
    $this->assertArrayNotHasKey(EffectiveDataDefinition::DEFAULT_VALUE_SETTING, $data_definition->getPropertyDefinition('label')->getSettings());

    $output = new MapOutputDefinition('Map', 'Map.', property_definitions: [
      'count' => new OutputDefinition('integer', 'Count', 'Count.', default_value: 5),
    ]);
    $data_definition = EffectiveDataDefinition::createFrom($output);
    $this->assertInstanceOf(MapDataDefinition::class, $data_definition);
    $this->assertArrayNotHasKey(EffectiveDataDefinition::DEFAULT_VALUE_SETTING, $data_definition->getPropertyDefinition('count')->getSettings());
  }

}
