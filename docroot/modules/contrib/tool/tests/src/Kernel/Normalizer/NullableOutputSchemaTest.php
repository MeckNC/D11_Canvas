<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Normalizer;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the schema keeps key presence and nullability apart for outputs.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class NullableOutputSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

  /**
   * Tests the four combinations of required and nullable on map properties.
   */
  public function testRequiredAndNullableAreSeparate(): void {
    $definition = new MapOutputDefinition('Image', 'A photo.', property_definitions: [
      'id' => new OutputDefinition('integer', 'ID', 'The ID.'),
      'date' => new OutputDefinition('integer', 'Date', 'When the photo was taken.', nullable: TRUE),
      'caption' => new OutputDefinition('string', 'Caption', 'The caption.', required: FALSE, nullable: TRUE),
      'rating' => new OutputDefinition('integer', 'Rating', 'The rating.', required: FALSE),
    ]);
    $schema = $this->publish($definition);

    $this->assertSame(['id', 'date'], $schema['required'], 'required lists the keys that are always present.');
    $this->assertFalse($this->allowsNull($schema['properties']['id']));
    $this->assertTrue($this->allowsNull($schema['properties']['date']), 'A required nullable output is present and may be null.');
    $this->assertTrue($this->allowsNull($schema['properties']['caption']), 'An optional nullable output may be missing or null.');
    $this->assertFalse($this->allowsNull($schema['properties']['rating']), 'An optional output is left out when null, so it never advertises null.');
  }

  /**
   * Tests a declared NotNull wins over a nullable flag.
   */
  public function testDeclaredNotNullRemovesTheNullBranch(): void {
    $definition = new OutputDefinition('string', 'Caption', 'The caption.', required: FALSE, constraints: ['NotNull' => []], nullable: TRUE);
    $this->assertFalse($this->allowsNull($this->publish($definition)));
  }

  /**
   * Whether a schema admits null, as a null type branch or a oneOf branch.
   *
   * @param array $schema
   *   The property schema.
   *
   * @return bool
   *   TRUE when null is an accepted value.
   */
  private function allowsNull(array $schema): bool {
    foreach ($schema['oneOf'] ?? [] as $branch) {
      if (($branch['type'] ?? NULL) === 'null') {
        return TRUE;
      }
    }
    return is_array($schema['type'] ?? NULL) && in_array('null', $schema['type'], TRUE);
  }

  /**
   * Publishes an output definition the way every invoker reads it.
   *
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface $definition
   *   The output definition.
   *
   * @return array
   *   Its JSON Schema from the definition serializer.
   */
  private function publish(OutputDefinitionInterface $definition): array {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('plain_structure_tool');
    $plugin_definition = $tool->getPluginDefinition();
    $this->assertInstanceOf(ToolDefinition::class, $plugin_definition);
    $plugin_definition->addOutputDefinition('subject', $definition);
    return $this->container->get('tool.definition_serializer')->normalizeOutputDefinitions($tool)['subject'];
  }

}
