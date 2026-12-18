<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinitionInterface;

/**
 * Defines a list output definition.
 *
 * @api
 */
class ListOutputDefinition extends ListDefinitionBase implements OutputDefinitionInterface {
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
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface|null $item_definition
   *   The definition for list items.
   * @param bool $nullable
   *   Whether a present value may be null. Defaults to FALSE: null means
   *   the output is absent.
   */
  public function __construct(string|TranslatableMarkup $label, string|TranslatableMarkup $description, $required = TRUE, $default_value = NULL, array $constraints = [], ?OutputDefinitionInterface $item_definition = NULL, bool $nullable = FALSE) {
    parent::__construct(['type' => 'list']);
    // @phpstan-ignore assign.propertyType
    $this->itemDefinition = $item_definition;
    $this->initializeDefinition($label, $description, $required, $default_value, $constraints);
    $this->setNullable($nullable);
  }

  /**
   * {@inheritdoc}
   *
   * Overridden because this class's constructor takes a label first and
   * fixes the data type, so the inherited factory cannot construct it. The
   * $data_type parameter is ignored.
   */
  public static function create($data_type = 'list') {
    return new static(
      new TranslatableMarkup('List output'),
      new TranslatableMarkup('A list output.'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * Enforces the output boundary before the shared check in the base runs.
   */
  public function setItemDefinition(DataDefinitionInterface $item_definition): static {
    if (!$item_definition instanceof OutputDefinitionInterface) {
      throw new \InvalidArgumentException('The item definition must be an instance of OutputDefinitionInterface.');
    }
    return parent::setItemDefinition($item_definition);
  }

  /**
   * {@inheritdoc}
   *
   * The fallback item is an output definition, not the base's core one.
   */
  public function getItemDefinition(): OutputDefinitionInterface {
    if (!$this->itemDefinition instanceof OutputDefinitionInterface) {
      return OutputDefinition::create('any');
    }
    return $this->itemDefinition;
  }

}
