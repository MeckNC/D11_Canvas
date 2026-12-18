<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests maps that hold items under keys they do not declare.
 *
 * A config sequence keyed by name, such as target_bundles, is an object
 * whose keys are not known in advance and whose values share one item
 * definition. Such a map is advertised as additionalProperties, each item is
 * validated and transformed against its item definition, an object sent to
 * it is not wrapped as a list item, and an empty one is sent as {}
 * (#3583070).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class MapItemDefinitionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

  /**
   * Tests the item definition is advertised as additionalProperties.
   */
  public function testSchemaAdvertisesItems(): void {
    $tool = $this->createTool();
    $serializer = $this->container->get('serializer');

    $bundles = $serializer->normalize($tool->getInputDefinition('bundles'), 'json_schema');
    $this->assertSame('object', $bundles['type']);
    $this->assertEquals(new \ArrayObject(), $bundles['properties']);
    $this->assertSame([
      'type' => 'string',
      'description' => 'A bundle ID.',
      'title' => 'Bundle',
    ], $bundles['additionalProperties']);

    // Declared properties keep their own schema beside the items.
    $weights = $serializer->normalize($tool->getInputDefinition('weights'), 'json_schema');
    $this->assertSame(['object', 'null'], $weights['type']);
    $this->assertSame(['sort'], array_keys($weights['properties']));
    $this->assertSame('integer', $weights['additionalProperties']['type']);

    $changed = $serializer->normalize($tool->getOutputDefinition('changed'), 'json_schema');
    $this->assertSame('object', $changed['type']);
    $this->assertSame('string', $changed['additionalProperties']['type']);
    $this->assertSame('date-time', $changed['additionalProperties']['format']);

    // A map without an item definition still says nothing about other keys.
    $plain = $serializer->normalize(new MapInputDefinition('Settings', 'The settings.'), 'json_schema');
    $this->assertArrayNotHasKey('additionalProperties', $plain);
  }

  /**
   * Tests each item is validated against the item definition.
   */
  public function testInputItemsAreValidated(): void {
    $tool = $this->createTool();
    $bundles = $tool->getInputDefinition('bundles');

    $this->assertCount(0, $tool->validateInputValue($bundles, ['article' => 'article', 'page' => 'page']));
    $this->assertCount(0, $tool->validateInputValue($bundles, []));

    $violations = $tool->validateInputValue($bundles, ['article' => 'article', 'page' => ['page']]);
    $this->assertCount(1, $violations);
    $this->assertSame('page', $violations[0]->getPropertyPath());
    $this->assertSame('This input must be a string.', (string) $violations[0]->getMessage());

    // A declared property is validated against its own definition, and
    // every other key against the item definition.
    $violations = $tool->validateInputValue($tool->getInputDefinition('weights'), [
      'sort' => 'often',
      'a' => 1,
      'b' => 'heavy',
    ]);
    $messages = [];
    foreach ($violations as $violation) {
      $messages[$violation->getPropertyPath()] = (string) $violation->getMessage();
    }
    $this->assertSame([
      'sort' => 'This input must be true or false.',
      'b' => 'This input must be an integer.',
    ], $messages);
  }

  /**
   * Tests input transforms keep the keys and reach each item.
   */
  public function testInputTransformsKeepKeys(): void {
    $tool = $this->createTool();

    // An object is not wrapped as the only item of a list.
    $tool->setInputValue('bundles', ['article' => 'article']);
    $this->assertSame(['article' => 'article'], $tool->getInputValue('bundles'));
    $tool->setInputValue('bundles', []);
    $this->assertSame([], $tool->getInputValue('bundles'));
    $tool->setInputValue('bundles', '{"article": "article", "page": "page"}');
    $this->assertSame(['article' => 'article', 'page' => 'page'], $tool->getInputValue('bundles'));

    // A JSON object whose keys run 0, 1 is still an object.
    $tool->setInputValue('bundles', '{"0": "article", "1": "page"}');
    $this->assertSame(['article', 'page'], $tool->getInputValue('bundles'));

    // Each item is coerced to the item type, each declared property to its
    // own.
    $tool->setInputValue('weights', ['sort' => 'true', 'a' => '5', 'b' => 2.0]);
    $this->assertSame(['sort' => TRUE, 'a' => 5, 'b' => 2], $tool->getInputValue('weights'));
    $this->assertCount(0, $tool->validateInputs());
  }

  /**
   * Tests outputs are sent as objects with their items transformed.
   */
  public function testOutputsAreSentAsObjects(): void {
    $tool = $this->createTool();
    $tool->setInputValue('bundles', ['article' => 'article']);
    $tool->setInputValue('weights', ['sort' => TRUE, 'a' => 5]);
    $tool->execute();
    $this->assertTrue($tool->getResult()->isSuccess(), (string) $tool->getResult()->getMessage());
    $this->assertSame(
      '{"bundles":{"article":"article"},"weights":{"a":5},"labels":{"article":"Article"},"changed":{"0":"2026-08-01T12:35:07+00:00"}}',
      json_encode($tool->getFormattedResult()->getContextValues()),
    );
    // The PHP value is untouched for callers that compute with it.
    $this->assertSame(['2026-08-01T12:35:07'], $tool->getOutputValue('changed'));
    $this->assertSame(['article' => 'Article', 'page' => NULL], $tool->getOutputValue('labels'));

    // An empty map is {}, not the [] PHP would write.
    $tool = $this->createTool();
    $tool->setInputValue('bundles', []);
    $tool->execute();
    $this->assertSame(
      '{"bundles":{},"weights":{},"labels":{"article":"Article"},"changed":{"0":"2026-08-01T12:35:07+00:00"}}',
      json_encode($tool->getFormattedResult()->getContextValues()),
    );
  }

  /**
   * Tests each output item is validated against the item definition.
   */
  public function testOutputItemsAreValidated(): void {
    $tool = $this->createTool();
    $tool->setOutputValue('bundles', ['article' => 'article', 'page' => ['page']]);
    $tool->setOutputValue('changed', []);

    $violations = $tool->validateOutputs();
    $this->assertCount(1, $violations);
    $this->assertSame('bundles.page', $violations[0]->getPropertyPath());
  }

  /**
   * Tests an input map converts to an output map with its item.
   */
  public function testOutputConversionKeepsItem(): void {
    $input = new MapInputDefinition('Bundles', 'The bundle IDs.', item_definition: new InputDefinition('string', 'Bundle', 'A bundle ID.'));

    $output = OutputDefinition::fromInputDefinition($input, 'bundles');

    $this->assertInstanceOf(MapOutputDefinition::class, $output);
    $item = $output->getItemDefinition();
    $this->assertInstanceOf(OutputDefinition::class, $item);
    $this->assertSame('string', $item->getDataType());
    $this->assertSame('Bundle', (string) $item->getLabel());
  }

  /**
   * Creates the keyed map fixture tool.
   */
  private function createTool(): ToolInterface {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('keyed_map_tool');
    assert($tool instanceof ToolInterface);
    return $tool;
  }

}
