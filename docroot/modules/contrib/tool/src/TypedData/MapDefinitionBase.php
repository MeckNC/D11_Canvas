<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\MapDataDefinition;

/**
 * Base class of the map definition family.
 *
 * Extended by MapInputDefinition and MapOutputDefinition. Carries authored
 * property definitions and an optional item definition that survive cloning
 * and serialization, and a default value assembled from the properties.
 *
 * The item definition describes the value of every key the map does not
 * declare, such as a config sequence keyed by name: target_bundles maps each
 * bundle ID to a string. It is advertised as the JSON Schema
 * additionalProperties keyword, and each such value is validated and
 * transformed against it (#3583070). Without one, a key the map does not
 * declare is neither described nor validated.
 *
 * @api
 */
abstract class MapDefinitionBase extends MapDataDefinition {
  use ToolDataDefinitionTrait;

  /**
   * The definition of each value whose key the map does not declare.
   */
  protected InputDefinitionInterface|OutputDefinitionInterface|null $itemDefinition = NULL;

  /**
   * Ensures property and item definitions are not shared by cloned definitions.
   */
  public function __clone() {
    foreach ($this->propertyDefinitions ?? [] as $name => $definition) {
      $this->propertyDefinitions[$name] = clone $definition;
    }
    if (isset($this->itemDefinition)) {
      $this->itemDefinition = clone $this->itemDefinition;
    }
  }

  /**
   * Keeps the property definitions when serialized.
   *
   * ComplexDataDefinitionBase::__sleep() drops them because entity data
   * definitions derive theirs lazily. Ours are authored, and plugin
   * definitions travel through the discovery cache, so they must survive.
   */
  public function __sleep(): array {
    $vars = get_object_vars($this);
    unset($vars['typedDataManager']);
    return array_keys($vars);
  }

  /**
   * Sets the property definitions.
   *
   * Cloning a map copies its properties without setting them.
   *
   * @param array<string, \Drupal\tool\TypedData\InputDefinitionInterface|\Drupal\tool\TypedData\OutputDefinitionInterface> $property_definitions
   *   The property definitions keyed by property name.
   *
   * @return $this
   */
  public function setPropertyDefinitions(array $property_definitions): static {
    foreach ($property_definitions as $name => $property_definition) {
      // PHP turns a numeric key such as the "403" in system.site's page
      // mapping into an integer, so integer keys are names too.
      if (!is_string($name) && !is_int($name)) {
        throw new \InvalidArgumentException('Value definition names must be strings.');
      }
      if (!$property_definition instanceof InputDefinitionInterface && !$property_definition instanceof OutputDefinitionInterface) {
        throw new \InvalidArgumentException('Value definitions must be input or output definitions.');
      }
    }
    $this->propertyDefinitions = $property_definitions;
    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * Routes through setPropertyDefinitions(), so a single property passes the
   * same checks as a full set, including each family's boundary.
   */
  public function setPropertyDefinition($name, ?DataDefinitionInterface $definition = NULL): static {
    $property_definitions = $this->getPropertyDefinitions();
    if (isset($definition)) {
      $property_definitions[$name] = $definition;
    }
    else {
      unset($property_definitions[$name]);
    }
    return $this->setPropertyDefinitions($property_definitions);
  }

  /**
   * Gets the property definitions.
   *
   * @return array<string, \Drupal\tool\TypedData\InputDefinitionInterface|\Drupal\tool\TypedData\OutputDefinitionInterface>
   *   The property definitions keyed by property name.
   */
  public function getPropertyDefinitions(): array {
    // @phpstan-ignore return.type
    return $this->propertyDefinitions ?? [];
  }

  /**
   * Gets a specific property definition by name.
   */
  public function getPropertyDefinition($name): ?DataDefinitionInterface {
    $definition = $this->propertyDefinitions[$name] ?? NULL;
    return $definition instanceof InputDefinitionInterface || $definition instanceof OutputDefinitionInterface ? $definition : NULL;
  }

  /**
   * Sets the definition of each value whose key the map does not declare.
   *
   * The parameter is typed like the list family's, and the family boundary
   * is enforced at runtime the same way.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface|null $definition
   *   The item definition, or NULL for none.
   *
   * @return $this
   */
  public function setItemDefinition(?DataDefinitionInterface $definition): static {
    if ($definition !== NULL && !$definition instanceof InputDefinitionInterface && !$definition instanceof OutputDefinitionInterface) {
      throw new \InvalidArgumentException('The item definition must be an input or output definition.');
    }
    $this->itemDefinition = $definition;
    return $this;
  }

  /**
   * Gets the definition of each value whose key the map does not declare.
   *
   * @return \Drupal\tool\TypedData\InputDefinitionInterface|\Drupal\tool\TypedData\OutputDefinitionInterface|null
   *   The item definition, or NULL when the map has none.
   */
  public function getItemDefinition(): InputDefinitionInterface|OutputDefinitionInterface|null {
    return $this->itemDefinition;
  }

  /**
   * Gets the values whose keys the map does not declare.
   *
   * @param array $value
   *   The map value.
   *
   * @return array
   *   The members of the value that the item definition describes, keyed as
   *   in the value; empty when the map has no item definition.
   */
  public function getItemValues(array $value): array {
    return $this->itemDefinition ? array_diff_key($value, $this->propertyDefinitions ?? []) : [];
  }

  /**
   * {@inheritdoc}
   *
   * A map with no explicit default that is not required stays NULL, so an
   * absent optional map is not turned into a half-filled array that fails
   * validation. A required one assembles its default from the properties.
   */
  public function getDefaultValue() {
    $default = $this->defaultValue;
    if ($default === NULL && !$this->isRequired()) {
      return NULL;
    }
    if ($default === NULL) {
      foreach ($this->getPropertyDefinitions() as $name => $property_definition) {
        $default[$name] = $property_definition->getDefaultValue();
      }
    }
    return $default;
  }

}
