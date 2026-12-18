<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Normalizer;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the schema keeps key presence and nullability apart for inputs.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class NullableInputSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

  /**
   * Tests the four combinations of required and nullable on top-level inputs.
   */
  public function testRequiredAndNullableAreSeparate(): void {
    $schema = $this->publish();

    $this->assertSame(['title', 'heading'], $schema['required'], 'A required nullable input stays in required, with or without a default.');
    $this->assertTrue($this->allowsNull($schema['properties']['title']), 'A required nullable input may be null.');
    $this->assertTrue($this->allowsNull($schema['properties']['heading']), 'A required nullable input with a default may be null.');
    $this->assertTrue($this->allowsNull($schema['properties']['summary']), 'An optional nullable input may be null.');
    $this->assertTrue($this->allowsNull($schema['properties']['fallback']), 'An optional input still accepts null, meaning its default.');
    $this->assertFalse($this->allowsNull($schema['properties']['label']), 'NotBlank on a nullable input removes the null branch.');
  }

  /**
   * Tests the same rule inside a map and on list items.
   */
  public function testNestedNullability(): void {
    $schema = $this->publish();

    $settings = $schema['properties']['settings'];
    $this->assertTrue($this->allowsNull($settings['properties']['note']));
    $this->assertTrue($this->allowsNull($settings['properties']['color']));
    $filter = $schema['properties']['filter'];
    $this->assertSame(['status'], $filter['required'], 'A required nullable property stays in its map\'s required list.');
    $this->assertTrue($this->allowsNull($filter['properties']['status']), 'A required nullable property may be null.');
    $this->assertTrue($this->allowsNull($schema['properties']['tags']['items']), 'Nullable list items may be null.');
    $this->assertFalse($this->allowsNull($schema['properties']['names']['items']), 'Other list items may not.');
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
   * Publishes the fixture's input schema the way every invoker reads it.
   *
   * @return array
   *   The complete input schema object.
   */
  private function publish(): array {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('nullable_input_tool');
    return $this->container->get('tool.definition_serializer')->normalizeInputSchema($tool);
  }

}
