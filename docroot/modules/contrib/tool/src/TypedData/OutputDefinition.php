<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\Entity\TypedData\EntityDataDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\ListDataDefinition;
use Drupal\Core\TypedData\MapDataDefinition;

/**
 * Defines an output definition.
 *
 * @api
 */
class OutputDefinition extends DataDefinition implements OutputDefinitionInterface {
  use ToolDataDefinitionTrait;
  use ExamplesTrait;
  use NullableOutputTrait;

  /**
   * Constructs a new output definition object.
   *
   * @param string $data_type
   *   The required data type.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of this output definition for the UI.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   The description of this output definition for the UI.
   * @param bool $required
   *   Whether the tool must set this output.
   * @param mixed $default_value
   *   The default value of this definition.
   * @param array<string, mixed> $constraints
   *   An array of constraints keyed by the constraint name and a value of an
   *   array constraint options or a NULL.
   * @param array $examples
   *   Illustrative example values emitted as the JSON Schema examples
   *   keyword.
   * @param bool $nullable
   *   Whether a present value may be null. Defaults to FALSE: null means
   *   the output is absent.
   */
  public function __construct($data_type, string|TranslatableMarkup $label, string|TranslatableMarkup $description, $required = TRUE, $default_value = NULL, ?array $constraints = [], array $examples = [], bool $nullable = FALSE) {
    parent::__construct(['type' => $data_type]);
    $this->initializeDefinition($label, $description, $required, $default_value, $constraints ?? []);
    $this->examples = $examples;
    $this->setNullable($nullable);
  }

  /**
   * {@inheritdoc}
   *
   * Overridden because the inherited factory neither satisfies this class's
   * required label and description nor returns an OutputDefinitionInterface
   * for entity data types.
   */
  public static function create($data_type = 'any') {
    if (str_starts_with($data_type, 'entity:')) {
      // The entity branch cannot return static: EntityOutputDefinition
      // extends core's EntityDataDefinition, not this class - the same
      // shape as core's ContextDefinition::create().
      // @phpstan-ignore return.type
      return EntityOutputDefinition::create($data_type);
    }
    return new static(
      $data_type,
      new TranslatableMarkup('Output'),
      new TranslatableMarkup('A @type output.', ['@type' => $data_type]),
    );
  }

  /**
   * Converts an input definition into the matching output class.
   *
   * A config object's schema is read the way inputs read it, then converted
   * to the output family, so both directions describe the config
   * identically. Map and list children are converted recursively. A missing
   * description is synthesized from the label so the LLM-facing schema
   * always carries one.
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition to convert.
   * @param string $name
   *   The output name, used as the fallback label.
   *
   * @return \Drupal\tool\TypedData\OutputDefinitionInterface
   *   The output definition.
   *
   * @internal
   *   Used by the method describer for #[ToolOutput(config: ...)]; not a
   *   public API.
   */
  public static function fromInputDefinition(InputDefinitionInterface $definition, string $name): OutputDefinitionInterface {
    $label = $definition->getLabel();
    $label = $label instanceof TranslatableMarkup ? $label : (string) $label;
    if ($label === '') {
      $label = $name;
    }
    $description = $definition->getDescription();
    $description = $description instanceof TranslatableMarkup ? $description : (string) $description;
    if ($description === '') {
      // A plain-string label is concatenated rather than passed through a
      // TranslatableMarkup '@' placeholder, which would HTML-escape it
      // (apostrophes become &#039; in LLM-facing schemas).
      $description = $label instanceof TranslatableMarkup
        ? new TranslatableMarkup('The @label output.', ['@label' => $label])
        : sprintf('The %s output.', $label);
    }

    // Match by typed-data parent, not by class, so each structured input
    // definition converts to its output twin.
    if ($definition instanceof MapDataDefinition) {
      $properties = [];
      foreach ($definition->getPropertyDefinitions() as $property_name => $property_definition) {
        // The map family keeps its properties in the same family.
        assert($property_definition instanceof InputDefinitionInterface);
        $properties[$property_name] = static::fromInputDefinition($property_definition, $property_name);
      }
      $map_item_definition = $definition instanceof MapDefinitionBase ? $definition->getItemDefinition() : NULL;
      $item = $map_item_definition instanceof InputDefinitionInterface ? static::fromInputDefinition($map_item_definition, $name) : NULL;
      return new MapOutputDefinition($label, $description, $definition->isRequired(), $definition->getDefaultValue(), $definition->getConstraints(), $properties, item_definition: $item);
    }
    if ($definition instanceof ListDataDefinition) {
      $item_definition = $definition->getItemDefinition();
      $item = $item_definition instanceof InputDefinitionInterface ? static::fromInputDefinition($item_definition, $name) : NULL;
      return new ListOutputDefinition($label, $description, $definition->isRequired(), $definition->getDefaultValue(), $definition->getConstraints(), $item);
    }
    if ($definition instanceof EntityDataDefinitionInterface) {
      return new EntityOutputDefinition($definition->getDataType(), $label, $description, $definition->isRequired(), $definition->getDefaultValue(), $definition->getConstraints());
    }
    return new static($definition->getDataType(), $label, $description, $definition->isRequired(), $definition->getDefaultValue(), $definition->getConstraints());
  }

}
