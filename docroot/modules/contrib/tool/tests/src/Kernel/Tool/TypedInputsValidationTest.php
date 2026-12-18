<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\Logger\RfcLogLevel;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\FailureCategory;
use Drupal\tool\ToolMessages;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool\TypedData\EntityInputDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\Validator\Exception\MissingOptionsException;

/**
 * Tests validation for typed tool inputs.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\TypedInputsTrait
 */
#[RunTestsInSeparateProcesses]
class TypedInputsValidationTest extends KernelTestBase {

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
   * Tests validateInputs() convenience method returns violations directly.
   *
   * @covers ::validateInputs
   */
  public function testValidateInputsReturnsViolationsWithoutThrowing(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    // No input set — required 'number' input is missing.
    $violations = $tool->validateInputs();
    $this->assertGreaterThan(0, $violations->count());
    $this->assertSame('number', $violations->get(0)->getPropertyPath());
  }

  /**
   * Tests validateInputs() handles an explicitly NULL required input.
   *
   * @covers ::validateInputs
   */
  public function testValidateInputsReturnsViolationForExplicitNull(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    $tool->setInputValue('number', NULL);

    $violations = $tool->validateInputs();
    $this->assertGreaterThan(0, $violations->count());
    $this->assertSame('number', $violations->get(0)->getPropertyPath());
  }

  /**
   * Tests validateInputs() handles an explicitly NULL configuration value.
   *
   * @covers ::validateInputs
   */
  public function testValidateInputsReturnsViolationForNullConfiguration(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    $tool->setConfiguration(['number' => NULL]);

    $violations = $tool->validateInputs();
    $this->assertGreaterThan(0, $violations->count());
    $this->assertSame('number', $violations->get(0)->getPropertyPath());
  }

  /**
   * Tests an empty context resolves to its definition default.
   *
   * @covers ::validateInputs
   */
  public function testValidateInputsUsesDefaultForExplicitNullContexts(): void {
    foreach (['input', 'configuration'] as $source) {
      $tool = $this->toolManager->createInstance('numeric_input_tool');
      $tool->getInputDefinition('number')->setDefaultValue(7);
      if ($source === 'input') {
        $tool->setInputValue('number', NULL);
      }
      else {
        $tool->setConfiguration(['number' => NULL]);
      }

      $this->assertCount(0, $tool->validateInputs(), $source);
      $this->assertSame(7, $tool->getExecutableValue('number'), $source);
    }
  }

  /**
   * Tests validateInputs() returns empty list for valid inputs.
   *
   * @covers ::validateInputs
   */
  public function testValidateInputsPassesWithValidInputs(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    $tool->setInputValue('number', 42);

    $violations = $tool->validateInputs();
    $this->assertCount(0, $violations);
  }

  /**
   * Tests every item in a multiple input is validated.
   *
   * @covers ::validateInputValue
   */
  public function testValidatesAllMultipleInputItems(): void {
    $violations = $this->getTool()->validateInputValue(
      $this->getMultipleStringDefinition(),
      ['valid', 'x', 'y'],
    );

    $this->assertCount(2, $violations);
    $this->assertSame(['x', 'y'], array_map(
      static fn($violation) => $violation->getInvalidValue(),
      iterator_to_array($violations),
    ));
    // The path names the failing position so a caller correcting a long
    // list knows which element to fix (#3582982, #3583065).
    $this->assertSame('1', $violations->get(0)->getPropertyPath());
    $this->assertSame('2', $violations->get(1)->getPropertyPath());
  }

  /**
   * Tests valid multiple input items produce no violations.
   *
   * @covers ::validateInputValue
   */
  public function testValidMultipleInputItemsPassValidation(): void {
    $violations = $this->getTool()->validateInputValue(
      $this->getMultipleStringDefinition(),
      ['valid', 'also valid'],
    );

    $this->assertCount(0, $violations);
  }

  /**
   * Tests an empty required multiple input is valid without a count constraint.
   *
   * Required validates that an input value is present; a minimum item count
   * must be expressed with an explicit Count constraint.
   *
   * @covers ::validateInputValue
   */
  public function testRequiredMultipleInputAllowsEmptyArray(): void {
    $violations = $this->getTool()->validateInputValue(
      $this->getMultipleStringDefinition(),
      [],
    );

    $this->assertCount(0, $violations);
  }

  /**
   * Tests every item in a ListInputDefinition is validated.
   *
   * List definitions have isMultiple() FALSE with data type 'list', so they
   * bypass the multiple-input branch; typed-data validation does not surface
   * ItemList item violations either, making the explicit per-item pass the
   * only gate (#3582982).
   *
   * @covers ::validateInputValue
   */
  public function testValidatesListDefinitionItems(): void {
    $tool = $this->toolManager->createInstance('coercion_test_tool');
    $definition = $tool->getInputDefinition('numbers');

    $violations = $tool->validateInputValue($definition, ['not an int', 5]);
    $this->assertCount(1, $violations);
    $this->assertSame('0', $violations->get(0)->getPropertyPath());

    $this->assertCount(0, $tool->validateInputValue($definition, [1, 2, 3]));
  }

  /**
   * Provides values for a list declaring constraints on itself and its items.
   *
   * @return \Generator
   *   Cases of [list value, expected violation messages as plain text].
   */
  public static function listConstraintProvider(): \Generator {
    yield 'too few items' => [
      ['abcd'],
      ['This collection should contain 2 elements or more.'],
    ];
    yield 'item too short' => [
      ['abcd', 'x'],
      ['1: This value is too short. It should have 3 characters or more.'],
    ];
    yield 'empty list' => [
      [],
      ['This collection should contain 2 elements or more.'],
    ];
  }

  /**
   * Tests the constraints declared on a ListInputDefinition are validated.
   *
   * The list's own constraints, such as Count, bind the list as a whole,
   * while the item definition's constraints bind each item. Each failure is
   * reported once: item violations must not repeat at the list level.
   *
   * @param array $value
   *   The list value.
   * @param string[] $expected
   *   The expected violations as plain text, each prefixed with its property
   *   path when it has one.
   *
   * @covers ::validateInputValue
   * @dataProvider listConstraintProvider
   */
  #[DataProvider('listConstraintProvider')]
  public function testValidatesListDefinitionConstraints(array $value, array $expected): void {
    $violations = $this->getTool()->validateInputValue(
      $this->getConstrainedListDefinition(),
      $value,
    );

    $this->assertCount(count($expected), $violations);
    $this->assertSame($expected, array_map(
      static fn($violation) => ($violation->getPropertyPath() === '' ? '' : $violation->getPropertyPath() . ': ') . strip_tags((string) $violation->getMessage()),
      iterator_to_array($violations),
    ));
  }

  /**
   * Provides values for a map declaring constraints on itself and its members.
   *
   * @return \Generator
   *   Cases of [map value, expected violation messages as plain text].
   */
  public static function mapConstraintProvider(): \Generator {
    yield 'too few properties' => [
      ['primary' => 'abcd'],
      ['This collection should contain 2 elements or more.'],
    ];
    yield 'property too short' => [
      ['secondary' => 'x'],
      [
        'secondary: This value is too short. It should have 3 characters or more.',
        'This collection should contain 2 elements or more.',
      ],
    ];
    yield 'empty map' => [
      [],
      ['This collection should contain 2 elements or more.'],
    ];
  }

  /**
   * Tests the constraints declared on a MapInputDefinition are validated.
   *
   * The map's own constraints, such as Count, bind the map as a whole -
   * Count counts its properties - while each property's constraints bind
   * that property. Each failure is reported once: property violations must
   * not repeat at the map level.
   *
   * @param array $value
   *   The map value.
   * @param string[] $expected
   *   The expected violations as plain text, each prefixed with its property
   *   path when it has one.
   *
   * @covers ::validateInputValue
   * @dataProvider mapConstraintProvider
   */
  #[DataProvider('mapConstraintProvider')]
  public function testValidatesMapDefinitionConstraints(array $value, array $expected): void {
    if (version_compare(\Drupal::VERSION, '11.0.0', '<')) {
      $this->markTestSkipped('Core 10 recurses into map properties and entity fields on a non-root validation with explicit constraints; see https://www.drupal.org/project/tool/issues/3583093');
    }
    $violations = $this->getTool()->validateInputValue(
      $this->getConstrainedMapDefinition(),
      $value,
    );

    $this->assertCount(count($expected), $violations);
    $this->assertSame($expected, array_map(
      static fn($violation) => ($violation->getPropertyPath() === '' ? '' : $violation->getPropertyPath() . ': ') . strip_tags((string) $violation->getMessage()),
      iterator_to_array($violations),
    ));
  }

  /**
   * Tests a structure-reading constraint on a map input through the tool.
   *
   * ComplexData names a property the map declares, so validateInputs()
   * reports its Length violation once, on that property, rather than
   * throwing because the property is unknown (#3583060).
   *
   * @covers ::validateInputs
   * @covers ::validateDeclaredConstraints
   */
  public function testStructureReadingMapConstraintThroughValidateInputs(): void {
    $tool = $this->getTool();
    $tool->setInputDefinitions([
      'product' => new MapInputDefinition(
        label: 'Product',
        description: 'A product with a stock keeping unit.',
        constraints: ['ComplexData' => ['sku' => ['Length' => ['min' => 3]]]],
        property_definitions: [
          'sku' => new InputDefinition(
            data_type: 'string',
            label: 'SKU',
            description: 'The stock keeping unit.',
          ),
        ],
      ),
    ]);

    $tool->setInputValue('product', ['sku' => 'x']);
    $violations = $tool->validateInputs();
    $this->assertCount(1, $violations);
    $this->assertSame('product.sku', $violations->get(0)->getPropertyPath());
    $this->assertSame(
      'This value is too short. It should have 3 characters or more.',
      strip_tags((string) $violations->get(0)->getMessage()),
    );

    $tool->setInputValue('product', ['sku' => 'abcd']);
    $this->assertCount(0, $tool->validateInputs());
  }

  /**
   * Provides values for a map declaring a structure-reading constraint.
   *
   * @return \Generator
   *   Cases of [map constraints, map value, expected violations as pairs of
   *   property path and plain text message].
   */
  public static function structureReadingMapConstraintProvider(): \Generator {
    $sku_length = ['ComplexData' => ['sku' => ['Length' => ['min' => 3]]]];
    yield 'property too short' => [
      $sku_length,
      ['sku' => 'x'],
      [['sku', 'This value is too short. It should have 3 characters or more.']],
    ];
    yield 'valid property' => [$sku_length, ['sku' => 'abcd'], []];
    yield 'property with constraints of its own' => [
      ['ComplexData' => ['code' => ['Regex' => ['pattern' => '/^[a-z]+$/']]]],
      ['code' => 'X'],
      [
        ['code', 'This value is too short. It should have 3 characters or more.'],
        ['code', 'This value is not valid.'],
      ],
    ];
    yield 'property of the wrong type' => [
      $sku_length,
      ['sku' => ['x']],
      [['sku', 'This input must be a string.']],
    ];
    yield 'nested map that is not an array' => [
      ['ComplexData' => ['settings' => ['NotNull' => []]]],
      ['settings' => 'text'],
      [
        ['settings', 'Invalid values given. Values must be represented as an associative array.'],
      ],
    ];
    yield 'count after a property of the wrong type' => [
      $sku_length + ['Count' => ['min' => 2]],
      ['sku' => ['x']],
      [
        ['sku', 'This input must be a string.'],
        ['', 'This collection should contain 2 elements or more.'],
      ],
    ];
    yield 'count after reading an absent property' => [
      ['ComplexData' => ['code' => ['NotNull' => []]], 'Count' => ['max' => 1]],
      ['sku' => 'abcd'],
      [['code', 'This value should not be null.']],
    ];
  }

  /**
   * Tests a map's structure-reading constraints run against its properties.
   *
   * ComplexData reaches the properties the map declares, and each fault is
   * reported once: the constraints a property declares for itself run in the
   * property walk only, and a property value the walk already rejected does
   * not make the map's own constraints throw (#3583060).
   *
   * @param array $constraints
   *   The constraints declared on the map.
   * @param array $value
   *   The map value.
   * @param array $expected
   *   The expected violations as pairs of property path and plain text
   *   message.
   *
   * @covers ::validateInputValue
   * @covers ::validateDeclaredConstraints
   * @dataProvider structureReadingMapConstraintProvider
   */
  #[DataProvider('structureReadingMapConstraintProvider')]
  public function testValidatesStructureReadingMapConstraints(array $constraints, array $value, array $expected): void {
    if (version_compare(\Drupal::VERSION, '11.0.0', '<')) {
      $this->markTestSkipped('Core 10 recurses into map properties and entity fields on a non-root validation with explicit constraints; see https://www.drupal.org/project/tool/issues/3583093');
    }
    $violations = $this->getTool()->validateInputValue(
      $this->getStructuredMapDefinition($constraints),
      $value,
    );

    $this->assertSame($expected, array_map(
      static fn($violation) => [$violation->getPropertyPath(), strip_tags((string) $violation->getMessage())],
      iterator_to_array($violations),
    ));
  }

  /**
   * Tests a violation on an unlabeled list item names the input.
   *
   * The item of a list declared without a label, as method tools declare
   * them, carries no name of its own, so a message built from it names the
   * list instead.
   *
   * @covers ::validateInputValue
   */
  public function testUnlabeledListItemViolationNamesInput(): void {
    $definition = new ListInputDefinition('Accounts', 'Some accounts.', item_definition: new EntityInputDefinition('user', '', ''));
    $this->assertSame('', (string) $definition->getItemDefinition()->getLabel());

    $violations = $this->getTool()->validateInputValue($definition, ['not-an-entity']);
    $this->assertCount(1, $violations);
    $this->assertSame('0', $violations->get(0)->getPropertyPath());
    $this->assertSame('This input must be an entity.', (string) $violations->get(0)->getMessage());
  }

  /**
   * Tests a list property of a map validates its Count and each item.
   *
   * The list branch checks the Count the property declares on the list,
   * and each item keeps the Length its item definition declares.
   *
   * @covers ::validateInputValue
   */
  public function testValidatesListProperty(): void {
    $map_definition = new MapInputDefinition(
      label: 'Settings',
      description: 'A map holding a list property.',
      property_definitions: [
        'codes' => new ListInputDefinition(
          label: 'Codes',
          description: 'A count-constrained list of string codes.',
          constraints: ['Count' => ['min' => 1, 'max' => 2]],
          item_definition: new InputDefinition('string', '', '', TRUE, NULL, ['Length' => ['min' => 3]]),
        ),
      ],
    );

    $messages = static fn ($violations): array => array_map(
      static fn($violation) => ($violation->getPropertyPath() === '' ? '' : $violation->getPropertyPath() . ': ') . strip_tags((string) $violation->getMessage()),
      iterator_to_array($violations),
    );
    $this->assertSame(
      ['codes: This collection should contain 2 elements or less.'],
      $messages($this->getTool()->validateInputValue($map_definition, ['codes' => ['north', 'south', 'east']])),
    );
    $this->assertSame(
      ['codes: This collection should contain 1 element or more.'],
      $messages($this->getTool()->validateInputValue($map_definition, ['codes' => []])),
    );
    $this->assertSame(
      ['codes.1: This value is too short. It should have 3 characters or more.'],
      $messages($this->getTool()->validateInputValue($map_definition, ['codes' => ['north', 'x']])),
    );
    $this->assertCount(0, $this->getTool()->validateInputValue($map_definition, ['codes' => ['north', 'south']]));
  }

  /**
   * Provides map constraints declared in a way that cannot be validated.
   *
   * @return \Generator
   *   Cases of [map constraints, map value, expected exception class].
   */
  public static function invalidMapConstraintProvider(): \Generator {
    yield 'unknown constraint name' => [
      ['NoSuchConstraint' => []],
      ['sku' => 'abcd'],
      PluginNotFoundException::class,
    ];
    yield 'unknown constraint name with a rejected property' => [
      ['NoSuchConstraint' => []],
      ['sku' => ['x']],
      PluginNotFoundException::class,
    ];
    yield 'count without options' => [
      ['Count' => []],
      ['sku' => 'abcd'],
      MissingOptionsException::class,
    ];
    yield 'complex data naming an undeclared property' => [
      ['ComplexData' => ['color' => ['NotNull' => []]]],
      ['sku' => 'abcd'],
      \InvalidArgumentException::class,
    ];
  }

  /**
   * Tests an invalid map constraint declaration throws.
   *
   * The mistake is the tool author's, so it fails loudly in development
   * rather than being reported to a caller that cannot fix the definition.
   *
   * @param array $constraints
   *   The constraints declared on the map.
   * @param array $value
   *   The map value.
   * @param class-string<\Throwable> $exception
   *   The expected exception class.
   *
   * @covers ::validateDeclaredConstraints
   * @dataProvider invalidMapConstraintProvider
   */
  #[DataProvider('invalidMapConstraintProvider')]
  public function testInvalidMapConstraintThrows(array $constraints, array $value, string $exception): void {
    $this->expectException($exception);
    $this->getTool()->validateInputValue(
      $this->getStructuredMapDefinition($constraints),
      $value,
    );
  }

  /**
   * Tests a map's declared constraints do not validate an entity property.
   *
   * An entity input is checked for its type, not validated as a whole. A
   * constraint declared on the map reaches the entity property without
   * descending into its fields, so an unsaved account with no name or email
   * passes.
   *
   * @covers ::validateDeclaredConstraints
   */
  public function testDeclaredMapConstraintsSkipEntityValidation(): void {
    if (version_compare(\Drupal::VERSION, '11.0.0', '<')) {
      $this->markTestSkipped('Core 10 recurses into map properties and entity fields on a non-root validation with explicit constraints; see https://www.drupal.org/project/tool/issues/3583093');
    }
    $definition = new MapInputDefinition(
      label: 'Assignment',
      description: 'A map holding an account.',
      constraints: ['ComplexData' => ['account' => ['NotNull' => []]]],
      property_definitions: [
        'account' => new EntityInputDefinition(
          data_type: 'entity:user',
          label: 'Account',
          description: 'A user account.',
        ),
      ],
    );

    $violations = $this->getTool()->validateInputValue($definition, ['account' => User::create()]);
    $this->assertCount(0, $violations, (string) $violations);
  }

  /**
   * Tests items of a list nested inside a map are validated.
   *
   * Typed-data validation covers scalar map properties, but a list-typed
   * property hits the same ItemList hole one level down.
   *
   * @covers ::validateInputValue
   */
  public function testValidatesListItemsInsideMaps(): void {
    $map_definition = new MapInputDefinition(
      label: 'Settings',
      description: 'A map holding a list.',
      required: FALSE,
      property_definitions: [
        'numbers' => new ListInputDefinition(
          label: 'Numbers',
          description: 'A list of integers.',
          required: FALSE,
          item_definition: new InputDefinition(
            data_type: 'integer',
            label: 'Number',
            description: 'An integer item.',
          ),
        ),
      ],
    );

    $violations = $this->getTool()->validateInputValue($map_definition, [
      'numbers' => ['not an int'],
    ]);
    $this->assertCount(1, $violations);
    $this->assertSame('numbers.0', $violations->get(0)->getPropertyPath());

    $this->assertCount(0, $this->getTool()->validateInputValue($map_definition, [
      'numbers' => [1, 2],
    ]));
  }

  /**
   * Tests the caller message for an array sent to a constrained string input.
   *
   * Reproduces the report in #3583082: the Regex validator throws on the
   * array, and its Symfony text ("Expected argument of type ... given")
   * reached the caller. The type is now checked before any other constraint
   * (#3583098), so the caller reads which type the input takes instead.
   *
   * The input is named once: its identity rides on the violation's property
   * path and the message is the reason alone; the text rendering prefixes
   * the name from the path (#3583085).
   */
  public function testArrayToConstrainedStringInputMessage(): void {
    $tool = $this->getTool();
    $tool->setInputDefinitions([
      'code' => new InputDefinition(
        data_type: 'string',
        label: 'Code',
        description: 'A pattern-constrained string.',
        constraints: ['Regex' => ['pattern' => '/^[a-z]{3}-\d{2}$/']],
      ),
    ]);
    $tool->setInputValue('code', ['x']);

    $violations = $tool->validateInputs();
    $this->assertCount(1, $violations);

    // The input is named once, from the property path (#3583085).
    $this->assertSame('code', $violations->get(0)->getPropertyPath());
    $this->assertSame('code: This input must be a string.', ToolMessages::violationList($violations));
  }

  /**
   * Tests a value of the wrong type names the type the input takes.
   *
   * The wording is the input schema's, so an agent is asked for what the
   * schema it read advertises.
   *
   * @covers ::validateInputValue
   * @dataProvider wrongPrimitiveTypeProvider
   */
  #[DataProvider('wrongPrimitiveTypeProvider')]
  public function testWrongPrimitiveTypeNamesTheType(string $data_type, mixed $value, string $expected, array $constraints = []): void {
    $tool = $this->getTool();
    $tool->setInputDefinitions([
      'value' => new InputDefinition(
        data_type: $data_type,
        label: 'Value',
        description: 'A typed value.',
        constraints: $constraints,
      ),
    ]);
    $tool->setInputValue('value', $value);

    $this->assertSame("value: $expected", ToolMessages::violationList($tool->validateInputs()));
  }

  /**
   * Provides values that do not fit their data type.
   */
  public static function wrongPrimitiveTypeProvider(): array {
    return [
      'string' => ['string', ['x'], 'This input must be a string.'],
      'email' => ['email', ['x'], 'This input must be a string.'],
      'integer' => ['integer', 'many', 'This input must be an integer.'],
      'timestamp' => ['timestamp', ['x'], 'This input must be an RFC 3339 date-time or a Unix timestamp in seconds.'],
      'timespan' => ['timespan', 'many', 'This input must be an integer.'],
      'float' => ['float', 'many', 'This input must be a number.'],
      'decimal' => ['decimal', 'many', 'This input must be a decimal number formatted as a string.'],
      'boolean' => ['boolean', 'maybe', 'This input must be true or false.'],
      'uri' => ['uri', 'example.com', 'This input must be a URI with a scheme.'],
      'datetime_iso8601' => [
        'datetime_iso8601',
        'not a date',
        'This input must be an RFC 3339 date-time, or a date alone as YYYY-MM-DD.',
      ],
      'datetime_iso8601 date only' => [
        'datetime_iso8601',
        'not a date',
        'This input must be a date as YYYY-MM-DD.',
        ['DateOnly' => []],
      ],
      'datetime_iso8601 date-time' => [
        'datetime_iso8601',
        'not a date',
        'This input must be an RFC 3339 date-time.',
        ['DateTime' => []],
      ],
      'duration_iso8601' => ['duration_iso8601', 'not a duration', 'This input must be an ISO 8601 duration.'],
      // Core's validator throws on an array for these, so it never sees one.
      'decimal array' => ['decimal', ['1.5'], 'This input must be a decimal number formatted as a string.'],
      'float array' => ['float', ['1.5'], 'This input must be a number.'],
      'boolean array' => ['boolean', [TRUE], 'This input must be true or false.'],
      'uri array' => ['uri', ['https://example.com'], 'This input must be a URI with a scheme.'],
      'datetime_iso8601 array' => [
        'datetime_iso8601',
        ['2026-10-22'],
        'This input must be an RFC 3339 date-time, or a date alone as YYYY-MM-DD.',
      ],
      'duration_iso8601 array' => ['duration_iso8601', ['P1D'], 'This input must be an ISO 8601 duration.'],
    ];
  }

  /**
   * Tests nested positions ride on the path below the input name.
   *
   * The top-level input name is the path (#3583085) and each position
   * inside it joins on below it: "codes.0" for a list item, "product.sku"
   * for a map property walked by its own definition, the same shape a
   * property reported by a ComplexData constraint has. The message is the
   * reason alone (#3583065).
   */
  public function testNestedPositionsRideOnThePath(): void {
    $tool = $this->getTool();
    $tool->setInputDefinitions([
      'codes' => new ListInputDefinition(
        label: 'Codes',
        description: 'Short codes.',
        item_definition: new InputDefinition('string', '', '', TRUE, NULL, ['Length' => ['min' => 3]]),
      ),
      'product' => new MapInputDefinition(
        label: 'Product',
        description: 'A product.',
        property_definitions: [
          'sku' => new InputDefinition(
            data_type: 'string',
            label: 'SKU',
            description: 'The stock keeping unit.',
            constraints: ['Length' => ['min' => 3]],
          ),
        ],
      ),
    ]);
    $tool->setInputValue('codes', ['ab']);
    $tool->setInputValue('product', ['sku' => 'x']);

    $pairs = [];
    foreach ($tool->validateInputs() as $violation) {
      $pairs[] = [$violation->getPropertyPath(), strip_tags((string) $violation->getMessage())];
    }
    $this->assertContains(['codes.0', 'This value is too short. It should have 3 characters or more.'], $pairs);
    $this->assertContains(['product.sku', 'This value is too short. It should have 3 characters or more.'], $pairs);
  }

  /**
   * Tests an unexpected exception in validation is not reported as input.
   *
   * An unknown constraint throws PluginNotFoundException, whose message lists
   * every constraint plugin ID. Validation lets it through, and execute()
   * reports it once as a Runtime failure naming only its type (#3583090).
   */
  public function testUnexpectedExceptionIsRuntimeFailure(): void {
    $logger = $this->addBufferingLogger();
    $tool = $this->getToolWithUnknownConstraint();

    try {
      $tool->validateInputs();
      $this->fail('validateInputs() did not let the exception through.');
    }
    catch (PluginNotFoundException) {
    }
    $this->assertSame([], $logger->cleanLogs());

    $tool->execute();
    $result = $tool->getResult();
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
    $this->assertSame('Tool execution failed: ' . PluginNotFoundException::class . '. The full error has been logged.', (string) $result->getMessage());
    $logs = $logger->cleanLogs();
    $this->assertCount(1, $logs);
    $this->assertStringContainsString('NoSuchConstraint', strtr($logs[0][1], $logs[0][2]));
  }

  /**
   * Tests an unexpected exception in validation denies access and is logged.
   */
  public function testUnexpectedExceptionDeniesAccess(): void {
    $logger = $this->addBufferingLogger();
    $access = $this->getToolWithUnknownConstraint()->access(NULL, TRUE);
    $this->assertInstanceOf(AccessResultReasonInterface::class, $access);
    $this->assertTrue($access->isForbidden());
    $this->assertSame('Tool input validation failed.', $access->getReason());
    $logs = $logger->cleanLogs();
    $this->assertCount(1, $logs);
    $this->assertSame(RfcLogLevel::ERROR, $logs[0][0]);
    $this->assertStringContainsString('NoSuchConstraint', strtr($logs[0][1], $logs[0][2]));
  }

  /**
   * Adds a logger that keeps the records for the test to read.
   */
  protected function addBufferingLogger(): BufferingLogger {
    $logger = new BufferingLogger();
    $this->container->get('logger.factory')->addLogger($logger);
    return $logger;
  }

  /**
   * Gets a tool whose only input declares a constraint that does not exist.
   */
  protected function getToolWithUnknownConstraint(): ToolInterface {
    $tool = $this->getTool();
    $tool->setInputDefinitions([
      'code' => new InputDefinition(
        data_type: 'string',
        label: 'Code',
        description: 'A string with an unknown constraint.',
        constraints: ['NoSuchConstraint' => []],
      ),
    ]);
    $tool->setInputValue('code', 'abc');
    return $tool;
  }

  /**
   * Gets a tool instance that exposes typed input validation.
   */
  protected function getTool(): ToolInterface {
    return $this->toolManager->createInstance('no_requirements_tool');
  }

  /**
   * Gets a list definition declaring constraints on the list and its items.
   */
  protected function getConstrainedListDefinition(): ListInputDefinition {
    return new ListInputDefinition(
      label: 'Codes',
      description: 'A count-constrained list of strings.',
      constraints: ['Count' => ['min' => 2]],
      item_definition: new InputDefinition(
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
  protected function getConstrainedMapDefinition(): MapInputDefinition {
    return new MapInputDefinition(
      label: 'Codes',
      description: 'A count-constrained map of strings.',
      constraints: ['Count' => ['min' => 2]],
      property_definitions: [
        'primary' => new InputDefinition(
          data_type: 'string',
          label: 'Primary',
          description: 'A length-constrained string property.',
          required: FALSE,
          constraints: ['Length' => ['min' => 3]],
        ),
        'secondary' => new InputDefinition(
          data_type: 'string',
          label: 'Secondary',
          description: 'A length-constrained string property.',
          required: FALSE,
          constraints: ['Length' => ['min' => 3]],
        ),
      ],
    );
  }

  /**
   * Gets a map definition with plain, constrained and nested properties.
   *
   * @param array $constraints
   *   The constraints declared on the map itself.
   */
  protected function getStructuredMapDefinition(array $constraints): MapInputDefinition {
    return new MapInputDefinition(
      label: 'Product',
      description: 'A product with typed properties.',
      constraints: $constraints,
      property_definitions: [
        'sku' => new InputDefinition(
          data_type: 'string',
          label: 'SKU',
          description: 'The stock keeping unit.',
          required: FALSE,
        ),
        'code' => new InputDefinition(
          data_type: 'string',
          label: 'Code',
          description: 'A length-constrained code.',
          required: FALSE,
          constraints: ['Length' => ['min' => 3]],
        ),
        'settings' => new MapInputDefinition(
          label: 'Settings',
          description: 'A nested map.',
          required: FALSE,
          property_definitions: [
            'mode' => new InputDefinition(
              data_type: 'string',
              label: 'Mode',
              description: 'A mode name.',
              required: FALSE,
            ),
          ],
        ),
      ],
    );
  }

  /**
   * Gets a required list of strings with a per-item constraint.
   */
  protected function getMultipleStringDefinition(): ListInputDefinition {
    return new ListInputDefinition(
      label: 'Tags',
      description: 'Multiple string values.',
      item_definition: new InputDefinition('string', '', '', TRUE, NULL, ['Length' => ['min' => 2]]),
    );
  }

}
