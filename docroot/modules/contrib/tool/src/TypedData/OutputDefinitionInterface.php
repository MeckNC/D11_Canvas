<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\TypedData\DataDefinitionInterface;

/**
 * Defines an interface for output definitions.
 *
 * Outputs must implement this interface rather than passing a core context
 * definition directly. The interface owns the type boundary so output-only
 * metadata can be added later without narrowing a frozen parameter type.
 *
 * An output definition reports what the tool author declared. To build a
 * form element or a typed data object for an output, rebuild the effective
 * definition its value is stored and validated against first.
 *
 * @see \Drupal\tool\TypedData\EffectiveDataDefinition::createFrom()
 *
 * @api
 */
interface OutputDefinitionInterface extends DataDefinitionInterface {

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
   * Whether the output may hold null when it is present.
   *
   * Separate from required, which says whether the key must be present.
   * Null means absence unless the output says otherwise: an optional output
   * holding null is left out of the result, and a required one counts as
   * not provided. A nullable output carries null as a value: a required
   * nullable output is always sent, holds null when there is no value, and
   * is published as null in its type and listed in the parent's required
   * keys (#3583043).
   *
   * @return bool
   *   TRUE when null is a value this output carries. Defaults to FALSE.
   */
  public function isNullable(): bool;

  /**
   * Sets whether the output may hold null when it is present.
   *
   * @param bool $nullable
   *   TRUE to allow null.
   *
   * @return static
   *   The definition.
   */
  public function setNullable(bool $nullable = TRUE): static;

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
   * Gets the example values for the output.
   *
   * Examples are illustrative values emitted as the JSON Schema examples
   * keyword; they are annotations, not validation constraints. An example
   * shows the value as published, after output transforms, so a client
   * reading the schema sees what it will receive. A subscriber that re-types
   * an output in place is responsible for updating or clearing them.
   *
   * @return array
   *   The example values, or an empty array when none are set.
   */
  public function getExamples(): array;

  /**
   * Sets the example values for the output.
   *
   * @param array $examples
   *   The example values.
   *
   * @return $this
   */
  public function setExamples(array $examples): static;

}
