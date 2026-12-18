<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinitionInterface;

/**
 * Defines a map output definition.
 *
 * @api
 */
class MapOutputDefinition extends MapDefinitionBase implements OutputDefinitionInterface {
  use ExamplesTrait;
  use NullableOutputTrait;

  /**
   * Constructs a new output definition object.
   *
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
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface[] $property_definitions
   *   An array of property definitions keyed by property name.
   * @param bool $nullable
   *   Whether a present value may be null. Defaults to FALSE: null means
   *   the output is absent.
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface|null $item_definition
   *   The definition of each value whose key the map does not declare, such
   *   as each bundle of target_bundles, or NULL for none.
   */
  public function __construct(string|TranslatableMarkup $label, string|TranslatableMarkup $description, $required = TRUE, $default_value = NULL, array $constraints = [], array $property_definitions = [], bool $nullable = FALSE, ?OutputDefinitionInterface $item_definition = NULL) {
    parent::__construct(['type' => 'map']);
    $this->initializeDefinition($label, $description, $required, $default_value, $constraints);
    $this->setPropertyDefinitions($property_definitions);
    $this->setItemDefinition($item_definition);
    $this->setNullable($nullable);
  }

  /**
   * {@inheritdoc}
   *
   * Overridden because this class's constructor takes a label first and
   * fixes the data type, so the inherited factory cannot construct it. The
   * $data_type parameter is ignored.
   */
  public static function create($data_type = 'map') {
    return new static(
      new TranslatableMarkup('Map output'),
      new TranslatableMarkup('A map output.'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * Enforces the output boundary before the shared checks in the base run.
   */
  public function setPropertyDefinitions(array $property_definitions): static {
    foreach ($property_definitions as $property_definition) {
      if (!$property_definition instanceof OutputDefinitionInterface) {
        throw new \InvalidArgumentException('Property definitions must be instances of OutputDefinitionInterface.');
      }
    }
    return parent::setPropertyDefinitions($property_definitions);
  }

  /**
   * {@inheritdoc}
   *
   * Enforces the output boundary before the shared check in the base runs.
   */
  public function setItemDefinition(?DataDefinitionInterface $definition): static {
    if ($definition !== NULL && !$definition instanceof OutputDefinitionInterface) {
      throw new \InvalidArgumentException('The item definition must be an instance of OutputDefinitionInterface.');
    }
    return parent::setItemDefinition($definition);
  }

  /**
   * {@inheritdoc}
   */
  public function getItemDefinition(): ?OutputDefinitionInterface {
    $definition = parent::getItemDefinition();
    assert($definition === NULL || $definition instanceof OutputDefinitionInterface);
    return $definition;
  }

}
