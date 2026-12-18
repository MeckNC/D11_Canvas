<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Normalizer;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests a list without a description advertises no description keyword.
 *
 * JSON Schema requires the description keyword to be a string, so a strict
 * client rejects a schema with "description": null.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class ListDescriptionSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool'];

  /**
   * Tests input and output lists without a description.
   */
  public function testListWithoutDescriptionOmitsTheKeyword(): void {
    $serializer = $this->container->get('serializer');
    $definitions = [
      'input' => new ListInputDefinition('Tags', '', item_definition: new InputDefinition('string', 'Tag', '')),
      'output' => new ListOutputDefinition('Rows', '', item_definition: new OutputDefinition('string', 'Row', '')),
    ];
    foreach ($definitions as $direction => $definition) {
      $schema = $serializer->normalize($definition, 'json_schema');
      $this->assertArrayNotHasKey('description', $schema, "The $direction list has no description.");
      $this->assertArrayNotHasKey('description', $schema['items'], "The $direction list item has no description.");
    }
  }

  /**
   * Tests a list with a description advertises it without its label.
   */
  public function testListWithDescriptionKeepsIt(): void {
    $schema = $this->container->get('serializer')->normalize(
      new ListInputDefinition('Tags', 'Words that describe the album.', item_definition: new InputDefinition('string', 'Tag', '')),
      'json_schema',
    );
    $this->assertSame('Words that describe the album.', $schema['description']);
  }

}
