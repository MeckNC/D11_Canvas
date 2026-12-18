<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedInputsInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Tests that a violation keeps its constraint when it is rebuilt.
 *
 * The input validation rebuilds every violation to put the input name on its
 * property path (#3583085), and the list item and map property walkers do
 * the same for a position or a property name (#3583065). The rebuild has to
 * hand the original constraint on as the constructor's constraint argument,
 * ahead of the cause; with the two swapped, getConstraint() returned NULL
 * for every violation, so a caller could not tell a NotNull failure from a
 * Choice failure, and a cause that was not a constraint threw a TypeError
 * (#3583097). The fix landed with #3583065; the unit test of the trait
 * covers the rebuild alone, and this one goes through validateInputs(), the
 * entrypoint a caller reads the violations from.
 *
 * Definitions are set on the tool instance inside each test rather than
 * declared on a fixture, so the discovery-wide schema acceptance matrix never
 * feeds them samples.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class RebuiltViolationConstraintTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'serialization',
    'tool',
    'tool_test',
  ];

  /**
   * The constraint survives validateInputs(), with the name on the path.
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The definition of the only input the tool has.
   * @param mixed $value
   *   The value to set on that input.
   * @param string $path
   *   The expected property path: the input name, and for a list item or a
   *   map property the position or property name after it.
   * @param class-string<\Symfony\Component\Validator\Constraint> $constraint_class
   *   The class of the constraint the value fails.
   *
   * @dataProvider failingInputs
   */
  #[DataProvider('failingInputs')]
  public function testConstraintSurvivesValidateInputs(InputDefinitionInterface $definition, mixed $value, string $path, string $constraint_class): void {
    $tool = $this->createToolWithInput('subject', $definition);
    $tool->setInputValue('subject', $value);

    $violations = $tool->validateInputs();
    $this->assertCount(1, $violations, (string) $violations);
    $violation = $violations->get(0);
    $this->assertSame($path, $violation->getPropertyPath());
    $this->assertInstanceOf($constraint_class, $violation->getConstraint(), 'The constraint is the one that failed, not NULL.');
    // The message stays the reason alone; the name rides on the path.
    $this->assertStringNotContainsString('subject', (string) $violation->getMessage());
  }

  /**
   * Inputs whose value fails a constraint at a known place.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\InputDefinitionInterface, mixed, string, string}>
   *   The definition, the value, the expected path and the constraint class.
   */
  public static function failingInputs(): iterable {
    $choice = ['Choice' => ['choices' => ['draft', 'published']]];
    yield 'top-level input failing NotNull' => [
      new InputDefinition(data_type: 'string', label: 'Title', description: 'The title.', required: TRUE),
      NULL,
      'subject',
      NotNull::class,
    ];
    yield 'top-level input failing Choice' => [
      new InputDefinition(data_type: 'string', label: 'Status', description: 'The status.', required: TRUE, default_value: NULL, constraints: $choice),
      'archived',
      'subject',
      Choice::class,
    ];
    yield 'list item failing Choice' => [
      new ListInputDefinition(label: 'Statuses', description: 'The statuses.', required: TRUE, item_definition: new InputDefinition(data_type: 'string', label: 'Status', description: 'A status.', required: TRUE, default_value: NULL, constraints: $choice)),
      ['draft', 'archived'],
      'subject.1',
      Choice::class,
    ];
    yield 'map property failing Choice' => [
      new MapInputDefinition(label: 'Document', description: 'A document.', required: TRUE, default_value: NULL, constraints: [], property_definitions: [
        'status' => new InputDefinition(data_type: 'string', label: 'Status', description: 'The status.', required: TRUE, default_value: NULL, constraints: $choice),
      ]),
      ['status' => 'archived'],
      'subject.status',
      Choice::class,
    ];
    yield 'map property failing NotNull' => [
      new MapInputDefinition(label: 'Document', description: 'A document.', required: TRUE, default_value: NULL, constraints: [], property_definitions: [
        'status' => new InputDefinition(data_type: 'string', label: 'Status', description: 'The status.', required: TRUE),
      ]),
      ['status' => NULL],
      'subject.status',
      NotNull::class,
    ];
    yield 'required map property that is absent' => [
      new MapInputDefinition(label: 'Document', description: 'A document.', required: TRUE, default_value: NULL, constraints: [], property_definitions: [
        'title' => new InputDefinition(data_type: 'string', label: 'Title', description: 'The title.', required: FALSE),
        'status' => new InputDefinition(data_type: 'string', label: 'Status', description: 'The status.', required: TRUE),
      ]),
      ['title' => 'About us'],
      'subject.status',
      NotNull::class,
    ];
    yield 'list item of a map property failing Choice' => [
      new MapInputDefinition(label: 'Document', description: 'A document.', required: TRUE, default_value: NULL, constraints: [], property_definitions: [
        'rows' => new ListInputDefinition(label: 'Rows', description: 'The rows.', required: TRUE, item_definition: new MapInputDefinition(label: 'Row', description: 'A row.', required: TRUE, default_value: NULL, constraints: [], property_definitions: [
          'status' => new InputDefinition(data_type: 'string', label: 'Status', description: 'The status.', required: TRUE, default_value: NULL, constraints: $choice),
        ])),
      ]),
      ['rows' => [['status' => 'draft'], ['status' => 'archived']]],
      'subject.rows.1.status',
      Choice::class,
    ];
  }

  /**
   * Different failures on one tool stay distinguishable by constraint.
   *
   * The reason a caller reads the constraint is to branch on it, so a
   * NotNull and a Choice failure in the same validateInputs() pass must
   * report different classes.
   */
  public function testFailuresOfOneToolReportDifferentConstraints(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('plain_structure_tool');
    $this->assertInstanceOf(TypedInputsInterface::class, $tool);
    $choice = ['Choice' => ['choices' => ['draft', 'published']]];
    $tool->setInputDefinitions([
      'title' => new InputDefinition(data_type: 'string', label: 'Title', description: 'The title.', required: TRUE),
      'status' => new InputDefinition(data_type: 'string', label: 'Status', description: 'The status.', required: TRUE, default_value: NULL, constraints: $choice),
    ]);
    $tool->setInputValue('title', NULL);
    $tool->setInputValue('status', 'archived');

    $violations = $tool->validateInputs();
    $this->assertCount(2, $violations, (string) $violations);
    $this->assertSame('title', $violations->get(0)->getPropertyPath());
    $this->assertInstanceOf(NotNull::class, $violations->get(0)->getConstraint());
    $this->assertSame('status', $violations->get(1)->getPropertyPath());
    $this->assertInstanceOf(Choice::class, $violations->get(1)->getConstraint());
  }

  /**
   * Creates the plain structure tool with the given input as its only one.
   *
   * The tool's own inputs are all optional, but dropping them keeps every
   * violation reported belonging to the given input.
   *
   * @param string $name
   *   The input name.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition.
   */
  private function createToolWithInput(string $name, InputDefinitionInterface $definition): ToolInterface {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('plain_structure_tool');
    $this->assertInstanceOf(ToolInterface::class, $tool);
    $tool->setInputDefinitions([$name => $definition]);
    return $tool;
  }

}
