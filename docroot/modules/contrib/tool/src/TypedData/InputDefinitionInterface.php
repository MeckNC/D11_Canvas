<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\TypedData\DataDefinitionInterface;

/**
 * Defines an interface for input definitions.
 *
 * An input definition reports what the tool author declared. To build a
 * form element or a typed data object for an input, rebuild the effective
 * definition its value is stored and validated against first.
 *
 * @see \Drupal\tool\TypedData\EffectiveDataDefinition::createFrom()
 *
 * @api
 */
interface InputDefinitionInterface extends DataDefinitionInterface {

  /**
   * Sets whether a value is required.
   *
   * @param bool $required
   *   Whether a value is required.
   *
   * @return $this
   *   The current instance.
   */
  public function setRequired($required = TRUE);

  /**
   * Gets the default value.
   *
   * @return mixed
   *   The default value, or NULL when none is set.
   */
  public function getDefaultValue();

  /**
   * Sets the default value.
   *
   * @param mixed $default_value
   *   The default value.
   *
   * @return $this
   *   The current instance.
   */
  public function setDefaultValue($default_value);

  /**
   * Returns if the input is locked.
   *
   * @return bool
   *   Returns TRUE if the input is locked, FALSE otherwise.
   */
  public function isLocked(): bool;

  /**
   * Sets whether the value is locked.
   *
   * @param bool $locked
   *   Whether a data value is locked.
   *
   * @return $this
   */
  public function setLocked($locked = TRUE): static;

  /**
   * Gets the example values for the input.
   *
   * Examples are illustrative values emitted as the JSON Schema examples
   * keyword; they are annotations, not validation constraints. Examples are
   * authored against the definition as declared: a subscriber that re-types
   * an input in place is responsible for updating or clearing them, the same
   * contract that applies to the default value.
   *
   * @return array
   *   The example values, or an empty array when none are set.
   */
  public function getExamples(): array;

  /**
   * Sets the example values for the input.
   *
   * @param array $examples
   *   The example values.
   *
   * @return $this
   */
  public function setExamples(array $examples): static;

  /**
   * Whether null is a value this input accepts.
   *
   * JSON Schema keeps key presence (the parent's required list) apart from
   * nullability (null in the property's type). required covers the first;
   * this flag covers the second. It defaults to FALSE: null means the input
   * was not given, so an optional input sent as null reads as its default
   * and a required one is missing. Declaring TRUE makes null a value the
   * tool receives as NULL, for example to tell "clear this field" from
   * "leave it unchanged" (#3583106).
   *
   * @return bool
   *   TRUE when null is a value; FALSE, the default, when null means the
   *   input was not given.
   */
  public function isNullable(): bool;

  /**
   * Sets whether null is a value this input accepts.
   *
   * @param bool $nullable
   *   TRUE to make null a value.
   *
   * @return static
   *   The definition.
   */
  public function setNullable(bool $nullable = TRUE): static;

}
