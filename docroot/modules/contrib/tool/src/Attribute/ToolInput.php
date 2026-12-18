<?php

declare(strict_types=1);

namespace Drupal\tool\Attribute;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\TypedData\InputDefinitionInterface;

/**
 * Refines the input definition inferred for a #[ToolMethod] parameter.
 *
 * Every property is optional. A property that is NULL keeps the value inferred
 * from the parameter type and docblock. A full $definition replaces inference
 * for the parameter entirely, the way #[Tool] input_definitions are written.
 *
 * A parameter that takes an entity must use #[ToolEntityInput] instead, so
 * the access operation to check on that entity is always declared.
 *
 * @see \Drupal\tool\Attribute\ToolMethod
 * @see \Drupal\tool\Attribute\ToolEntityInput
 * @api
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
class ToolInput {

  /**
   * Constructs a ToolInput attribute.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $description
   *   The input description.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $label
   *   The input label. Defaults to the parameter name split into words.
   * @param string|null $data_type
   *   The typed data type, such as "integer", "email", or "entity:node". Needed
   *   when the parameter type is array, mixed, or untyped, and useful to narrow
   *   a string to a specific data type.
   * @param array<string, mixed>|null $constraints
   *   Validation constraints keyed by constraint name. On an input inferred
   *   as a list, NotBlank and Count bind the list: NotBlank rejects an empty
   *   list. Every other constraint, such as Choice, binds each item.
   * @param bool|null $multiple
   *   Whether the input takes a list of values. Inferred as TRUE from a
   *   docblock type such as "string[]" or "list<int>".
   * @param \Drupal\tool\TypedData\InputDefinitionInterface|null $definition
   *   A complete input definition. When set, nothing is inferred for this
   *   parameter and the other properties are ignored.
   * @param string|null $config
   *   A config object name such as "system.site". The parameter must be an
   *   array; its definition is built from the config schema, so the input
   *   advertises the config's own keys, types, and labels.
   * @param mixed $example
   *   One value an agent could pass, emitted as the JSON Schema "examples"
   *   keyword. For an input that takes a list, one item of that list.
   * @param string|null $media_type
   *   What the string contains, such as "text/html" or "text/markdown",
   *   published as the JSON Schema contentMediaType keyword.
   */
  public function __construct(
    public readonly TranslatableMarkup|string|null $description = NULL,
    public readonly TranslatableMarkup|string|null $label = NULL,
    public readonly ?string $data_type = NULL,
    public readonly ?array $constraints = NULL,
    public readonly ?bool $multiple = NULL,
    public readonly ?InputDefinitionInterface $definition = NULL,
    public readonly ?string $config = NULL,
    public readonly mixed $example = NULL,
    public readonly ?string $media_type = NULL,
  ) {}

}
