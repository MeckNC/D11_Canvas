<?php

declare(strict_types=1);

namespace Drupal\tool\TypedData\Adapter;

use Drupal\Component\Plugin\PluginBase;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Base class for data_type_adapter plugins.
 *
 * @api
 */
abstract class TypedDataAdapterBase extends PluginBase implements TypedDataAdapterInterface {

  use DependencySerializationTrait;
  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    // Cast the label to a string since it is a TranslatableMarkup object.
    return (string) $this->pluginDefinition['label'];
  }

  /**
   * {@inheritdoc}
   */
  public function extractValue(DataDefinitionInterface $definition, array $element, mixed $submitted): mixed {
    // An empty string is how a single input spells "nothing". Casts between
    // types are the host's, done once where it hands the values on
    // (#3583054).
    return $submitted === '' ? NULL : $submitted;
  }

  /**
   * {@inheritdoc}
   */
  public function errorElement(array $element, ConstraintViolationInterface $violation): array {
    return $element;
  }

  /**
   * Carries a definition's label, description and flags onto an element.
   *
   * Properties the host already set on the element win.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition.
   * @param array $element
   *   The element so far.
   *
   * @return array
   *   The element, described.
   */
  protected function describeElement(DataDefinitionInterface $definition, array $element): array {
    return $element + [
      '#title' => $definition->getLabel(),
      '#description' => $definition->getDescription(),
      '#description_display' => 'after',
      '#required' => $definition->isRequired(),
      '#disabled' => $definition->isReadOnly(),
    ];
  }

  /**
   * Returns the #maxlength a Length constraint on the definition calls for.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition.
   *
   * @return array
   *   The property to add to a text input, or nothing.
   */
  protected function lengthProperties(DataDefinitionInterface $definition): array {
    $length = $definition->getConstraints()['Length'] ?? NULL;
    // The constraint's default option is its maximum.
    $max = is_array($length) ? ($length['max'] ?? NULL) : $length;
    return is_numeric($max) ? ['#maxlength' => (int) $max] : [];
  }

  /**
   * Returns the #min and #max a Range constraint on the definition calls for.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition.
   *
   * @return array
   *   The properties to add to a number input, or nothing.
   */
  protected function rangeProperties(DataDefinitionInterface $definition): array {
    $range = $definition->getConstraints()['Range'] ?? NULL;
    if (!is_array($range)) {
      return [];
    }
    $properties = [];
    foreach (['min', 'max'] as $bound) {
      if (is_numeric($range[$bound] ?? NULL)) {
        $properties['#' . $bound] = $range[$bound];
      }
    }
    return $properties;
  }

  /**
   * {@inheritdoc}
   */
  public function setDataFromConfiguration(TypedDataInterface $data, array $configuration): void {
    // Default: just set the value as-is from configuration.
    if (isset($configuration['value'])) {
      $data->setValue($configuration['value']);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getConfigurationFromData(TypedDataInterface $data): array {
    // Default: just return the value as-is.
    return ['value' => $data->getValue()];
  }

  /**
   * {@inheritdoc}
   */
  public function getSchemaDefinition(DataDefinitionInterface $data_definition): array {
    $schema = [
      'type' => $data_definition->getDataType(),
    ];

    $label = $data_definition->getLabel();
    if ($label) {
      $schema['label'] = (string) $label;
    }

    // All config values are optional since tools can receive runtime values.
    // This allows partial configuration with runtime-provided values.
    $schema['nullable'] = TRUE;

    // Map TypedData constraints to config schema constraints.
    // Skip NotNull constraint since all config values are optional.
    $typed_data_constraints = $data_definition->getConstraints();
    if (!empty($typed_data_constraints)) {
      foreach ($typed_data_constraints as $constraint_name => $constraint_options) {
        // Skip NotNull - all config values are optional.
        if ($constraint_name !== 'NotNull') {
          $schema['constraints'][$constraint_name] = $constraint_options ?: [];
        }
      }
    }

    return $schema;
  }

}
