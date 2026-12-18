<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\ToolInput;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedData\OutputDefinition;

/**
 * A service whose method mirrors the inputs and outputs of CoercionTestTool.
 *
 * Every way of shaping a method tool input appears here: a docblock list
 * type, native scalars, complete definitions on the parameter, and individual
 * #[ToolInput] overrides. The twelve outputs are declared with #[ToolOutput]
 * and returned as a keyed array.
 *
 * @see \Drupal\tool_test\Plugin\tool\Tool\CoercionTestTool
 */
final class CoercionMethods {

  /**
   * A test tool with various input types for coercion testing.
   *
   * @param string[] $tags
   *   A multiple string input.
   * @param bool $enabled
   *   A boolean input.
   * @param array $numbers
   *   A list of integers.
   * @param array $settings
   *   A map with a boolean property.
   * @param array $variants
   *   A multiple map input.
   * @param string|null $category
   *   An enum-constrained string input.
   * @param string|null $published_at
   *   A datetime input.
   * @param string|null $starts_on
   *   A date-only input.
   * @param string|null $occurs_at
   *   A date and time input.
   * @param int|null $happened_at
   *   A timestamp input.
   * @param int|null $threshold
   *   An optional integer input.
   * @param string|null $price
   *   An optional decimal input.
   *
   * @return array
   *   The received values keyed by output name.
   */
  #[ToolMethod(
    id: 'coercion_method_tool',
    label: 'Coercion Test Tool',
    operation: ToolOperation::Transform,
    permission: 'access content',
  )]
  #[ToolOutput(name: 'tags', definition: new ListOutputDefinition(
    label: new TranslatableMarkup('Tags'),
    description: new TranslatableMarkup('The tags that were received.'),
    item_definition: new OutputDefinition(
      data_type: 'string',
      label: '',
      description: '',
    ),
  ))]
  #[ToolOutput(name: 'enabled', definition: new OutputDefinition(
    data_type: 'boolean',
    label: new TranslatableMarkup('Enabled'),
    description: new TranslatableMarkup('The boolean that was received.'),
  ))]
  #[ToolOutput(name: 'numbers', definition: new ListOutputDefinition(
    label: new TranslatableMarkup('Numbers'),
    description: new TranslatableMarkup('The numbers that were received.'),
    item_definition: new OutputDefinition(
      data_type: 'integer',
      label: '',
      description: '',
    ),
  ))]
  #[ToolOutput(name: 'settings', definition: new OutputDefinition(
    data_type: 'any',
    label: new TranslatableMarkup('Settings'),
    required: FALSE,
    description: new TranslatableMarkup('The settings map that was received.'),
  ))]
  #[ToolOutput(name: 'category', definition: new OutputDefinition(
    data_type: 'any',
    label: new TranslatableMarkup('Category'),
    required: FALSE,
    description: new TranslatableMarkup('The category that was received.'),
  ))]
  #[ToolOutput(name: 'variants', definition: new OutputDefinition(
    data_type: 'any',
    label: new TranslatableMarkup('Variants'),
    required: FALSE,
    description: new TranslatableMarkup('The variants that were received.'),
  ))]
  #[ToolOutput(name: 'published_at', definition: new OutputDefinition(
    data_type: 'any',
    label: new TranslatableMarkup('Published at'),
    required: FALSE,
    description: new TranslatableMarkup('The datetime that was received.'),
  ))]
  #[ToolOutput(name: 'starts_on', definition: new OutputDefinition(
    data_type: 'any',
    label: new TranslatableMarkup('Starts on'),
    required: FALSE,
    description: new TranslatableMarkup('The date that was received.'),
  ))]
  #[ToolOutput(name: 'occurs_at', definition: new OutputDefinition(
    data_type: 'any',
    label: new TranslatableMarkup('Occurs at'),
    required: FALSE,
    description: new TranslatableMarkup('The date and time that was received.'),
  ))]
  #[ToolOutput(name: 'happened_at', definition: new OutputDefinition(
    data_type: 'any',
    label: new TranslatableMarkup('Happened at'),
    required: FALSE,
    description: new TranslatableMarkup('The timestamp that was received.'),
  ))]
  #[ToolOutput(name: 'threshold', definition: new OutputDefinition(
    data_type: 'any',
    label: new TranslatableMarkup('Threshold'),
    required: FALSE,
    description: new TranslatableMarkup('The threshold that was received.'),
  ))]
  #[ToolOutput(name: 'price', definition: new OutputDefinition(
    data_type: 'any',
    label: new TranslatableMarkup('Price'),
    required: FALSE,
    description: new TranslatableMarkup('The price that was received.'),
  ))]
  public function coerce(
    array $tags,
    bool $enabled,
    #[ToolInput(definition: new ListInputDefinition(
      label: new TranslatableMarkup('Numbers'),
      description: new TranslatableMarkup('A list of integers.'),
      item_definition: new InputDefinition(
        data_type: 'integer',
        label: new TranslatableMarkup('Number'),
        description: new TranslatableMarkup('An integer item.'),
      ),
    ))]
    array $numbers,
    #[ToolInput(definition: new MapInputDefinition(
      label: new TranslatableMarkup('Settings'),
      description: new TranslatableMarkup('A map with a boolean property.'),
      required: FALSE,
      property_definitions: [
        'verbose' => new InputDefinition(
          data_type: 'boolean',
          label: new TranslatableMarkup('Verbose'),
          description: new TranslatableMarkup('Whether verbose output is enabled.'),
          required: FALSE,
        ),
        'limit' => new InputDefinition(
          data_type: 'integer',
          label: new TranslatableMarkup('Limit'),
          description: new TranslatableMarkup('A numeric limit.'),
          required: FALSE,
        ),
      ],
    ))]
    array $settings = [],
    #[ToolInput(definition: new ListInputDefinition(
      label: new TranslatableMarkup('Variants'),
      description: new TranslatableMarkup('A multiple map input.'),
      required: FALSE,
      item_definition: new MapInputDefinition(
        label: '',
        description: '',
        property_definitions: [
          'sku' => new InputDefinition(
            data_type: 'string',
            label: new TranslatableMarkup('SKU'),
            description: new TranslatableMarkup('A stock keeping unit.'),
            required: FALSE,
          ),
          'quantity' => new InputDefinition(
            data_type: 'integer',
            label: new TranslatableMarkup('Quantity'),
            description: new TranslatableMarkup('A quantity.'),
            required: FALSE,
          ),
        ],
      ),
    ))]
    array $variants = [],
    #[ToolInput(constraints: ['Choice' => ['choices' => ['article', 'news_item', 'page']]])]
    ?string $category = NULL,
    #[ToolInput(data_type: 'datetime_iso8601')]
    ?string $published_at = NULL,
    #[ToolInput(data_type: 'datetime_iso8601', constraints: ['DateOnly' => []])]
    ?string $starts_on = NULL,
    #[ToolInput(data_type: 'datetime_iso8601', constraints: ['DateTime' => []])]
    ?string $occurs_at = NULL,
    #[ToolInput(data_type: 'timestamp')]
    ?int $happened_at = NULL,
    ?int $threshold = NULL,
    #[ToolInput(data_type: 'decimal')]
    ?string $price = NULL,
  ): array {
    return [
      'tags' => $tags,
      'enabled' => $enabled,
      'numbers' => $numbers,
      'settings' => $settings,
      'variants' => $variants,
      'category' => $category,
      'published_at' => $published_at,
      'starts_on' => $starts_on,
      'occurs_at' => $occurs_at,
      'happened_at' => $happened_at,
      'threshold' => $threshold,
      'price' => $price,
    ];
  }

}
