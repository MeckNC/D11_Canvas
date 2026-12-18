<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\TypedData\Adapter;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\ComplexDataDefinitionInterface;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterBase;
use Drupal\tool\Attribute\TypedDataAdapter;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterTrait;

/**
 * Plugin implementation of the data_type_adapter.
 *
 * @internal
 *   Adapter plugin; the adapter manager resolves it from a definition, and its
 *   element is reached through the adapter interface.
 */
#[TypedDataAdapter(
  id: 'map',
  label: new TranslatableMarkup('Map'),
  description: new TranslatableMarkup('Map inputs for map data types.'),
)]
final class MapAdapter extends TypedDataAdapterBase {

  use TypedDataAdapterTrait;

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    return $data_definition->getDataType() === 'map';
  }

  /**
   * {@inheritdoc}
   *
   * A map with declared properties is a fieldset holding each property's
   * own element, keyed by property name. A map without is one textarea that
   * takes the map as a JSON object, under the definition's own label and
   * description (#3583026).
   */
  public function buildElement(DataDefinitionInterface $definition, mixed $value, array $element = []): array {
    $property_definitions = $this->getPropertyDefinitions($definition);
    if (!$property_definitions) {
      $element = $this->describeElement($definition, $element) + [
        '#type' => 'textarea',
        '#rows' => 10,
        '#element_validate' => [[$this, 'validateJson']],
      ];
      $element['#description'] ??= $this->t('Enter a JSON object representation of the map data.');
      // Cast to an object so keys 0, 1 are written as an object, not a list.
      $element['#default_value'] = is_array($value) && $value ? json_encode((object) $value, JSON_PRETTY_PRINT) : '';
      return $element;
    }

    $element = $this->describeElement($definition, $element) + [
      '#type' => 'fieldset',
      '#tree' => TRUE,
    ];
    foreach ($property_definitions as $name => $property_definition) {
      $element[$name] = $this->getAdapterInstance($property_definition, (string) $name)
        ->buildElement($property_definition, $this->propertyValue($property_definition, (string) $name, $value));
    }
    return $element;
  }

  /**
   * Reads the value a property element is built from.
   *
   * The stored value, else the property's declared default (#3583053). A
   * property stored as NULL stays empty. A value the property cannot hold,
   * such as a string for a nested map, is dropped, so the element is built
   * as if it were NULL.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $property_definition
   *   The property definition.
   * @param string $name
   *   The property name.
   * @param mixed $map_value
   *   The map value the element is built for.
   *
   * @return mixed
   *   The property value, or NULL.
   */
  private function propertyValue(DataDefinitionInterface $property_definition, string $name, mixed $map_value): mixed {
    $value = is_array($map_value) && array_key_exists($name, $map_value)
      ? $map_value[$name]
      : $property_definition->getSetting(EffectiveDataDefinition::DEFAULT_VALUE_SETTING);
    if ($value === NULL) {
      return NULL;
    }
    try {
      $property_definition->getClass()::createInstance($property_definition)->setValue($value);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
    return $value;
  }

  /**
   * Refuses text that is not a JSON object: the textarea's #element_validate.
   *
   * The same shape the input coercion accepts for a map given as a JSON
   * string: text that opens an object, or an empty structure, which is what
   * both `{}` and `[]` decode to. The text is checked rather than the
   * decoded array, because an object keyed 0, 1 decodes to the same array as
   * a list (#3583070). A list with items is not a map.
   *
   * @param array $element
   *   The textarea.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @see \Drupal\tool\EventSubscriber\InputTypeCoercionSubscriber
   */
  public function validateJson(array &$element, FormStateInterface $form_state): void {
    $raw = $element['#value'];
    if (!is_string($raw) || trim($raw) === '') {
      return;
    }
    $decoded = json_decode($raw, TRUE);
    if (!is_array($decoded) || ($decoded !== [] && !str_starts_with(ltrim($raw), '{'))) {
      $form_state->setError($element, $this->t('@label must be a JSON object.', [
        '@label' => $element['#title'] ?? $this->t('Value'),
      ]));
    }
  }

  /**
   * {@inheritdoc}
   *
   * A property whose element holds nothing is not in the map, so the host
   * sees it as not provided rather than as NULL.
   */
  public function extractValue(DataDefinitionInterface $definition, array $element, mixed $submitted): mixed {
    $property_definitions = $this->getPropertyDefinitions($definition);
    if (!$property_definitions) {
      if (!is_string($submitted) || trim($submitted) === '') {
        return NULL;
      }
      // validateJson() refused anything that is not an object before the
      // value is read.
      $decoded = json_decode($submitted, TRUE);
      return is_array($decoded) && ($decoded === [] || str_starts_with(ltrim($submitted), '{')) ? $decoded : NULL;
    }

    $values = [];
    foreach ($property_definitions as $name => $property_definition) {
      if (!is_array($element[$name] ?? NULL)) {
        continue;
      }
      $held = $this->getAdapterInstance($property_definition, (string) $name)
        ->extractValue($property_definition, $element[$name], is_array($submitted) ? ($submitted[$name] ?? NULL) : NULL);
      if ($held !== NULL) {
        $values[$name] = $held;
      }
    }
    return $values;
  }

  /**
   * Returns the property definitions a map declares.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The map definition.
   *
   * @return \Drupal\Core\TypedData\DataDefinitionInterface[]
   *   The property definitions, keyed by name; empty for a free-form map.
   */
  protected function getPropertyDefinitions(DataDefinitionInterface $definition): array {
    return $definition instanceof ComplexDataDefinitionInterface ? $definition->getPropertyDefinitions() : [];
  }

  /**
   * {@inheritdoc}
   */
  public function getSchemaDefinition(DataDefinitionInterface $data_definition): array {
    $schema = parent::getSchemaDefinition($data_definition);
    $schema['type'] = 'mapping';

    $property_definitions = $this->getPropertyDefinitions($data_definition);

    if (!empty($property_definitions)) {
      $schema['mapping'] = [];
      foreach ($property_definitions as $property_name => $property_definition) {
        $adapter = $this->getAdapterInstance($property_definition, (string) $property_name);
        $schema['mapping'][$property_name] = $adapter->getSchemaDefinition($property_definition);
      }

      // Add FullyValidatable constraint to mappings.
      $schema['constraints']['FullyValidatable'] = [];
    }

    return $schema;
  }

  /**
   * {@inheritdoc}
   */
  public function getConfigurationFromData(TypedDataInterface $data): array {
    $value = $data->getValue();

    // If the value is NULL, return NULL.
    if ($value === NULL) {
      return ['value' => NULL];
    }

    // If it's not an array, return NULL.
    if (!is_array($value)) {
      return ['value' => NULL];
    }

    $property_definitions = $this->getPropertyDefinitions($data->getDataDefinition());

    // If no property definitions, store the value as-is (for raw JSON maps).
    if (empty($property_definitions)) {
      return ['value' => $value];
    }

    // Convert each property using its adapter.
    $result = [];
    foreach ($property_definitions as $property_name => $property_definition) {
      if (!array_key_exists($property_name, $value)) {
        continue;
      }

      $adapter = $this->getAdapterInstance($property_definition, (string) $property_name);

      // Create a temporary typed data object for the property.
      $property_data = $property_definition->getClass()::createInstance($property_definition);
      $property_data->setValue($value[$property_name]);

      // Use the adapter to get configuration.
      $property_config = $adapter->getConfigurationFromData($property_data);
      $result[$property_name] = $property_config['value'] ?? NULL;
    }

    return ['value' => $result];
  }

  /**
   * {@inheritdoc}
   */
  public function setDataFromConfiguration(TypedDataInterface $data, array $configuration): void {
    if (!isset($configuration['value'])) {
      return;
    }

    $config_value = $configuration['value'];

    // If NULL, set NULL.
    if ($config_value === NULL) {
      $data->setValue(NULL);
      return;
    }

    // If it's not an array, set NULL.
    if (!is_array($config_value)) {
      $data->setValue(NULL);
      return;
    }

    $property_definitions = $this->getPropertyDefinitions($data->getDataDefinition());

    // If no property definitions, set the value as-is (for raw JSON maps).
    if (empty($property_definitions)) {
      $data->setValue($config_value);
      return;
    }

    // Convert each property from config format back to runtime format.
    $result = [];
    foreach ($property_definitions as $property_name => $property_definition) {
      if (!array_key_exists($property_name, $config_value)) {
        continue;
      }

      $adapter = $this->getAdapterInstance($property_definition, $property_name . '_from_config');

      // Create a temporary typed data object for the property.
      $property_data = $property_definition->getClass()::createInstance($property_definition);

      // Use the adapter to load from configuration.
      $adapter->setDataFromConfiguration($property_data, ['value' => $config_value[$property_name]]);

      $result[$property_name] = $property_data->getValue();
    }

    $data->setValue($result);
  }

}
