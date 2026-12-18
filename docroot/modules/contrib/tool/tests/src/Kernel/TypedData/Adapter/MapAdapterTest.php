<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData\Adapter;

use Drupal\Core\Form\FormState;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\tool\Plugin\tool\TypedData\Adapter\MapAdapter;

/**
 * Tests the map adapter builds and reads plain maps (#3583052, #3583026).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class MapAdapterTest extends KernelTestBase {

  use AdapterTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'tool', 'tool_test', 'user'];

  /**
   * Builds a map with a string and an integer property.
   */
  private function shaped(): MapDataDefinition {
    return MapDataDefinition::create()
      ->setLabel('Person')
      ->setDescription('Who.')
      ->setPropertyDefinition('name', DataDefinition::create('string')->setLabel('Name'))
      ->setPropertyDefinition('age', DataDefinition::create('integer')->setLabel('Age'));
  }

  /**
   * Tests a shaped map is a fieldset of its properties, keyed as the map.
   */
  public function testShapedMapIsItsProperties(): void {
    $definition = $this->shaped();
    $adapter = $this->adapterFor($definition);
    $this->assertInstanceOf(MapAdapter::class, $adapter);
    $element = $adapter->buildElement($definition, ['name' => 'Ada', 'age' => 36]);

    $this->assertSame('fieldset', $element['#type']);
    $this->assertTrue($element['#tree']);
    $this->assertSame('Person', (string) $element['#title']);
    $this->assertArrayNotHasKey('value', $element);
    $this->assertSame('textfield', $element['name']['#type']);
    $this->assertSame('Ada', $element['name']['#default_value']);
    $this->assertSame('number', $element['age']['#type']);
    $this->assertSame(36, $element['age']['#default_value']);
    $this->assertArrayNotHasKey('value', $element['name']);
  }

  /**
   * Tests the submitted tree is the map, with empty properties left out.
   */
  public function testShapedMapReadsItsProperties(): void {
    $definition = $this->shaped();
    $adapter = $this->adapterFor($definition);
    $element = $adapter->buildElement($definition, NULL);

    $posted = ['name' => 'Ada', 'age' => '36'];
    $this->assertSame($posted, $adapter->extractValue($definition, $element, $posted));
    $this->assertSame(['name' => 'Ada'], $adapter->extractValue($definition, $element, ['name' => 'Ada', 'age' => '']));
    $this->assertSame([], $adapter->extractValue($definition, $element, ['name' => '', 'age' => '']));
    $this->assertSame([], $adapter->extractValue($definition, $element, NULL));
  }

  /**
   * Tests a free-form map is one JSON textarea under its own label.
   */
  public function testFreeFormMapIsJsonUnderItsOwnLabel(): void {
    $definition = MapDataDefinition::create()->setLabel('Fields')->setDescription('The fields to set.');
    $adapter = $this->adapterFor($definition);
    $element = $adapter->buildElement($definition, ['title' => 'Hi']);

    $this->assertSame('textarea', $element['#type']);
    $this->assertSame('Fields', (string) $element['#title']);
    $this->assertSame('The fields to set.', (string) $element['#description']);
    $this->assertSame(json_encode(['title' => 'Hi'], JSON_PRETTY_PRINT), $element['#default_value']);
    $this->assertArrayNotHasKey('value', $element);

    $bare = MapDataDefinition::create();
    $element = $adapter->buildElement($bare, NULL);
    $this->assertSame('', $element['#default_value']);
    $this->assertStringContainsString('JSON', (string) $element['#description']);
  }

  /**
   * Tests the JSON is decoded, and nothing reads as nothing.
   */
  public function testFreeFormMapReadsItsJson(): void {
    $definition = MapDataDefinition::create();
    $adapter = $this->adapterFor($definition);
    $element = $adapter->buildElement($definition, NULL);

    $this->assertSame(['a' => 1], $adapter->extractValue($definition, $element, '{"a": 1}'));
    $this->assertSame([], $adapter->extractValue($definition, $element, '{}'));
    $this->assertNull($adapter->extractValue($definition, $element, '[1, 2]'), 'A list is not read as a map.');
    $this->assertNull($adapter->extractValue($definition, $element, ''));
    $this->assertNull($adapter->extractValue($definition, $element, "  \n"));
  }

  /**
   * Tests text that is not a JSON object is refused on the element.
   */
  public function testFreeFormMapRefusesBrokenJson(): void {
    $definition = MapDataDefinition::create()->setLabel('Fields');
    $adapter = $this->adapterFor($definition);
    $this->assertInstanceOf(MapAdapter::class, $adapter);
    $element = $adapter->buildElement($definition, NULL) + ['#parents' => ['fields'], '#value' => '{not json'];
    $form_state = new FormState();
    $adapter->validateJson($element, $form_state);
    $this->assertSame(['fields' => 'Fields must be a JSON object.'], array_map('strval', $form_state->getErrors()));

    // Anything that is not an object: a scalar, null, a list with items.
    foreach (['"a string"', '42', 'null', '[1, 2]'] as $raw) {
      $element['#value'] = $raw;
      $form_state = new FormState();
      $adapter->validateJson($element, $form_state);
      $this->assertCount(1, $form_state->getErrors(), $raw);
    }

    // An object, or the empty value both spellings decode to.
    foreach (['{"ok": true}', '{}', '[]'] as $raw) {
      $element['#value'] = $raw;
      $form_state = new FormState();
      $adapter->validateJson($element, $form_state);
      $this->assertSame([], $form_state->getErrors(), $raw);
    }
  }

  /**
   * Tests a shaped map round trip through a processed form.
   */
  public function testHostedRoundTrip(): void {
    $definition = $this->shaped();
    $element = $this->buildHosted($definition, ['name' => 'Ada']);
    $this->assertSame(['settings', 'input', 'name'], $element['name']['#parents']);
    $this->assertSame(['settings', 'input', 'age'], $element['age']['#parents']);

    $form_state = $this->submitHosted($definition, ['name' => 'Grace', 'age' => '45']);
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame(['name' => 'Grace', 'age' => '45'], $form_state->get('extracted'));

    $form_state = $this->submitHosted(MapDataDefinition::create()->setLabel('Fields'), '{"x": [1, 2]}');
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame(['x' => [1, 2]], $form_state->get('extracted'));

    // A JSON object whose keys run 0, 1 is still an object, and a map keyed
    // that way is written as one, so it reads back unchanged.
    $form_state = $this->submitHosted(MapDataDefinition::create()->setLabel('Fields'), '{"0": "a", "1": "b"}');
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame(['a', 'b'], $form_state->get('extracted'));
    $element = $this->buildHosted(MapDataDefinition::create()->setLabel('Fields'), ['a', 'b']);
    $form_state = $this->submitHosted(MapDataDefinition::create()->setLabel('Fields'), $element['#default_value']);
    $this->assertSame(['a', 'b'], $form_state->get('extracted'));

    $form_state = $this->submitHosted(MapDataDefinition::create()->setLabel('Fields'), '["a", "b"]');
    $this->assertSame(['settings][input' => 'Fields must be a JSON object.'], array_map('strval', $form_state->getErrors()));

    $form_state = $this->submitHosted(MapDataDefinition::create()->setLabel('Fields'), '{oops');
    $this->assertSame(['settings][input' => 'Fields must be a JSON object.'], array_map('strval', $form_state->getErrors()));
  }

}
