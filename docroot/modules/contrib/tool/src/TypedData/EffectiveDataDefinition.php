<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinitionInterface;
use Drupal\Core\TypedData\MapDataDefinition;

/**
 * Builds the data definition a value is stored and validated against.
 *
 * The input and output definition families report only the constraints the
 * tool author declared: the published JSON Schema is built from
 * getConstraints() and must not advertise the typed-data defaults.
 * Validation has the opposite need - typed data validates whatever the
 * definition reports, and dropping the defaults (PrimitiveType, NotNull on
 * required definitions, data-type constraints, the entity classes' dynamic
 * EntityType and Bundle constraints) would silently stop type-checking
 * every value.
 *
 * This builder resolves the tension the way core's ContextDefinition
 * resolved it: it rebuilds a fresh core definition of the declared data
 * type from the type registry - so the definition class always matches
 * what the data type's typed-data class expects - copies the label,
 * description and required flag across, and merges the author constraints
 * into the rebuilt definition's own. Map property definitions are copied
 * across, rebuilt recursively; list item definitions are not - the rebuilt
 * list keeps its data type's untyped item, matching the previous behavior,
 * with list items validated against the declared item definition by
 * TypedInputsTrait::validateInputValue() instead.
 *
 * A rebuilt map property also carries its declared default value, in the
 * DEFAULT_VALUE_SETTING setting: core definitions have no default value of
 * their own, and MapAdapter needs it to fill an empty property element.
 *
 * A list is the one exception to copying the required flag across. For a
 * list, "required" means present, not non-empty: the published JSON Schema
 * allows [] for a required list, and the advertised minimum comes only from
 * a Count constraint the author declares (#3583040). Typed data disagrees.
 * Each getConstraints() call adds NotNull through
 * TypedDataManager::getDefaultConstraints() whenever isRequired() is TRUE,
 * and core's NotNullConstraintValidator reads an empty list as NULL. So the
 * rebuilt list is not marked required - the only way to keep NotNull off
 * it - and the value walkers reject NULL for a required list themselves.
 *
 * A map is not marked required either, in both directions, for the same
 * reason: required means present and not NULL, and an empty map is still a
 * value (#3583069). NotNull reads an empty map, and a map whose values are
 * all NULL, as NULL. The value walkers reject NULL for a required map
 * themselves, and check the declared properties of a map before typed data
 * sees the value, so a map missing a required property still fails there:
 * core skips the properties of an empty map
 * (https://www.drupal.org/project/drupal/issues/3256536). "Must not be
 * empty" is an explicit NotBlank or Count the author declares.
 *
 * createFrom() is supported API for consumers. It returns a fresh core
 * definition and never modifies the declared one, so a caller may call it
 * as often as it needs to. Hand that returned definition to
 * plugin.manager.tool.typed_data_adapter and to TypedDataManager::create()
 * when building a form element, extracting a submitted value or building a
 * typed data object for a tool input or output: those two want the
 * definition the value is stored and validated against, not the author's
 * declaration. It replaces the InputDefinitionInterface::getDataDefinition()
 * removed in #3583019.
 *
 * To validate an input value, call
 * TypedInputsInterface::validateInputValue() with the declared definition.
 * Calling validate() on typed data built from the returned definition skips
 * list items and the required check on lists and maps, and it runs entity
 * field validation that tool inputs do not apply.
 *
 * @see \Drupal\tool\Form\ConfigureToolPluginForm::buildConfigurationForm()
 * @see \Drupal\tool\Form\ExecuteToolPluginForm::buildConfigurationForm()
 *
 * @api
 */
final class EffectiveDataDefinition {

  /**
   * The setting that carries a map property's declared default value.
   *
   * @internal
   *   Value-storage plumbing between createFrom() and MapAdapter; not a
   *   public API.
   */
  public const DEFAULT_VALUE_SETTING = 'tool_default_value';

  /**
   * Builds the effective definition for value storage and validation.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface|\Drupal\Core\Plugin\Context\ContextDefinitionInterface $definition
   *   The declared definition, usually an input or output definition. A
   *   core context definition - the ai module's override path still
   *   supplies them - answers through its own getDataDefinition() rebuild.
   *
   * @return \Drupal\Core\TypedData\DataDefinitionInterface
   *   A fresh core definition carrying the merged constraint set. The
   *   declared definition is never modified.
   *
   * @throws \Exception
   *   When the declared data type is not a known typed-data type.
   */
  public static function createFrom(DataDefinitionInterface|ContextDefinitionInterface $definition): DataDefinitionInterface {
    if (!$definition instanceof DataDefinitionInterface) {
      return $definition->getDataDefinition();
    }

    $manager = \Drupal::typedDataManager();
    $effective = $manager->createDataDefinition($definition->getDataType());
    if (!$effective) {
      throw new \Exception("The data type '{$definition->getDataType()}' is invalid");
    }
    // The manager is typed as returning the interface, which has no
    // setters; every core definition class is a DataDefinition.
    assert($effective instanceof DataDefinition);
    // A required list or map is not marked required here, so typed data
    // adds no NotNull to it; see the class documentation. Neither is an
    // output that says a present value may be null (#3583043), nor an input
    // that accepts null as a value (#3583106).
    $may_be_empty = $effective instanceof ListDataDefinitionInterface
      || $effective instanceof MapDataDefinition;
    $nullable = ($definition instanceof OutputDefinitionInterface || $definition instanceof InputDefinitionInterface)
      && $definition->isNullable();
    $effective->setLabel($definition->getLabel())
      ->setDescription($definition->getDescription())
      ->setRequired($definition->isRequired() && !$may_be_empty && !$nullable);
    $effective->setConstraints($effective->getConstraints() + $definition->getConstraints());

    self::copyPropertyDefinitions($definition, $effective);
    return $effective;
  }

  /**
   * Copies a map family definition's properties onto a rebuilt definition.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $declared
   *   The declared definition.
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $effective
   *   The freshly rebuilt definition.
   */
  private static function copyPropertyDefinitions(DataDefinitionInterface $declared, DataDefinitionInterface $effective): void {
    if ($declared instanceof MapDataDefinition && $effective instanceof MapDataDefinition) {
      foreach ($declared->getPropertyDefinitions() as $name => $property) {
        $rebuilt = self::createFrom($property);
        if ($property instanceof InputDefinitionInterface && $property->getDefaultValue() !== NULL) {
          assert($rebuilt instanceof DataDefinition);
          $rebuilt->setSetting(self::DEFAULT_VALUE_SETTING, $property->getDefaultValue());
        }
        $effective->setPropertyDefinition($name, $rebuilt);
      }
    }
  }

}
