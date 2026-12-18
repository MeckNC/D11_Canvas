<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinitionInterface;

/**
 * Defines a list input definition.
 *
 * @api
 */
class ListInputDefinition extends ListDefinitionBase implements InputDefinitionInterface {
  use InputDefinitionTrait;

  /**
   * Constructs a new list input definition object.
   *
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of this input definition for the UI.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   The description of this input definition for the UI.
   * @param bool $required
   *   Whether the input definition is required.
   * @param mixed $default_value
   *   The default value of this definition.
   * @param array<string, mixed> $constraints
   *   An array of constraints keyed by the constraint name and a value of an
   *   array constraint options or a NULL.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface|null $item_definition
   *   The definition for list items.
   * @param bool $locked
   *   Whether the input is locked, meaning it cannot be changed by context or
   *   configuration.
   * @param bool $nullable
   *   Whether null is a value this input accepts, rather than meaning the
   *   input was not given.
   */
  public function __construct(string|TranslatableMarkup $label, string|TranslatableMarkup $description, $required = TRUE, $default_value = NULL, array $constraints = [], ?InputDefinitionInterface $item_definition = NULL, bool $locked = FALSE, bool $nullable = FALSE) {
    parent::__construct(['type' => 'list']);
    // @phpstan-ignore assign.propertyType
    $this->itemDefinition = $item_definition;
    $this->initializeDefinition($label, $description, $required, $default_value, $constraints);
    $this->isLocked = $locked;
    $this->setNullable($nullable);
  }

  /**
   * {@inheritdoc}
   *
   * Overridden because this class's constructor takes a label first and
   * fixes the data type, so the inherited factory cannot construct it
   * (#3582962). The $data_type parameter is ignored.
   */
  public static function create($data_type = 'list') {
    return new static(
      new TranslatableMarkup('List input'),
      new TranslatableMarkup('A list input.'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * Enforces the input boundary before the shared check in the base runs.
   */
  public function setItemDefinition(DataDefinitionInterface $item_definition): static {
    if (!$item_definition instanceof InputDefinitionInterface) {
      throw new \InvalidArgumentException('The item definition must be an instance of InputDefinitionInterface.');
    }
    return parent::setItemDefinition($item_definition);
  }

  /**
   * {@inheritdoc}
   *
   * A list declared without an item definition yields an "any" input item.
   */
  public function getItemDefinition(): InputDefinitionInterface {
    if (!$this->itemDefinition instanceof InputDefinitionInterface) {
      return InputDefinition::create('any');
    }
    return $this->itemDefinition;
  }

}
