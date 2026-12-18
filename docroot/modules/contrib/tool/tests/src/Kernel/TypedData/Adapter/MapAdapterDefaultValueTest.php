<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData\Adapter;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the map adapter fills its property elements.
 *
 * Each property element shows the stored value, else the property's
 * declared default, at every level of a nested map (#3583053).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class MapAdapterDefaultValueTest extends KernelTestBase {

  use AdapterTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

  /**
   * Builds an optional map whose properties declare defaults.
   */
  private function createMapDefinition(): MapInputDefinition {
    return new MapInputDefinition('Settings', 'Settings.', required: FALSE, property_definitions: [
      'color' => new InputDefinition('string', 'Color', 'Color.', required: FALSE, default_value: 'red'),
      'enabled' => new InputDefinition('boolean', 'Enabled', 'Enabled.', required: FALSE, default_value: TRUE),
      'note' => new InputDefinition('string', 'Note', 'Note.', required: FALSE),
      'inner' => new MapInputDefinition('Inner', 'Inner.', required: FALSE, property_definitions: [
        'size' => new InputDefinition('integer', 'Size', 'Size.', required: FALSE, default_value: 7),
      ]),
      'extra' => new MapInputDefinition('Extra', 'Extra.', required: FALSE, default_value: ['a' => 1]),
    ]);
  }

  /**
   * Builds the map's element through the host form, as the tool forms do.
   *
   * @param mixed $value
   *   The map value the element is built for.
   *
   * @return array
   *   The map's processed element.
   */
  private function buildElement(mixed $value): array {
    return $this->buildHosted(EffectiveDataDefinition::createFrom($this->createMapDefinition()), $value);
  }

  /**
   * Property elements of an empty map show the declared defaults.
   */
  public function testEmptyMapShowsDeclaredDefaults(): void {
    $element = $this->buildElement(NULL);

    $this->assertSame('red', $element['color']['#default_value']);
    $this->assertTrue($element['enabled']['#default_value']);
    $this->assertNull($element['note']['#default_value']);
    $this->assertSame(7, $element['inner']['size']['#default_value']);
    $this->assertSame(json_encode(['a' => 1], JSON_PRETTY_PRINT), $element['extra']['#default_value']);
  }

  /**
   * Stored values win over the defaults, a stored FALSE included.
   */
  public function testStoredValuesWin(): void {
    $element = $this->buildElement([
      'color' => 'blue',
      'enabled' => FALSE,
      'note' => 'Hello',
      'inner' => ['size' => 3],
      'extra' => ['b' => 2],
    ]);

    $this->assertSame('blue', $element['color']['#default_value']);
    $this->assertFalse($element['enabled']['#default_value']);
    $this->assertSame('Hello', $element['note']['#default_value']);
    $this->assertSame(3, $element['inner']['size']['#default_value']);
    $this->assertSame(json_encode(['b' => 2], JSON_PRETTY_PRINT), $element['extra']['#default_value']);
  }

  /**
   * A property missing from the stored value falls back to its default.
   */
  public function testMissingPropertiesFallBackToDefaults(): void {
    $element = $this->buildElement(['color' => 'blue', 'inner' => []]);

    $this->assertSame('blue', $element['color']['#default_value']);
    $this->assertTrue($element['enabled']['#default_value']);
    $this->assertSame(7, $element['inner']['size']['#default_value']);
  }

  /**
   * A property stored as NULL was cleared and does not show its default.
   */
  public function testStoredNullStaysEmpty(): void {
    $element = $this->buildElement(['color' => NULL, 'enabled' => NULL, 'extra' => NULL]);

    $this->assertNull($element['color']['#default_value']);
    $this->assertNull($element['enabled']['#default_value']);
    $this->assertSame('', $element['extra']['#default_value']);
  }

  /**
   * A nested map stored as NULL shows its own properties' defaults.
   */
  public function testStoredNullNestedMapShowsPropertyDefaults(): void {
    $element = $this->buildElement(['inner' => NULL]);

    $this->assertSame(7, $element['inner']['size']['#default_value']);
  }

  /**
   * A non-array value stored for a nested map is dropped, as if NULL.
   */
  public function testNonArrayNestedMapValueIsDropped(): void {
    $element = $this->buildElement(['extra' => 'foo', 'inner' => 'bar']);

    $this->assertSame('', $element['extra']['#default_value']);
    $this->assertSame(7, $element['inner']['size']['#default_value']);
  }

}
