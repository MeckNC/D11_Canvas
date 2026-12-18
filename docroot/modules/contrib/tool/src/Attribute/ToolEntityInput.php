<?php

declare(strict_types=1);

namespace Drupal\tool\Attribute;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\TypedData\InputDefinitionInterface;

/**
 * Describes a #[ToolMethod] parameter that takes an entity.
 *
 * Required on every parameter whose input is entity-typed, whether that type
 * was inferred from the parameter, set with data_type, or given as a full
 * definition. Discovery fails for an entity parameter that carries a plain
 * #[ToolInput] or no attribute at all, and for a non-entity parameter that
 * carries this one. The calling account must have $op on the entity for the
 * tool to be accessible, checked through the entity's access control handler.
 *
 * @code
 * public function publish(
 *   #[ToolEntityInput(op: 'update')]
 *   NodeInterface $album,
 * ): void {}
 * @endcode
 * @api
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class ToolEntityInput extends ToolInput {

  /**
   * Constructs a ToolEntityInput attribute.
   *
   * @param string $op
   *   The entity access operation the calling account must have on the
   *   entity, such as "view", "update", or "delete", or an operation the
   *   entity type's access control handler defines.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $description
   *   The input description.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $label
   *   The input label. Defaults to the parameter name split into words.
   * @param string|null $data_type
   *   The entity data type, such as "entity:node", or "entity" for any.
   * @param array<string, mixed>|null $constraints
   *   Validation constraints keyed by constraint name.
   * @param bool|null $multiple
   *   Whether the input takes a list of entities.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface|null $definition
   *   A complete entity input definition.
   * @param mixed $example
   *   One value an agent could pass, such as an entity ID, emitted as the
   *   JSON Schema "examples" keyword.
   * @param string|null $media_type
   *   What a string member contains; rarely useful on an entity input.
   */
  public function __construct(
    public readonly string $op,
    TranslatableMarkup|string|null $description = NULL,
    TranslatableMarkup|string|null $label = NULL,
    ?string $data_type = NULL,
    ?array $constraints = NULL,
    ?bool $multiple = NULL,
    ?InputDefinitionInterface $definition = NULL,
    mixed $example = NULL,
    ?string $media_type = NULL,
  ) {
    if (trim($op) === '') {
      throw new \InvalidArgumentException('ToolEntityInput needs an entity access operation such as "view" or "update".');
    }
    parent::__construct($description, $label, $data_type, $constraints, $multiple, $definition, NULL, $example, $media_type);
  }

}
