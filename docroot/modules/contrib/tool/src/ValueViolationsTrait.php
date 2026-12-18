<?php

namespace Drupal\tool;

use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinition;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\Core\TypedData\Validation\ContextualValidatorInterface;
use Drupal\Core\TypedData\Validation\RecursiveValidator;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Util\PropertyPath;

/**
 * Helpers shared by input and output value validation.
 *
 * @internal
 *   Violation helpers shared by the typed inputs and outputs traits; not a
 *   public API.
 */
trait ValueViolationsTrait {

  /**
   * Adds violations with a name or position prefixed onto their path.
   *
   * The one place a violation is rebuilt under a longer path: the input or
   * output name at the top (#3583085), and each item index or property name
   * below it. A position lets a caller correcting a long list know which
   * element failed instead of guessing. It joins onto the property path the
   * way core builds nested paths ("code", "rows.0.sku", "0"), so a caller
   * grouping violations by path finds every position there, and the
   * message stays the reason alone (#3583065).
   *
   * @param \Symfony\Component\Validator\ConstraintViolationList $violations
   *   The list to add to.
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $item_violations
   *   The violations found for one input, output, item or property value.
   * @param int|string $position
   *   The input or output name, the zero-based array index or the map
   *   property name.
   */
  protected function addItemViolations(ConstraintViolationList $violations, ConstraintViolationListInterface $item_violations, int|string $position): void {
    foreach ($item_violations as $violation) {
      $violations->add(new ConstraintViolation(
        $violation->getMessage(),
        $violation->getMessageTemplate(),
        $violation->getParameters(),
        $violation->getRoot(),
        static::joinPath($position, $violation->getPropertyPath()),
        $violation->getInvalidValue(),
        $violation->getPlural(),
        $violation->getCode(),
        $violation->getConstraint(),
        $violation->getCause()
      ));
    }
  }

  /**
   * Rejects NULL for a required list, or a required map output.
   *
   * EffectiveDataDefinition does not mark a list or a map output required,
   * so typed data adds no NotNull to it and an empty one stays valid
   * (#3583040, #3583069). Required still rejects NULL: this runs core's
   * NotNull constraint on the value explicitly, so the violation is the one
   * typed data reported before.
   *
   * @param \Drupal\Core\TypedData\TypedDataInterface $typed_data
   *   The list or map typed data holding the NULL value of a required
   *   definition.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationListInterface
   *   The NotNull violation.
   *
   * @see \Drupal\tool\TypedData\EffectiveDataDefinition
   */
  protected function validateListNotNull(TypedDataInterface $typed_data): ConstraintViolationListInterface {
    $typed_data_manager = $this->getTypedDataManager();
    $not_null = $typed_data_manager->getValidationConstraintManager()->create('NotNull', []);
    return $typed_data_manager->getValidator()->validate($typed_data, [$not_null]);
  }

  /**
   * Clears core's typed data prototype cache before validating a map or list.
   *
   * Works around a Drupal core bug where TypedDataManager's prototype cache
   * keys do not include the property's data type or constraints. This causes
   * collisions when multiple MapDataDefinitions (or ListDataDefinitions)
   * define a property or item with the same name but different types or
   * constraints.
   *
   * @see https://www.drupal.org/project/drupal/issues/3616328
   */
  protected function resetTypedDataPrototypes(DataDefinitionInterface $definition): void {
    if (!$definition instanceof MapDataDefinition && !$definition instanceof ListDataDefinition) {
      return;
    }
    $typed_data_manager = \Drupal::service('typed_data_manager');
    $ref = new \ReflectionProperty($typed_data_manager, 'prototypes');
    $ref->setAccessible(TRUE);
    $ref->setValue($typed_data_manager, []);
  }

  /**
   * Validates a list or map value against the constraints its author declared.
   *
   * Only the declared constraints run, not the typed-data defaults of the
   * definition the value is built from - a required list must accept []
   * (#3583040) - and a declared Count is what bounds the value as a whole:
   * on a map it counts the properties.
   *
   * The caller's walk has already validated each item or property against
   * its own definition, but core's validator, given
   * constraints for the root, still descends into every member and runs
   * the member's own constraints - for a map, a second report of each
   * property fault, and full validation of an entity property's fields.
   * Each constraint is therefore validated as a non-root call, the way
   * core's ComplexData validates the properties it names: only the given
   * constraint runs, and a member is visited only when that constraint
   * reads it.
   *
   * A map is built from its effective definition, so a constraint reading
   * its structure - ComplexData naming a declared property - finds the
   * property with its declared type. A list keeps the untyped items of its
   * bare data type: no list constraint reads the items.
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface|\Drupal\tool\TypedData\OutputDefinitionInterface $definition
   *   The list or map input or output definition.
   * @param array $value
   *   The list or map value.
   * @param bool $members_rejected
   *   Whether the walk already reported any violation on the map value. A
   *   constraint reading a property value that does not fit the property's
   *   type - a string for a nested map, an array for a string - throws
   *   instead of reporting a violation. While the walk has rejected the
   *   value, every such exception is dropped, related to the rejected
   *   property or not: the walk's violation already rejects the value, and
   *   the remaining constraints still run one by one. Once the walk passes
   *   the value, they propagate, as the fault then lies in the declaration.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationListInterface
   *   The violations of the constraints declared on the list or map itself;
   *   its items or properties are validated against their own definitions
   *   separately.
   *
   * @throws \Exception
   *   When a constraint declaration is invalid: an unknown name, options the
   *   constraint rejects, or a constraint that cannot apply to what it
   *   reads, such as ComplexData naming a property the map does not
   *   declare. The mistake is the tool author's, so it fails loudly instead
   *   of being reported to a caller that cannot fix it (#3583048).
   */
  protected function validateDeclaredConstraints(InputDefinitionInterface|OutputDefinitionInterface $definition, array $value, bool $members_rejected = FALSE): ConstraintViolationListInterface {
    $violations = new ConstraintViolationList();
    $declared_constraints = $definition->getConstraints();
    if ($declared_constraints === []) {
      return $violations;
    }
    $typed_data_manager = $this->getTypedDataManager();
    $constraint_manager = $typed_data_manager->getValidationConstraintManager();
    $constraints = [];
    foreach ($declared_constraints as $name => $options) {
      $constraints[] = $constraint_manager->create($name, $options);
    }
    $data_definition = $definition instanceof MapDataDefinition
      ? EffectiveDataDefinition::createFrom($definition)
      : $typed_data_manager->createDataDefinition($definition->getDataType());
    // A member a constraint reads is created from the prototype cache, where
    // a same-named member of other data may sit (#3616328).
    $this->resetTypedDataPrototypes($definition);
    $validator = $typed_data_manager->getValidator();
    assert($validator instanceof RecursiveValidator);
    foreach ($constraints as $constraint) {
      // Each constraint gets its own data: reading a property the value
      // lacks adds it to the map's value, which a later Count would count.
      // A non-root call appends the data's name to the violation path and
      // fails on the NULL name of root data, so the root is named with the
      // empty string.
      $data = $typed_data_manager->create($data_definition, $value, '');
      $contextual_validator = $validator->startContext($data);
      assert($contextual_validator instanceof ContextualValidatorInterface);
      try {
        $contextual_validator->validate($data, $constraint, NULL, FALSE);
      }
      catch (\InvalidArgumentException | UnexpectedTypeException $e) {
        if (!$members_rejected) {
          throw $e;
        }
      }
      $violations->addAll($contextual_validator->getViolations());
    }
    return $violations;
  }

  /**
   * Joins a name or position onto a violation's inner path.
   *
   * The one place a path segment is prefixed: the input or output name at
   * the top (#3583085), and each item index or property name below it
   * (#3583065). Symfony's join keeps an index segment as "name[0]", not
   * "name.[0]".
   *
   * @param string|int $prefix
   *   The input or property name.
   * @param string $path
   *   The inner property path, possibly empty.
   *
   * @return string
   *   The joined path.
   */
  protected static function joinPath(string|int $prefix, string $path): string {
    return $path === '' ? (string) $prefix : PropertyPath::append((string) $prefix, $path);
  }

}
