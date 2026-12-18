<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinition;

/**
 * Base class of the list definition family.
 *
 * Extended by ListInputDefinition and ListOutputDefinition. Carries an
 * item definition that survives cloning; each family falls back to an
 * "any" item of its own kind when none was declared.
 *
 * @api
 */
abstract class ListDefinitionBase extends ListDataDefinition {
  use ToolDataDefinitionTrait;

  /**
   * Ensures the item definition is not shared by cloned definitions.
   *
   * ListDataDefinition::__clone() clones unconditionally and would fail on a
   * list declared without an item definition.
   */
  public function __clone() {
    if (isset($this->itemDefinition)) {
      $this->itemDefinition = clone $this->itemDefinition;
    }
  }

  /**
   * Splits constraints declared for a single value between list and item.
   *
   * A method tool attribute with multiple: TRUE, and the ai module's core
   * multiple context definitions, declare constraints the way a single
   * value does. Count describes the list and goes to it; every other
   * constraint binds each item. Nothing else is implied for the list: a
   * required list is present and not NULL, and may be empty, and "must not
   * be empty" is a NotBlank or Count the author declares on the list itself
   * (#3583069).
   *
   * @param array<string, mixed> $constraints
   *   The constraints declared for the single value, keyed by name.
   *
   * @return array{0: array<string, mixed>, 1: array<string, mixed>}
   *   The constraints of the list, then those of its item.
   *
   * @internal
   *   Shared by the method describer and tool_ai_connector; not a public
   *   API.
   */
  public static function splitMultipleConstraints(array $constraints): array {
    return [
      array_intersect_key($constraints, ['Count' => TRUE]),
      array_diff_key($constraints, ['Count' => TRUE]),
    ];
  }

  /**
   * Builds a list of a definition described as a single value.
   *
   * The list takes the label, description, required flag, default value
   * and lock or nullable flag. The item is a copy that keeps the data type,
   * structure and examples, is required, and carries no label, description
   * or default of its own. Count binds the list and every other declared
   * constraint each item, see splitMultipleConstraints().
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface|\Drupal\tool\TypedData\OutputDefinitionInterface $definition
   *   The definition of one value.
   *
   * @return \Drupal\tool\TypedData\ListInputDefinition|\Drupal\tool\TypedData\ListOutputDefinition
   *   The list definition, in the same family.
   *
   * @internal
   *   Shared by the method describer and tool_ai_connector; not a public
   *   API.
   */
  public static function listOf(InputDefinitionInterface|OutputDefinitionInterface $definition): ListInputDefinition|ListOutputDefinition {
    [$list_constraints, $item_constraints] = self::splitMultipleConstraints($definition->getConstraints());
    $item = clone $definition;
    // Every definition class is a DataDefinition; the interface has no
    // label, description or constraint setters.
    assert($item instanceof DataDefinition);
    $item->setLabel('')
      ->setDescription('')
      ->setConstraints($item_constraints);
    $item->setRequired(TRUE)
      ->setDefaultValue(NULL);
    $label = $definition->getLabel();
    $label = $label instanceof TranslatableMarkup ? $label : (string) $label;
    $description = $definition->getDescription();
    $description = $description instanceof TranslatableMarkup ? $description : (string) $description;
    if ($definition instanceof InputDefinitionInterface) {
      assert($item instanceof InputDefinitionInterface);
      $item->setLocked(FALSE);
      // The nullable flag belongs to the whole value, as on the output side
      // below (#3583106).
      $item->setNullable(FALSE);
      return new ListInputDefinition($label, $description, $definition->isRequired(), $definition->getDefaultValue(), $list_constraints, $item, $definition->isLocked(), $definition->isNullable());
    }
    assert($item instanceof OutputDefinitionInterface);
    // The nullable flag belongs to the whole value, so the list carries it
    // and an item slot never holds null (#3583043).
    $item->setNullable(FALSE);
    return new ListOutputDefinition($label, $description, $definition->isRequired(), $definition->getDefaultValue(), $list_constraints, $item, $definition->isNullable());
  }

  /**
   * Sets the item definition.
   *
   * The parameter matches the typed-data parent's type, as PHP requires of
   * an override; the family boundary is enforced at runtime instead.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The item definition.
   *
   * @return $this
   */
  public function setItemDefinition(DataDefinitionInterface $definition): static {
    if (!$definition instanceof InputDefinitionInterface && !$definition instanceof OutputDefinitionInterface) {
      throw new \InvalidArgumentException('The item definition must be an input or output definition.');
    }
    $this->itemDefinition = $definition;
    return $this;
  }

}
