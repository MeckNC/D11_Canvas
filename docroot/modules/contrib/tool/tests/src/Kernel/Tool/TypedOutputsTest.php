<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\Exception\MissingOptionsException;

/**
 * Tests the untested remainder of TypedOutputsTrait.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\TypedOutputsTrait
 */
#[RunTestsInSeparateProcesses]
class TypedOutputsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * The tool plugin manager.
   *
   * @var \Drupal\tool\Tool\ToolManager
   */
  protected ToolManager $toolManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->toolManager = $this->container->get('plugin.manager.tool');
  }

  /**
   * Tests validateOutputs() passes for a valid set output.
   *
   * @covers ::validateOutputs
   * @covers ::setOutputValue
   */
  public function testValidateOutputsCleanPass(): void {
    $tool = $this->toolManager->createInstance('greeting_tool');
    $tool->setOutputValue('message', 'A valid string message.');

    $this->assertCount(0, $tool->validateOutputs());
  }

  /**
   * Tests validateOutputs() reports a violation for an invalid output.
   *
   * A structurally wrong value for a string output must produce a violation
   * rather than passing silently or throwing.
   *
   * @covers ::validateOutputs
   * @covers ::setOutputValue
   */
  public function testValidateOutputsReportsViolation(): void {
    $tool = $this->toolManager->createInstance('greeting_tool');
    $tool->setOutputValue('message', ['not' => 'a string']);

    $this->assertGreaterThan(0, $tool->validateOutputs()->count());
  }

  /**
   * Tests setOutputValue() against an undeclared output name throws.
   *
   * @covers ::setOutputValue
   * @covers ::getOutputDefinition
   */
  public function testSetOutputValueUndeclaredNameThrows(): void {
    $tool = $this->toolManager->createInstance('greeting_tool');
    $this->expectException(ContextException::class);
    $tool->setOutputValue('nonexistent', 'value');
  }

  /**
   * Provides values for a list declaring constraints on itself and its items.
   *
   * @return \Generator
   *   Cases of [list value, expected violation messages as plain text].
   */
  public static function listConstraintProvider(): \Generator {
    yield 'in bounds' => [
      ['abcd', 'north'],
      [],
    ];
    yield 'too few items' => [
      ['abcd'],
      ['codes: This collection should contain 2 elements or more.'],
    ];
    yield 'too many items' => [
      ['abcd', 'north', 'south', 'east'],
      ['codes: This collection should contain 3 elements or less.'],
    ];
    yield 'item too short' => [
      ['abcd', 'x'],
      ['codes.1: This value is too short. It should have 3 characters or more.'],
    ];
    yield 'empty list' => [
      [],
      ['codes: This collection should contain 2 elements or more.'],
    ];
  }

  /**
   * Tests the constraints declared on a ListOutputDefinition are validated.
   *
   * The list's own constraints, such as Count, bind the list as a whole,
   * while the item definition's constraints bind each item. Each failure is
   * reported once.
   *
   * @param array $value
   *   The list value.
   * @param string[] $expected
   *   The expected violations as plain text, each prefixed with its path.
   *
   * @covers ::validateOutputs
   * @dataProvider listConstraintProvider
   */
  #[DataProvider('listConstraintProvider')]
  public function testValidatesListOutputConstraints(array $value, array $expected): void {
    $this->assertSame($expected, $this->validateOutput($this->getConstrainedListDefinition(), $value));
  }

  /**
   * Provides values for a map declaring constraints on itself and its members.
   *
   * @return \Generator
   *   Cases of [map value, expected violation messages as plain text].
   */
  public static function mapConstraintProvider(): \Generator {
    yield 'in bounds' => [
      ['primary' => 'abcd', 'secondary' => 'north'],
      [],
    ];
    yield 'too few properties' => [
      ['primary' => 'abcd'],
      ['codes: This collection should contain 2 elements or more.'],
    ];
    yield 'property too short' => [
      ['secondary' => 'x'],
      [
        'codes.secondary: This value is too short. It should have 3 characters or more.',
        'codes: This collection should contain 2 elements or more.',
      ],
    ];
    yield 'empty map' => [
      [],
      ['codes: This collection should contain 2 elements or more.'],
    ];
  }

  /**
   * Tests the constraints declared on a MapOutputDefinition are validated.
   *
   * The map's own constraints, such as Count, bind the map as a whole -
   * Count counts its properties - while each property's constraints bind
   * that property.
   *
   * @param array $value
   *   The map value.
   * @param string[] $expected
   *   The expected violations as plain text, each prefixed with its path.
   *
   * @covers ::validateOutputs
   * @dataProvider mapConstraintProvider
   */
  #[DataProvider('mapConstraintProvider')]
  public function testValidatesMapOutputConstraints(array $value, array $expected): void {
    if (version_compare(\Drupal::VERSION, '11.0.0', '<')) {
      $this->markTestSkipped('Core 10 recurses into map properties and entity fields on a non-root validation with explicit constraints; see https://www.drupal.org/project/tool/issues/3583093');
    }
    $this->assertSame($expected, $this->validateOutput($this->getConstrainedMapDefinition(), $value));
  }

  /**
   * Tests a Count declared on a map output without properties is validated.
   *
   * @covers ::validateOutputs
   */
  public function testValidatesPropertylessMapOutputCount(): void {
    $map = new MapOutputDefinition(
      label: 'Codes',
      description: 'A count-constrained map without declared properties.',
      constraints: ['Count' => ['max' => 1]],
    );
    $this->assertSame([], $this->validateOutput($map, ['primary' => 'abcd']));
    $this->assertSame(
      ['codes: This collection should contain 1 element or less.'],
      $this->validateOutput($map, ['primary' => 'abcd', 'secondary' => 'north']),
    );
  }

  /**
   * Tests a required list or map output without Count accepts an empty value.
   *
   * A minimum is expressed with an explicit Count (#3583040).
   *
   * @covers ::validateOutputs
   */
  public function testRequiredOutputWithoutCountAcceptsEmpty(): void {
    $list = new ListOutputDefinition(
      label: 'Codes',
      description: 'A required list of strings.',
      item_definition: new OutputDefinition('string', 'Code', 'A string item.'),
    );
    $this->assertTrue($list->isRequired());
    $this->assertSame([], $this->validateOutput($list, []));

    $map = new MapOutputDefinition(
      label: 'Codes',
      description: 'A required map of strings.',
      property_definitions: [
        'primary' => new OutputDefinition('string', 'Primary', 'A string property.', required: FALSE),
      ],
    );
    $this->assertTrue($map->isRequired());
    $this->assertSame([], $this->validateOutput($map, []));
  }

  /**
   * Tests an invalid list or map output constraint declaration throws.
   *
   * The mistake is the tool author's, so it fails loudly in development
   * rather than being reported as an output violation, as on an input.
   *
   * @covers ::validateOutputs
   */
  public function testInvalidOutputConstraintThrows(): void {
    $definition = $this->getConstrainedListDefinition();
    $definition->setConstraints(['Count' => []]);
    $this->expectException(MissingOptionsException::class);
    $this->validateOutput($definition, ['abcd']);
  }

  /**
   * Sets an output declared with a definition and validates the tool.
   *
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface $definition
   *   The definition, declared as the "codes" output.
   * @param mixed $value
   *   The output value.
   *
   * @return string[]
   *   The violations as plain text, each prefixed with its path.
   */
  protected function validateOutput(OutputDefinitionInterface $definition, mixed $value): array {
    $tool = $this->toolManager->createInstance('greeting_tool');
    assert($tool instanceof ToolInterface);
    $tool_definition = $tool->getPluginDefinition();
    assert($tool_definition instanceof ToolDefinition);
    $tool_definition->addOutputDefinition('codes', $definition);
    $tool->setOutputValue('message', 'A valid string message.');
    $tool->setOutputValue('codes', $value);
    return array_map(
      static fn($violation) => $violation->getPropertyPath() . ': ' . strip_tags((string) $violation->getMessage()),
      iterator_to_array($tool->validateOutputs()),
    );
  }

  /**
   * Gets a list definition declaring constraints on the list and its items.
   */
  protected function getConstrainedListDefinition(): ListOutputDefinition {
    return new ListOutputDefinition(
      label: 'Codes',
      description: 'A count-constrained list of strings.',
      constraints: ['Count' => ['min' => 2, 'max' => 3]],
      item_definition: new OutputDefinition(
        data_type: 'string',
        label: 'Code',
        description: 'A length-constrained string item.',
        constraints: ['Length' => ['min' => 3]],
      ),
    );
  }

  /**
   * Gets a map definition declaring constraints on the map and its members.
   */
  protected function getConstrainedMapDefinition(): MapOutputDefinition {
    return new MapOutputDefinition(
      label: 'Codes',
      description: 'A count-constrained map of strings.',
      constraints: ['Count' => ['min' => 2]],
      property_definitions: [
        'primary' => new OutputDefinition(
          data_type: 'string',
          label: 'Primary',
          description: 'A length-constrained string property.',
          required: FALSE,
          constraints: ['Length' => ['min' => 3]],
        ),
        'secondary' => new OutputDefinition(
          data_type: 'string',
          label: 'Secondary',
          description: 'A length-constrained string property.',
          required: FALSE,
          constraints: ['Length' => ['min' => 3]],
        ),
      ],
    );
  }

}
