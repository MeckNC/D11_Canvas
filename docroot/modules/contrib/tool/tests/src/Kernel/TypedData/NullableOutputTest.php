<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Tests null on an output means absence unless the output carries null.
 *
 * Definitions are added to the plugin definition inside each test, as in
 * RequiredEmptyListTest, so the discovery-wide schema matrix never feeds them
 * samples (#3583043). The expected text is the reason alone, with the
 * output's name and any position on the property path (#3583065).
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class NullableOutputTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

  /**
   * Tests a required nullable output set to NULL is provided.
   */
  public function testNullOnRequiredNullableOutputIsProvided(): void {
    $tool = $this->createPlainStructureTool('date', new OutputDefinition('integer', 'Date', 'When.', nullable: TRUE));
    $tool->setOutputValue('date', NULL);
    $this->assertMessages([], $tool->validateOutputs());
  }

  /**
   * Tests a required nullable output still has to be set.
   */
  public function testUnsetRequiredNullableOutputIsNotProvided(): void {
    $tool = $this->createPlainStructureTool('date', new OutputDefinition('integer', 'Date', 'When.', nullable: TRUE));
    $this->assertMessages(['date: This output is required but was not provided.'], $tool->validateOutputs());
  }

  /**
   * Tests a required output that may not be null rejects NULL as before.
   */
  public function testNullOnRequiredOutputIsNotProvided(): void {
    $tool = $this->createPlainStructureTool('date', new OutputDefinition('integer', 'Date', 'When.'));
    $tool->setOutputValue('date', NULL);
    $this->assertMessages(['date: This output is required but was not provided.'], $tool->validateOutputs());
  }

  /**
   * Tests an optional output set to NULL is left out.
   *
   * Null means absence: the output is not stored, reads as its default, and
   * validation sees it as never set (#3583043).
   */
  public function testNullOnOptionalOutputIsLeftOut(): void {
    $tool = $this->createPlainStructureTool('date', new OutputDefinition('integer', 'Date', 'When.', required: FALSE));
    $tool->setOutputValue('date', NULL);
    $this->assertMessages([], $tool->validateOutputs());
    $this->assertNull($tool->getOutputValue('date'));
  }

  /**
   * Tests an optional nullable output set to NULL is kept.
   *
   * The same null on a required output that carries null counts as
   * provided, so nothing distinguishes the two but the required flag.
   */
  public function testNullOnOptionalNullableOutputIsKept(): void {
    $tool = $this->createPlainStructureTool('date', new OutputDefinition('integer', 'Date', 'When.', required: FALSE, nullable: TRUE));
    $tool->setOutputValue('date', NULL);
    $this->assertMessages([], $tool->validateOutputs());
    $this->assertNull($tool->getOutputValue('date'));
  }

  /**
   * Tests a NULL in an optional map property reads as absence.
   *
   * The property is valid, and the output transform leaves it out of the
   * sent value, the way a top-level output is left out (#3583043).
   */
  public function testNullOnOptionalMapPropertyIsAbsent(): void {
    $image = new MapOutputDefinition('Image', 'A photo.', property_definitions: [
      'rating' => new OutputDefinition('integer', 'Rating', 'The rating.', required: FALSE),
      'id' => new OutputDefinition('integer', 'ID', 'The ID.'),
    ]);
    $tool = $this->createPlainStructureTool('image', $image);
    $tool->setOutputValue('image', ['id' => 1]);
    $this->assertMessages([], $tool->validateOutputs(), 'Left out is fine.');
    $tool = $this->createPlainStructureTool('image', $image);
    $tool->setOutputValue('image', ['rating' => NULL, 'id' => 1]);
    $this->assertMessages([], $tool->validateOutputs(), 'A null optional property is absent.');
  }

  /**
   * Tests a null list item is a violation unless the item carries null.
   *
   * An item cannot be left out without moving the items after it, so the
   * position stays and the value is checked (#3583043).
   */
  public function testNullListItemFailsUnlessTheItemIsNullable(): void {
    $tool = $this->createPlainStructureTool('codes', new ListOutputDefinition('Codes', 'The codes.', item_definition: new OutputDefinition('string', 'Code', 'A code.')));
    $tool->setOutputValue('codes', ['a', NULL]);
    $this->assertMessages(['codes.1: This value should not be null.'], $tool->validateOutputs());

    $tool = $this->createPlainStructureTool('codes', new ListOutputDefinition('Codes', 'The codes.', item_definition: new OutputDefinition('string', 'Code', 'A code.', nullable: TRUE)));
    $tool->setOutputValue('codes', ['a', NULL]);
    $this->assertMessages([], $tool->validateOutputs());
  }

  /**
   * Tests a nullable property inside a required map accepts NULL.
   */
  public function testNullOnNullableMapPropertyIsValid(): void {
    $image = new MapOutputDefinition('Image', 'A photo.', property_definitions: [
      'date' => new OutputDefinition('integer', 'Date', 'When.', nullable: TRUE),
      'id' => new OutputDefinition('integer', 'ID', 'The ID.'),
    ]);
    $tool = $this->createPlainStructureTool('image', $image);
    $tool->setOutputValue('image', ['date' => NULL, 'id' => 1]);
    $this->assertMessages([], $tool->validateOutputs());

    $tool = $this->createPlainStructureTool('image', $image);
    $tool->setOutputValue('image', ['date' => 1, 'id' => NULL]);
    $this->assertMessages(['image.id: This value should not be null.'], $tool->validateOutputs());
  }

  /**
   * Adds an output to the plain structure tool and returns the instance.
   */
  private function createPlainStructureTool(string $output, OutputDefinitionInterface $definition): ToolInterface {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('plain_structure_tool');
    $this->assertInstanceOf(ToolInterface::class, $tool);
    $plugin_definition = $tool->getPluginDefinition();
    $this->assertInstanceOf(ToolDefinition::class, $plugin_definition);
    $plugin_definition->addOutputDefinition($output, $definition);
    return $tool;
  }

  /**
   * Asserts the violation messages in order.
   *
   * @param string[] $expected
   *   The expected messages.
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $violations
   *   The violations.
   * @param string $message
   *   (optional) The assertion message.
   */
  private function assertMessages(array $expected, ConstraintViolationListInterface $violations, string $message = ''): void {
    $actual = [];
    foreach ($violations as $violation) {
      $path = $violation->getPropertyPath();
      $actual[] = ($path === '' ? '' : "$path: ") . $violation->getMessage();
    }
    $this->assertSame($expected, $actual, $message);
  }

}
