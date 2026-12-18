<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Matrix;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Snapshot tests for every input shape on the schema matrix tool.
 *
 * One assertion per (data type × configuration) combination, pinning the
 * exact JSON Schema the tool module advertises to invokers. Invokers such as
 * the MCP bridge validate arguments against this schema strictly before the
 * tool ever sees them, so any drift here is a wire-contract change.
 *
 * Scalar leaves come from core's schema-aware normalizers on 11.1+ cores
 * and from LegacyTypedDataNormalizer on older ones. A nullable scalar is
 * spelled `type: [T, null]` on both: the `oneOf` core emits is rewritten so
 * clients see one shape (#3583114). Where the two paths still differ, such
 * as the timestamp, each case pins both shapes.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class InputSchemaMatrixTest extends KernelTestBase {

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
   * The full normalized input schema of schema_matrix_tool.
   *
   * @var array
   */
  protected array $schema;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $tool = $this->container->get('plugin.manager.tool')->createInstance('schema_matrix_tool');
    $this->schema = $this->container->get('tool.definition_serializer')->normalizeInputSchema($tool);
  }

  /**
   * Whether core's schema-aware normalizers (11.1+) handle scalars.
   */
  protected static function isCoreSchemaPath(): bool {
    return version_compare(\Drupal::VERSION, '11.1', '>=');
  }

  /**
   * Builds the nullable scalar schema.
   *
   * The same shape on both core paths (#3583114).
   *
   * @param string $type
   *   The JSON Schema type of the non-null branch.
   * @param array $branch
   *   Keywords emitted beside the type (e.g. format).
   *
   * @return array
   *   The schema fragment.
   */
  protected static function nullableScalar(string $type, array $branch = []): array {
    return ['type' => [$type, 'null']] + $branch;
  }

  /**
   * Provides the name of every input on the matrix tool.
   *
   * Expectations live in expectedSchema(): closures cannot cross the
   * process-isolation boundary that RunTestsInSeparateProcesses imposes on
   * provider data, and the core-path check needs a booted environment.
   *
   * @return \Generator
   *   Cases of [input name].
   */
  public static function schemaProvider(): \Generator {
    yield 'required string has no null branch' => ['required_string'];
    yield 'optional string is nullable' => ['plain_string'];
    yield 'length constraint emits bounds' => ['length_string'];
    yield 'regex constraint emits ECMA pattern' => ['regex_string'];
    yield 'email data type emits email format' => ['email_type'];
    yield 'uri data type emits uri format' => ['uri_type'];
    yield 'optional integer is nullable' => ['plain_integer'];
    yield 'range constraint emits numeric bounds' => ['range_integer'];
    yield 'float emits number' => ['plain_float'];
    yield 'decimal emits patterned string on both paths' => ['plain_decimal'];
    yield 'boolean is nullable boolean' => ['plain_boolean'];
    yield 'timestamp documents its wire format per path' => ['plain_timestamp'];
    yield 'DateTime marker emits date-time format' => ['datetime_full'];
    yield 'DateOnly marker emits date format' => ['datetime_date'];
    yield 'unmarked datetime advertises date-time and notes the bare date' => ['datetime_bare'];
    yield 'string choices emit enum' => ['enum_string'];
    yield 'integer choices emit enum' => ['enum_integer'];
    yield 'multiple scalar wraps items in array' => ['multi_string'];
    yield 'list definition emits required item schema' => ['integer_list'];
    yield 'multiple datetime carries the marker into items' => ['multi_datetime'];
    yield 'map without properties stays an open object' => ['free_map'];
    yield 'typed map lists properties and required names' => ['typed_map'];
    yield 'multiple map emits array of objects' => ['multi_map'];
    yield 'count bound on a list definition emits maxItems' => ['bounded_maps'];
    yield 'count bound on a map definition emits property bounds' => ['bounded_map'];
    yield 'nested map nests object and array schemas' => ['nested_map'];
    yield 'multiple map items may nest lists' => ['deep_variants'];
    yield 'any emits an untyped schema on the core path' => ['any_value'];
    yield 'default value is advertised' => ['default_string'];
    yield 'FALSE default is advertised' => ['default_false'];
    yield 'zero default is advertised' => ['default_zero'];
    yield 'empty string default is advertised' => ['default_empty_string'];
  }

  /**
   * Returns the expected schema for a matrix input on the active core path.
   *
   * @param string $name
   *   The input name on schema_matrix_tool.
   *
   * @return array
   *   The expected schema.
   */
  protected function expectedSchema(string $name): array {
    return match ($name) {
      'required_string' => [
        'type' => 'string',
        'description' => 'A required string input.',
        'title' => 'Required string',
      ],
      'plain_string' => static::nullableScalar('string') + [
        'description' => 'An optional string input.',
        'title' => 'Plain string',
      ],
      'length_string' => static::nullableScalar('string') + [
        'minLength' => 2,
        'maxLength' => 8,
        'description' => 'A length-constrained string input.',
        'title' => 'Length string',
      ],
      'regex_string' => static::nullableScalar('string') + [
        'pattern' => '^[a-z]{3}-\d{2}$',
        'description' => 'A pattern-constrained string input.',
        'title' => 'Regex string',
      ],
      'email_type' => static::nullableScalar('string', ['format' => 'email']) + [
        'description' => 'An email data type input.',
        'title' => 'Email type',
      ],
      'uri_type' => static::nullableScalar('string', ['format' => 'uri']) + [
        'description' => 'A URI data type input.',
        'title' => 'URI type',
      ],
      'plain_integer' => static::nullableScalar('integer') + [
        'description' => 'An optional integer input.',
        'title' => 'Plain integer',
      ],
      'range_integer' => static::nullableScalar('integer') + [
        'minimum' => 1,
        'maximum' => 10,
        'description' => 'A range-constrained integer input.',
        'title' => 'Range integer',
      ],
      'plain_float' => static::nullableScalar('number') + [
        'description' => 'An optional float input.',
        'title' => 'Plain float',
      ],
      'plain_decimal' => [
        'type' => ['string', 'null'],
        'pattern' => '^-?\d+(\.\d+)?$',
        'description' => 'An optional decimal input. A decimal number formatted as a string.',
        'title' => 'Plain decimal',
      ],
      'plain_boolean' => static::nullableScalar('boolean') + [
        'description' => 'An optional boolean input.',
        'title' => 'Plain boolean',
      ],
      'plain_timestamp' => static::isCoreSchemaPath()
        ? [
          'type' => ['string', 'integer', 'null'],
          'format' => 'date-time',
          'description' => 'An optional timestamp input. An RFC 3339 date-time or a Unix timestamp in seconds.',
          'title' => 'Plain timestamp',
        ]
        : [
          'type' => ['integer', 'null'],
          'description' => 'An optional timestamp input. A Unix timestamp in seconds.',
          'title' => 'Plain timestamp',
        ],
      'datetime_full' => [
        'type' => ['string', 'null'],
        'format' => 'date-time',
        'description' => 'A date and time input.',
        'title' => 'Datetime full',
      ],
      'datetime_date' => [
        'type' => ['string', 'null'],
        'format' => 'date',
        'description' => 'A date-only input.',
        'title' => 'Datetime date',
      ],
      // An unmarked datetime accepts an RFC 3339 date-time and a bare date,
      // so both formats are offered on both paths: a gate that checks
      // `format` would otherwise turn the bare date away, and core's own
      // `date` alone would stop a client sending the time it can (#3583005).
      'datetime_bare' => [
        'type' => ['string', 'null'],
        'anyOf' => [['format' => 'date-time'], ['format' => 'date']],
        'description' => 'A datetime input without a format marker. An RFC 3339 date-time, or a date alone as YYYY-MM-DD.',
        'title' => 'Datetime bare',
      ],
      'enum_string' => static::nullableScalar('string') + [
        // Optional, so null is a listed value as well as a type (#3583072).
        'enum' => ['alpha', 'beta', 'gamma', NULL],
        'description' => 'A choice-constrained string input.',
        'title' => 'Enum string',
      ],
      'enum_integer' => static::nullableScalar('integer') + [
        'enum' => [1, 2, 3, NULL],
        'description' => 'A choice-constrained integer input.',
        'title' => 'Enum integer',
      ],
      'multi_string' => [
        'type' => ['array', 'null'],
        'items' => ['type' => 'string'],
        'description' => 'A multiple string input.',
        'title' => 'Multi string',
      ],
      'integer_list' => [
        'type' => ['array', 'null'],
        'description' => 'A list of integers.',
        'items' => [
          'type' => 'integer',
          'description' => 'An integer item.',
          'title' => 'Integer item',
        ],
        'title' => 'Integer list',
      ],
      'multi_datetime' => [
        'type' => ['array', 'null'],
        'items' => [
          'type' => 'string',
          'format' => 'date-time',
        ],
        'description' => 'A multiple date and time input.',
        'title' => 'Multi datetime',
      ],
      'free_map' => [
        'type' => ['object', 'null'],
        'properties' => new \ArrayObject(),
        'description' => 'A map without declared properties.',
        'title' => 'Free map',
      ],
      'typed_map' => [
        'type' => ['object', 'null'],
        'properties' => [
          'title' => [
            'type' => 'string',
            'description' => 'A required string property.',
            'title' => 'Title',
          ],
          'limit' => static::nullableScalar('integer') + [
            'description' => 'An integer property.',
            'title' => 'Limit',
          ],
          'verbose' => static::nullableScalar('boolean') + [
            'description' => 'A boolean property.',
            'title' => 'Verbose',
          ],
        ],
        'required' => ['title'],
        'description' => 'A map with typed properties.',
        'title' => 'Typed map',
      ],
      'multi_map' => [
        'type' => ['array', 'null'],
        'items' => [
          'type' => 'object',
          'properties' => [
            'sku' => static::nullableScalar('string') + [
              'description' => 'A stock keeping unit.',
              'title' => 'SKU',
            ],
            'quantity' => static::nullableScalar('integer') + [
              'description' => 'A quantity.',
              'title' => 'Quantity',
            ],
          ],
        ],
        'description' => 'A multiple map input.',
        'title' => 'Multi map',
      ],
      'bounded_maps' => [
        'type' => ['array', 'null'],
        'description' => 'A count-bounded list of maps.',
        'items' => [
          'type' => 'object',
          'properties' => [
            'sku' => static::nullableScalar('string') + [
              'description' => 'A stock keeping unit.',
              'title' => 'SKU',
            ],
            'quantity' => static::nullableScalar('integer') + [
              'description' => 'A quantity.',
              'title' => 'Quantity',
            ],
          ],
          'description' => 'A map item with two properties.',
          'title' => 'Bounded item',
        ],
        'maxItems' => 1,
        'title' => 'Bounded maps',
      ],
      'bounded_map' => [
        'type' => ['object', 'null'],
        'properties' => [
          'sku' => static::nullableScalar('string') + [
            'description' => 'A stock keeping unit.',
            'title' => 'SKU',
          ],
          'quantity' => static::nullableScalar('integer') + [
            'description' => 'A quantity.',
            'title' => 'Quantity',
          ],
          'note' => static::nullableScalar('string') + [
            'description' => 'A free text note.',
            'title' => 'Note',
          ],
        ],
        'minProperties' => 1,
        'maxProperties' => 2,
        'description' => 'A count-bounded map of optional properties.',
        'title' => 'Bounded map',
      ],
      'nested_map' => [
        'type' => ['object', 'null'],
        'properties' => [
          'inner' => [
            'type' => ['object', 'null'],
            'properties' => [
              'count' => static::nullableScalar('integer') + [
                'description' => 'An integer inside the nested map.',
                'title' => 'Count',
              ],
            ],
            'description' => 'A nested map property.',
            'title' => 'Inner map',
          ],
          'flags' => [
            'type' => ['array', 'null'],
            'description' => 'A list of booleans inside the map.',
            'items' => [
              'type' => 'boolean',
              'description' => 'A boolean item.',
              'title' => 'Flag',
            ],
            'title' => 'Flags',
          ],
        ],
        'description' => 'A map holding a map and a list.',
        'title' => 'Nested map',
      ],
      'deep_variants' => [
        'type' => ['array', 'null'],
        'items' => [
          'type' => 'object',
          'properties' => [
            'name' => static::nullableScalar('string') + [
              'description' => 'A string property.',
              'title' => 'Name',
            ],
            'sizes' => [
              'type' => ['array', 'null'],
              'description' => 'A list of integers inside each item.',
              'items' => [
                'type' => 'integer',
                'description' => 'An integer size.',
                'title' => 'Size',
              ],
              'title' => 'Sizes',
            ],
          ],
        ],
        'description' => 'A multiple map whose items hold a list.',
        'title' => 'Deep variants',
      ],
      // Both paths emit an untyped schema for 'any': every JSON value
      // validates, matching what the input accepts. This makes 'any' a true
      // upper bound, so refining it to a concrete type is always narrowing.
      // Core's normalizer annotates the untyped schema with a $comment; the
      // legacy path emits no keywords at all.
      'any_value' => (static::isCoreSchemaPath()
        ? ['$comment' => 'No schema is defined for property of type Drupal\Core\TypedData\Plugin\DataType\Any. See https://www.drupal.org/node/3424710 for information on implementing schemas in your program code.']
        : []) + [
          'description' => 'An input without a declared type.',
          'title' => 'Any value',
        ],
      'default_string' => static::nullableScalar('string') + [
        'default' => 'fallback',
        'description' => 'A string input with a default value.',
        'title' => 'Default string',
      ],
      'default_false' => static::nullableScalar('boolean') + [
        'default' => FALSE,
        'description' => 'A boolean input that defaults to FALSE.',
        'title' => 'Default false',
      ],
      'default_zero' => static::nullableScalar('integer') + [
        'default' => 0,
        'description' => 'An integer input that defaults to 0.',
        'title' => 'Default zero',
      ],
      'default_empty_string' => static::nullableScalar('string') + [
        'default' => '',
        'description' => 'A string input that defaults to an empty string.',
        'title' => 'Default empty string',
      ],
    };
  }

  /**
   * Tests the exact schema emitted for each matrix input.
   *
   * @param string $name
   *   The input name on schema_matrix_tool.
   *
   * @dataProvider schemaProvider
   */
  #[DataProvider('schemaProvider')]
  public function testInputSchema(string $name): void {
    $this->assertEquals($this->expectedSchema($name), $this->schema['properties'][$name]);
  }

  /**
   * Tests that a falsy default is advertised with its own type.
   *
   * The loose comparison in testInputSchema() would let FALSE and 0 stand in
   * for each other. The tool receives these defaults, so the schema must say
   * so exactly (#3583135).
   */
  public function testFalsyDefaultsKeepTheirType(): void {
    $this->assertFalse($this->schema['properties']['default_false']['default']);
    $this->assertSame(0, $this->schema['properties']['default_zero']['default']);
    $this->assertSame('', $this->schema['properties']['default_empty_string']['default']);
  }

  /**
   * Tests the root schema object shape.
   *
   * The root must forbid undeclared argument names (invokers validate
   * strictly against this), list exactly the required inputs, and cover
   * every declared input definition.
   */
  public function testRootSchemaShape(): void {
    $this->assertSame('object', $this->schema['type']);
    $this->assertFalse($this->schema['additionalProperties']);
    $this->assertSame(['required_string'], $this->schema['required']);

    $tool = $this->container->get('plugin.manager.tool')->createInstance('schema_matrix_tool');
    $this->assertSame(
      array_keys($tool->getInputDefinitions()),
      array_keys($this->schema['properties']),
    );
  }

}
