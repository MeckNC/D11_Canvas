<?php

declare(strict_types=1);

namespace Drupal\tool\TypedData\Adapter;

use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Interface for data_type_adapter plugins.
 *
 * An adapter renders one data definition as a form element and reads the
 * value back. Values go in and out as plain PHP values: the element an
 * adapter builds is the input itself, or the container of a composite
 * value, so the submitted tree already has the shape of the value and no
 * typed data object or subform state is threaded through (#3583052).
 *
 * @api
 */
interface TypedDataAdapterInterface {

  /**
   * Returns the translated plugin label.
   */
  public function label(): string;

  /**
   * Determines if the plugin is applicable for the given data definition.
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool;

  /**
   * Builds the form element for a definition holding a value.
   *
   * The element returned is the input, or the container holding the inputs
   * of a composite value, keyed the way the value is keyed; nothing is
   * nested under a wrapper key. The element's #parents are assigned by Form
   * API once the host form is processed, so an adapter must not read values
   * at build time; the value it is given is the one to render.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition of the value, as the host sees it.
   * @param mixed $value
   *   The value to render, or NULL when there is none.
   * @param array $element
   *   The element the host prepared, carrying any properties it wants kept.
   *
   * @return array
   *   The element.
   */
  public function buildElement(DataDefinitionInterface $definition, mixed $value, array $element = []): array;

  /**
   * Reads the value back out of what was submitted for the element.
   *
   * The submitted tree has the shape buildElement() gave the element. The
   * adapter returns the value in the shape the definition holds, turning its
   * element's own spelling of "nothing" (an empty string, an empty row) into
   * NULL and nothing more: casts between types, such as a numeric string to
   * an integer or a checkbox's 1 to TRUE, happen once where the host hands
   * the values to the tool (#3583054).
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition of the value.
   * @param array $element
   *   The element as it was processed, with its #parents when the host
   *   form was processed.
   * @param mixed $submitted
   *   The form state's value for the element: the subtree at the element's
   *   #parents, as Form API processed it, or NULL when nothing arrived.
   *
   * @return mixed
   *   The value, or NULL when the element holds nothing.
   */
  public function extractValue(DataDefinitionInterface $definition, array $element, mixed $submitted): mixed;

  /**
   * Returns the element a violation on the value is reported against.
   *
   * @param array $element
   *   The element as processed.
   * @param \Symfony\Component\Validator\ConstraintViolationInterface $violation
   *   The violation.
   *
   * @return array
   *   The element to flag, the element itself unless the adapter has a
   *   better place.
   */
  public function errorElement(array $element, ConstraintViolationInterface $violation): array;

  /**
   * Returns the schema definition array for the given data definition.
   *
   * This is used to generate config schema YAML, not to retrieve actual
   * config schema from the system.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $data_definition
   *   The data definition.
   *
   * @return array
   *   The schema definition array suitable for YAML serialization.
   */
  public function getSchemaDefinition(DataDefinitionInterface $data_definition): array;

  /**
   * Populates typed data from configuration array.
   *
   * Converts configuration format to runtime format (upcast).
   * For example, converts ['entity_type_id' => ..., 'entity_id' => ...]
   * to Entity objects.
   *
   * @param \Drupal\Core\TypedData\TypedDataInterface $data
   *   The typed data to populate.
   * @param array $configuration
   *   The configuration array.
   */
  public function setDataFromConfiguration(TypedDataInterface $data, array $configuration): void;

  /**
   * Extracts configuration array from typed data.
   *
   * Converts runtime format to configuration format (downcast).
   * For example, converts Entity objects to
   * ['entity_type_id' => ..., 'entity_id' => ...].
   *
   * @param \Drupal\Core\TypedData\TypedDataInterface $data
   *   The typed data containing runtime values.
   *
   * @return array
   *   The configuration array.
   */
  public function getConfigurationFromData(TypedDataInterface $data): array;

}
