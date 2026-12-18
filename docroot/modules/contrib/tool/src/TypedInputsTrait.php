<?php

namespace Drupal\tool;

use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\ListDataDefinition;
use Drupal\Core\TypedData\ListDataDefinitionInterface;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\Core\TypedData\PrimitiveInterface;
use Drupal\Core\TypedData\Type\BooleanInterface;
use Drupal\Core\TypedData\Type\DateTimeInterface;
use Drupal\Core\TypedData\Type\DecimalInterface;
use Drupal\Core\TypedData\Type\DurationInterface;
use Drupal\Core\TypedData\Type\FloatInterface;
use Drupal\Core\TypedData\Type\IntegerInterface;
use Drupal\Core\TypedData\Type\StringInterface;
use Drupal\Core\TypedData\Type\UriInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\Core\TypedData\TypedDataTrait;
use Drupal\tool\Exception\InputException;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\InputDefinitionRefinerInterface;
use Drupal\tool\TypedData\MapInputDefinition;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Provides typed inputs functionality for plugins.
 *
 * @internal
 *   Implementation of TypedInputsInterface for ToolBase; a tool extends
 *   ToolBase rather than using the trait.
 */
trait TypedInputsTrait {

  use DependencySerializationTrait;
  use TypedDataTrait;
  use ValueViolationsTrait;

  const STORAGE_CONFIGURATION = 'config';
  const STORAGE_INPUT = 'input';
  const INPUT_SOURCE_INPUT = 'input';
  const INPUT_SOURCE_CONFIG = 'config';
  const INPUT_SOURCE_LOCKED = 'locked';
  const INPUT_SOURCE_DEFAULT = 'default';

  /**
   * The input definitions for this plugin.
   *
   * @var \Drupal\tool\TypedData\InputDefinitionInterface[]
   */
  protected ?array $inputDefinitions = NULL;

  /**
   * The storage for input and configuration values.
   *
   * Values are held as typed data; only explicitly set names have an
   * entry. A NULL entry marks a name explicitly set to NULL: it has no
   * typed data - map and list typed data would read a stored NULL back as
   * an empty array - and reads resolve through the definition default,
   * the way a value-less core Context resolved before #3583018.
   *
   * @var array<string, array<string, \Drupal\Core\TypedData\TypedDataInterface|null>>
   */
  protected array $storage = [];

  /**
   * The form adapter instances for the input definitions.
   *
   * @var \Drupal\tool\TypedData\Adapter\TypedDataAdapterInterface[]|null
   */
  protected ?array $formAdapterInstances = NULL;

  /**
   * {@inheritdoc}
   */
  public function getConfiguration(): array {
    $configuration = [];
    foreach ($this->getInputDefinitions() as $name => $definition) {
      $configuration[$name] = $this->hasConfigurationValue($name)
        ? $this->getConfigurationValue($name)
        : $definition->getDefaultValue();
    }
    return $configuration;
  }

  /**
   * {@inheritdoc}
   */
  public function setConfiguration(array $configuration): static {
    // Storage holds only explicitly configured values: seeding definition
    // defaults here would make hasConfigurationValue() conflate "configured"
    // with "defaulted", mislabel the executable value source, and leave the
    // default branch of the resolution chain unreachable. Defaults are
    // applied by getConfiguration() and getExecutableValue() instead.
    $this->storage[self::STORAGE_CONFIGURATION] = [];
    foreach (array_keys($this->getInputDefinitions()) as $name) {
      if (array_key_exists($name, $configuration)) {
        $this->setConfigurationValue($name, $configuration[$name], TRUE);
      }
    }
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return array_map(function ($definition) {
      return $definition->getDefaultValue();
    }, $this->getInputDefinitions());
  }

  /**
   * {@inheritdoc}
   */
  public function getExecutableValues(bool $skip_validation = FALSE): array {
    $values = $this->resolveInputValues();
    if (!$skip_validation) {
      $violations = $this->validateInputValues($values);
      if ($violations->count() > 0) {
        throw InputException::fromViolations($violations);
      }
    }
    return $values;
  }

  /**
   * {@inheritdoc}
   */
  public function getExecutableValue(string $name, bool $skip_validation = FALSE): mixed {
    $definition = $this->getInputDefinition($name);
    if ($definition->isLocked()) {
      $value = $definition->getDefaultValue();
      $source = self::INPUT_SOURCE_LOCKED;
    }
    // Next, check if an input value has been set. An explicit NULL keeps
    // the input as the executable source but resolves through the
    // definition default, as a value-less core Context did, unless the
    // input is nullable: then the NULL is the value (#3583106).
    elseif (array_key_exists($name, $this->storage[self::STORAGE_INPUT] ?? [])) {
      $stored = $this->storage[self::STORAGE_INPUT][$name];
      $value = $stored instanceof TypedDataInterface
        ? $this->getTypedDataManager()->getCanonicalRepresentation($stored)
        : $this->resolveNullValue($definition);
      $source = self::INPUT_SOURCE_INPUT;
    }
    // Next, check if a configuration value has been set.
    elseif ($this->hasConfigurationValue($name)) {
      $value = $this->getConfigurationValue($name);
      $source = self::INPUT_SOURCE_CONFIG;
    }
    // Finally, use the default value.
    else {
      $value = $definition->getDefaultValue();
      $source = self::INPUT_SOURCE_DEFAULT;
    }
    $value = $this->prepareExecutableValue($name, $definition, self::withPropertyDefaults($definition, $value), $source);
    if (!$skip_validation) {
      // Validated as a named set, so the violations carry the input's name
      // on their paths the way getExecutableValues() reports them.
      $violations = $this->validateInputValues([$name => $value]);
      if ($violations->count() > 0) {
        throw InputException::fromViolations($violations);
      }
    }
    return $value;
  }

  /**
   * Prepares a value for execution based on its input definition.
   *
   * Template-method hook for the executable value resolution chain; not
   * part of the public API (#3582962).
   *
   * @param string $name
   *   The name of the input.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition.
   * @param mixed $value
   *   The value to prepare.
   * @param string $source
   *   The source of the value: one of the INPUT_SOURCE_* constants.
   *
   * @return mixed
   *   The prepared executable value.
   */
  protected function prepareExecutableValue(string $name, InputDefinitionInterface $definition, mixed $value, string $source): mixed {
    // Source should be one of: input, config, locked, default.
    $allowed_sources = [
      self::INPUT_SOURCE_INPUT,
      self::INPUT_SOURCE_CONFIG,
      self::INPUT_SOURCE_LOCKED,
      self::INPUT_SOURCE_DEFAULT,
    ];
    if (!in_array($source, $allowed_sources, TRUE)) {
      throw new \InvalidArgumentException('Source must be one of: input, config, locked, default.');
    }
    return $value;
  }

  /**
   * Fills each absent optional map property with its default value.
   *
   * The input schema advertises a property's default, so a caller may leave
   * the property out, the way it leaves out a top-level input. Nested maps,
   * list items and map items are filled the same way (#3583135). A required
   * property is not filled: a required map assembles its default from its
   * properties, which would hide a value the caller had to send.
   */
  private static function withPropertyDefaults(InputDefinitionInterface $definition, mixed $value): mixed {
    if (!is_array($value)) {
      return $value;
    }
    if ($definition instanceof ListDataDefinition) {
      $item_definition = $definition->getItemDefinition();
      if (!$item_definition instanceof InputDefinitionInterface) {
        return $value;
      }
      foreach ($value as $delta => $item) {
        $value[$delta] = self::withPropertyDefaults($item_definition, $item);
      }
      return $value;
    }
    if (!$definition instanceof MapDataDefinition) {
      return $value;
    }
    foreach ($definition->getPropertyDefinitions() as $property_name => $property_definition) {
      if (!$property_definition instanceof InputDefinitionInterface) {
        continue;
      }
      // On a property that is optional and not nullable, null means "not
      // given", the same rule as a top-level input: it reads as absent and
      // gets the default below (#3583106).
      if (array_key_exists($property_name, $value) && $value[$property_name] === NULL
        && !$property_definition->isRequired() && !self::nullIsValue($property_definition)) {
        unset($value[$property_name]);
      }
      if (array_key_exists($property_name, $value)) {
        $value[$property_name] = self::withPropertyDefaults($property_definition, $value[$property_name]);
      }
      elseif (!$property_definition->isRequired() && $property_definition->getDefaultValue() !== NULL) {
        $value[$property_name] = self::withPropertyDefaults($property_definition, $property_definition->getDefaultValue());
      }
    }
    if ($definition instanceof MapInputDefinition && ($item_definition = $definition->getItemDefinition())) {
      foreach ($definition->getItemValues($value) as $key => $item) {
        $value[$key] = self::withPropertyDefaults($item_definition, $item);
      }
    }
    return $value;
  }

  /**
   * {@inheritdoc}
   */
  public function setInputDefinitions(array $input_definitions): static {
    $old_input_definitions = $this->inputDefinitions ?? [];
    $this->inputDefinitions = $input_definitions;
    foreach ($input_definitions as $name => $definition) {
      if (isset($old_input_definitions[$name]) && $old_input_definitions[$name] !== $definition && $this->hasInputValue($name)) {
        $value = $this->getInputValue($name);
        $this->storage[self::STORAGE_INPUT][$name] = $value === NULL
          ? NULL
          : $this->getTypedDataManager()->create(EffectiveDataDefinition::createFrom($definition), $value);
      }
    }
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function hasInputDefinition(string $name): bool {
    $inputs = $this->getInputDefinitions(TRUE);
    return isset($inputs[$name]);
  }

  /**
   * {@inheritdoc}
   */
  public function getInputDefinitions(bool $include_locked = FALSE): array {
    if (!isset($this->inputDefinitions)) {
      $definition = $this->getPluginDefinition();
      assert($definition instanceof ToolDefinition);
      // Plugin definitions are shared, but input definitions are mutable.
      $this->inputDefinitions = [];
      foreach ($definition->getInputDefinitions(TRUE) as $name => $input_definition) {
        $this->inputDefinitions[$name] = clone $input_definition;
      }
    }
    if (!$include_locked) {
      return array_filter($this->inputDefinitions, function ($definition) {
        return !$definition->isLocked();
      });
    }
    return $this->inputDefinitions;
  }

  /**
   * {@inheritdoc}
   */
  public function getInputDefinition(string $name): InputDefinitionInterface {
    $inputs = $this->getInputDefinitions(TRUE);
    if (isset($inputs[$name])) {
      return $inputs[$name];
    }
    // Name the inputs a caller can set, so the next call can be corrected
    // from the message alone. Locked inputs cannot be set and are left out.
    $accepted = array_keys($this->getInputDefinitions());
    $message = $accepted
      ? new TranslatableMarkup('This input is not defined for the tool. It takes @inputs.', ['@inputs' => implode(', ', $accepted)])
      : new TranslatableMarkup('This input is not defined for the tool. It takes no inputs.');
    throw new InputException($message, 0, NULL, inputNames: [$name]);
  }

  /**
   * {@inheritdoc}
   */
  public function getInputData(string $name): TypedDataInterface {
    $definition = $this->getInputDefinition($name);
    $stored = $this->storage[self::STORAGE_INPUT][$name] ?? NULL;
    // An input set to NULL resolves the way getInputValue() reads it: NULL on
    // a nullable input, otherwise the default (#3583106).
    $value = match (TRUE) {
      $stored instanceof TypedDataInterface => $this->getTypedDataManager()->getCanonicalRepresentation($stored),
      array_key_exists($name, $this->storage[self::STORAGE_INPUT] ?? []) => $this->resolveNullValue($definition),
      default => $definition->getDefaultValue(),
    };
    return $this->getTypedDataManager()
      ->create(EffectiveDataDefinition::createFrom($definition), $value);
  }

  /**
   * Resolves the value of an input without a stored value.
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition.
   *
   * @return mixed
   *   The definition's default value.
   *
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   When the definition is required and has no default value - the same
   *   resolution core's Context applied to a value-less context.
   */
  private function resolveDefaultValue(InputDefinitionInterface $definition): mixed {
    $default_value = $definition->getDefaultValue();
    if (!isset($default_value) && $definition->isRequired()) {
      throw new ContextException("The '{$definition->getDataType()}' context is required and not present.");
    }
    return $default_value;
  }

  /**
   * Resolves a value explicitly set to NULL.
   *
   * On a nullable input NULL is the value. Otherwise NULL means the input
   * was not given, so it resolves through the default (#3583106).
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition.
   *
   * @return mixed
   *   NULL for a nullable input, otherwise the default value.
   */
  private function resolveNullValue(InputDefinitionInterface $definition): mixed {
    return self::nullIsValue($definition) ? NULL : $this->resolveDefaultValue($definition);
  }

  /**
   * Whether an input takes null as a value.
   *
   * A nullable input does, unless it also declares NotNull, or NotBlank
   * without allowNull: the schema then advertises no null, so the input
   * reads null as "not given" the way an input that is not nullable does
   * (#3583106).
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition.
   *
   * @return bool
   *   TRUE when null is a value of this input.
   */
  private static function nullIsValue(InputDefinitionInterface $definition): bool {
    if (!$definition->isNullable()) {
      return FALSE;
    }
    $constraints = $definition->getConstraints();
    if (array_key_exists('NotNull', $constraints)) {
      return FALSE;
    }
    if (array_key_exists('NotBlank', $constraints)) {
      $options = $constraints['NotBlank'];
      $allow_null = is_array($options) ? ($options['allowNull'] ?? FALSE) : ($options->allowNull ?? FALSE);
      return $allow_null === TRUE;
    }
    return TRUE;
  }

  /**
   * Whether the value an input resolves from was explicitly set to NULL.
   *
   * The input value wins over the configuration value, the same order
   * getExecutableValue() reads them in. A locked input reads its default.
   *
   * @param string $name
   *   The input name.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition.
   *
   * @return bool
   *   TRUE when the resolving value is an explicit NULL.
   */
  private function hasExplicitNull(string $name, InputDefinitionInterface $definition): bool {
    return !$definition->isLocked()
      && (array_key_exists($name, $this->storage[self::STORAGE_INPUT] ?? [])
        ? $this->storage[self::STORAGE_INPUT][$name] === NULL
        : ($this->hasConfigurationValue($name) && $this->storage[self::STORAGE_CONFIGURATION][$name] === NULL));
  }

  /**
   * {@inheritdoc}
   */
  public function hasInputValue(string $name): bool {
    return array_key_exists($name, $this->storage[self::STORAGE_INPUT] ?? []);
  }

  /**
   * {@inheritdoc}
   */
  public function getInputValues(): array {
    $values = [];
    foreach ($this->getInputDefinitions() as $name => $definition) {
      if (!array_key_exists($name, $this->storage[self::STORAGE_INPUT] ?? [])) {
        $values[$name] = NULL;
        continue;
      }
      $stored = $this->storage[self::STORAGE_INPUT][$name];
      $values[$name] = $stored instanceof TypedDataInterface
        ? $this->getTypedDataManager()->getCanonicalRepresentation($stored)
        : $this->resolveNullValue($definition);
    }
    return $values;
  }

  /**
   * {@inheritdoc}
   */
  public function getInputValue(string $name): mixed {
    $stored = $this->storage[self::STORAGE_INPUT][$name] ?? NULL;
    if ($stored instanceof TypedDataInterface) {
      return $this->getTypedDataManager()->getCanonicalRepresentation($stored);
    }
    // An input that was never set, or was set to NULL, reads as its default
    // value, while a required input without one throws - the same
    // resolution core's Context applied before #3583018. A nullable input
    // set to NULL reads as NULL (#3583106). An undeclared name throws from
    // the definition lookup.
    $definition = $this->getInputDefinition($name);
    return array_key_exists($name, $this->storage[self::STORAGE_INPUT] ?? [])
      ? $this->resolveNullValue($definition)
      : $this->resolveDefaultValue($definition);
  }

  /**
   * {@inheritdoc}
   */
  public function setInputValue(string $name, $value): static {
    if ($this->getInputDefinition($name)->isLocked()) {
      throw new InputException(new TranslatableMarkup('This input is locked and cannot be changed.'), 0, NULL, inputNames: [$name]);
    }
    // Reject NULL items in list inputs before typed-data storage
    // can silently coerce them (e.g. NULL map items become empty arrays).
    // An item slot in a list cannot be "omitted" — it either holds a value
    // or should not exist.
    $definition = $this->getInputDefinition($name);
    $item_definition = $definition instanceof ListDataDefinition ? $definition->getItemDefinition() : NULL;
    $nullable_items = $item_definition instanceof InputDefinitionInterface && self::nullIsValue($item_definition);
    if (is_array($value) && $definition->getDataType() === 'list'
      && !$nullable_items && in_array(NULL, $value, TRUE)) {
      throw new InputException(new TranslatableMarkup('This input must not contain NULL items.'), 0, NULL, inputNames: [$name]);
    }
    try {
      // A NULL value stores a marker rather than typed data holding NULL:
      // core Context never stored a NULL either (it produced a value-less
      // context), and map or list typed data would read a stored NULL back
      // as an empty array. Reads then resolve through the definition
      // default, exactly as they did for a value-less context, unless the
      // input takes null as a value (#3583106).
      $this->storage[self::STORAGE_INPUT][$name] = $value === NULL
        ? NULL
        : $this->getTypedDataManager()->create(EffectiveDataDefinition::createFrom($definition), $value);
    }
    catch (\InvalidArgumentException $e) {
      // Typed data rejects structurally un-storable values (e.g. a string
      // for a map input) at storage time, before validation can run and
      // name the input. Rethrow naming the input, so invokers can echo which
      // input failed alongside the input schema without parsing the message
      // (#3583085).
      throw new InputException($e->getMessage(), 0, $e, inputNames: [$name]);
    }
    // If this plugin can refine input definitions, check if this input is a
    // dependency for any refiners and apply them if so.
    if ($this instanceof InputDefinitionRefinerInterface) {
      $input_definitions = $this->getInputDefinitions(TRUE);
      $plugin_definition = $this->getPluginDefinition();
      assert($plugin_definition instanceof ToolDefinition);
      $refiners = $plugin_definition->getInputDefinitionRefiners();
      foreach ($refiners as $target => $dependencies) {
        if (in_array($name, $dependencies, TRUE)) {
          // Prepare the values for the dependencies and validate.
          $simulated_values = array_intersect_key($this->getExecutableValues(TRUE), array_flip($dependencies));
          $violations = $this->validateInputValues($simulated_values);
          $original_definition = clone $plugin_definition->getInputDefinition($target);
          // A refiner narrows one input using the values of the others, so it
          // can only run once every dependency it declares has a value. Setting
          // one dependency would otherwise invoke the refiner while the rest
          // are still NULL, and an optional dependency being NULL is
          // indistinguishable from a deliberate value, so no violation is
          // raised and the refiner is left to dereference NULL.
          $dependencies_resolved = $this->refinerDependenciesResolved($dependencies, $simulated_values);
          // If no violations, refine the target input definition.
          if ($dependencies_resolved && $violations->count() === 0) {
            $refined_definition = $this->refineInputDefinition($target, $original_definition, $simulated_values);
            $this->assertRefinementNarrows($target, $original_definition, $refined_definition);
            $input_definitions[$target] = $refined_definition;
          }
          // If violations exist, or a dependency has no value yet, revert to
          // the original definition.
          else {
            $input_definitions[$target] = $original_definition;
          }
        }
      }
      $this->setInputDefinitions($input_definitions);
    }
    return $this;
  }

  /**
   * Determines whether every dependency a refiner declares has a value.
   *
   * Refiners are dispatched from ::setInputValue() for each of their
   * dependencies in turn, so a refiner declaring more than one fires as soon
   * as the first arrives. A refiner may reasonably assume the dependencies it
   * declared are present, so defer it until they all are.
   *
   * @param string[] $dependencies
   *   The input names the refiner declares as its dependencies.
   * @param array<string, mixed> $values
   *   The resolved values of those inputs, keyed by input name.
   *
   * @return bool
   *   TRUE when every dependency resolved to a non-NULL value.
   */
  protected function refinerDependenciesResolved(array $dependencies, array $values): bool {
    foreach ($dependencies as $dependency) {
      if (($values[$dependency] ?? NULL) === NULL) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Asserts that a refined definition only narrows the original.
   *
   * The unrefined definition produces the schema invokers advertise, which
   * is static; a refinement changing the data type makes
   * the advertised and accepted shapes disagree, so values passing the
   * invoker's schema validation would fail here and vice versa. Refining
   * 'any' is always narrowing (an untyped schema accepts every value), as
   * is refining an entity type to one of its sub-types.
   *
   * @param string $name
   *   The refined input name.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $original
   *   The definition as declared by the plugin.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $refined
   *   The definition the refiner returned.
   *
   * @throws \LogicException
   *   When the refinement changes the data type, the item data type of a
   *   list or the multiplicity.
   */
  protected function assertRefinementNarrows(string $name, InputDefinitionInterface $original, InputDefinitionInterface $refined): void {
    $original_type = $original->getDataType();
    if ($original_type === 'any') {
      return;
    }
    $refined_type = $refined->getDataType();

    if ($refined_type !== $original_type && !str_starts_with($refined_type, $original_type . ':')) {
      throw new \LogicException(sprintf(
        'Refining the %s input must not change its data type (%s to %s): refinement may only narrow what the advertised schema accepts.',
        $name,
        $original_type,
        $refined_type,
      ));
    }

    // A list narrows item by item: its item type follows the rule above for
    // a data type. A multiple input becomes a list when it is declared
    // (#3583049), so this keeps the item check the multiple carve-out gives.
    // A map keyed by name narrows its items the same way (#3583070).
    $original_item = $original instanceof ListDataDefinition || $original instanceof MapInputDefinition ? $original->getItemDefinition() : NULL;
    $refined_item = $refined instanceof ListDataDefinition || $refined instanceof MapInputDefinition ? $refined->getItemDefinition() : NULL;
    if ($original_item && $refined_item) {
      $original_item_type = $original_item->getDataType();
      $item_type = $refined_item->getDataType();
      if ($original_item_type !== 'any' && $item_type !== 'any' && $item_type !== $original_item_type && !str_starts_with($item_type, $original_item_type . ':')) {
        throw new \LogicException(sprintf(
          'Refining the %s input must not change its item data type (%s to %s): refinement may only narrow what the advertised schema accepts.',
          $name,
          $original_item_type,
          $item_type,
        ));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function validateInputs(): ConstraintViolationListInterface {
    return $this->validateInputValues($this->getExecutableValues(TRUE));
  }

  /**
   * Resolves every input to the value validation and execution use.
   *
   * The getExecutableValues() accessor validates this array and throws the
   * violations as an InputException; validateInputs() reads it through that
   * public accessor with validation skipped, so a subclass override of the
   * accessor applies to validation and execution alike. The explicit-NULL rule
   * below is why both share one resolver: it reports a required input set to
   * NULL as a violation instead of the ContextException the default would throw
   * (#3583094).
   *
   * @return array
   *   The resolved values, keyed by input name.
   */
  protected function resolveInputValues(): array {
    $values = [];
    foreach ($this->getInputDefinitions(TRUE) as $name => $definition) {
      // An input or configuration value explicitly set to NULL resolves
      // through the definition default, which throws for a required
      // definition without one. Report that state as a violation instead,
      // the way the value-less core Context guard did before #3583018.
      $explicit_null = $this->hasExplicitNull($name, $definition);
      if ($explicit_null && (self::nullIsValue($definition) || ($definition->isRequired() && $definition->getDefaultValue() === NULL))) {
        $values[$name] = NULL;
      }
      else {
        $values[$name] = $this->getExecutableValue($name, TRUE);
      }
    }
    return $values;
  }

  /**
   * {@inheritdoc}
   */
  public function validateInputValues($values): ConstraintViolationListInterface {
    $violations = new ConstraintViolationList();
    foreach ($values as $name => $value) {
      $definition = $this->getInputDefinition($name);
      // A required input without a value gets an instruction in place of the
      // typed-data detail its NotNull constraint would report. The violation
      // still carries a NotNull constraint, so a caller that branches on
      // getConstraint() can tell it from a Choice or a type failure
      // (#3583097). On a single entity input it carries the entity type
      // check's code, which Drush reads to add its advice (#3583083).
      $data_type = $definition->getDataType();
      $single_entity = $data_type === 'entity' || str_starts_with($data_type, 'entity:');
      if ($value === NULL && $definition->isRequired() && !(self::nullIsValue($definition) && $this->hasExplicitNull($name, $definition))) {
        $violations->add(new ConstraintViolation(
          new TranslatableMarkup('This input is required.'),
          '',
          [],
          NULL,
          $name,
          NULL,
          NULL,
          $single_entity ? TypedInputsInterface::NOT_AN_ENTITY_ERROR : NULL,
          new NotNull(),
        ));
        continue;
      }
      // The message is the reason alone; the input's name rides on the
      // property path (#3583085).
      $this->addItemViolations($violations, $this->validateInputValue($definition, $value), $name);
    }
    return $violations;
  }

  /**
   * {@inheritdoc}
   */
  public function validateInputValue(InputDefinitionInterface $definition, $value): ConstraintViolationListInterface {
    $violations = new ConstraintViolationList();
    // Skip validations for non-required NULL values, and for NULL on a
    // nullable input, where it is a value (#3583106).
    if ($value === NULL && (!$definition->isRequired() || self::nullIsValue($definition))) {
      return $violations;
    }
    // Typed-data validation recursively covers map properties, but not the
    // items of an ItemList, so list items must be validated here against
    // the list's item definition (#3582982).
    if ($definition instanceof ListDataDefinition && is_array($value)
      && ($list_item_definition = $definition->getItemDefinition()) instanceof InputDefinitionInterface) {
      foreach ($value as $delta => $item) {
        $this->addItemViolations($violations, $this->validateInputValue($list_item_definition, $item), $delta);
      }
      $violations->addAll($this->validateDeclaredConstraints($definition, $value));
    }
    // Maps with declared properties are validated property-by-property
    // rather than delegating to core's $context->validate(). This avoids
    // core's recursive typed-data traversal, which validates entity
    // completeness when we only need type-checks. (The declared-constraints
    // run below may instantiate absent properties a constraint names; each
    // constraint gets fresh data so nothing leaks between them.)
    // Each property recurses through validateInputValue() which already
    // handles NULL+optional, entity type-checks, lists, and nested maps.
    // (#3583004) A key the map does not declare is validated against its
    // item definition, the way a list item is (#3583070).
    elseif ($definition instanceof MapDataDefinition && is_array($value)
      && ($definition->getPropertyDefinitions() || ($definition instanceof MapInputDefinition && $definition->getItemDefinition()))) {
      foreach ($definition->getPropertyDefinitions() as $property_name => $property_definition) {
        if (!array_key_exists($property_name, $value)) {
          // Not provided — PATCH semantics: absence means "not touched".
          // Required-but-absent properties produce a violation. It carries
          // a NotNull constraint, the same as a property set to NULL, so a
          // caller reading getConstraint() gets one answer for both ways
          // of leaving a required property out (#3583132).
          if ($property_definition->isRequired()) {
            $violations->add(new ConstraintViolation(
              new TranslatableMarkup('This property is required.'),
              '',
              [],
              NULL,
              $property_name,
              NULL,
              NULL,
              NULL,
              new NotNull(),
            ));
          }
          continue;
        }
        if ($property_definition instanceof InputDefinitionInterface) {
          $this->addItemViolations($violations, $this->validateInputValue($property_definition, $value[$property_name]), $property_name);
        }
      }
      if ($definition instanceof MapInputDefinition && ($map_item_definition = $definition->getItemDefinition())) {
        foreach ($definition->getItemValues($value) as $key => $item) {
          $this->addItemViolations($violations, $this->validateInputValue($map_item_definition, $item), $key);
        }
      }
      $members_rejected = $violations->count() > 0;
      $violations->addAll($this->validateDeclaredConstraints($definition, $value, $members_rejected));
    }
    else {
      try {
        $this->resetTypedDataPrototypes($definition);
        $effective_definition = EffectiveDataDefinition::createFrom($definition);
        $typed_data = $this->getTypedDataManager()->create($effective_definition, $value);
        // The effective definition wraps a multiple definition in a list,
        // so a multivalue entity input reads as 'list' here and takes the
        // typed-data branch, as it did when core Context held the value.
        $data_type = $typed_data->getDataDefinition()->getDataType();
        // Every NULL reaches this branch, and only for a required
        // definition. A list or map carries no NotNull, so that an empty
        // one stays valid; reject its NULL here.
        if ($value === NULL && ($effective_definition instanceof ListDataDefinitionInterface || $effective_definition instanceof MapDataDefinition)) {
          $violations->addAll($this->validateListNotNull($typed_data));
        }
        elseif ($data_type === 'entity' || str_starts_with($data_type, 'entity:')) {
          // Content and config entities both satisfy an entity input: core
          // derives "entity:TYPE" for every entity type.
          if (!$typed_data->getValue() instanceof EntityInterface) {
            // The reason alone, whatever the invoker. Validation cannot tell
            // whether an invoker can supply an entity: any module may turn
            // what an invoker sent into one through an input transform. An
            // invoker that knows its own boundary adds its own advice, as
            // Drush does, matching on the violation's code (#3583083).
            $violations->add(new ConstraintViolation(
              new TranslatableMarkup('This input must be an entity.'),
              '',
              [],
              NULL,
              '',
              NULL,
              NULL,
              TypedInputsInterface::NOT_AN_ENTITY_ERROR,
            ));
          }
          else {
            // The declared-type checks - the effective definition's
            // dynamic EntityType and Bundle constraints - run together
            // with the author's constraints, read from the declared
            // definition, which reports them without the typed-data
            // defaults. The entity type's own constraints (EntityChanged,
            // for example) and field validation stay off. On a name clash
            // the type check wins, as it does in the effective
            // definition's own merge.
            $constraint_manager = $this->getTypedDataManager()->getValidationConstraintManager();
            $entity_constraints = array_intersect_key(
              $typed_data->getDataDefinition()->getConstraints(),
              array_flip(['EntityType', 'Bundle'])
            ) + $definition->getConstraints();
            $constraints = [];
            foreach ($entity_constraints as $constraint_name => $constraint_options) {
              $constraints[] = $constraint_manager->create($constraint_name, $constraint_options);
            }
            if ($constraints) {
              $violations->addAll($this->getTypedDataManager()->getValidator()->validate($typed_data, $constraints));
            }
          }
        }
        elseif ($typed_data instanceof PrimitiveInterface && ($type_violations = $this->validatePrimitiveType($typed_data, $definition))->count() > 0) {
          // A value of the wrong type is reported alone: the other
          // constraints assume the right type, and a Regex given an array
          // throws.
          $violations->addAll($type_violations);
        }
        else {
          $violations->addAll($typed_data->validate());
        }
      }
      catch (\InvalidArgumentException | UnexpectedTypeException $e) {
        // A value typed data cannot hold, such as an array for a string.
        // Anything else, such as an unknown constraint, is not the caller's
        // to fix, so it propagates (#3583090). validateInputValues() puts
        // the input's name on the property path, so only the reason goes
        // here, through a placeholder to keep it markup-safe (#3583085).
        $violations->add(new ConstraintViolation(
          new TranslatableMarkup('@message', ['@message' => $e->getMessage()]),
          '',
          [],
          NULL,
          '',
          NULL
        ));
      }
    }
    return $violations;
  }

  /**
   * Checks a primitive value against its data type alone.
   *
   * Only core's PrimitiveType constraint runs. Its own message names no type,
   * so a failure is reported as the type the input takes, in the words the
   * input schema uses for it (InputOutputDefinitionNormalizer). An array never
   * reaches it: the validator hands the value to preg_match() and
   * parse_url(), which throw on one.
   *
   * @param \Drupal\Core\TypedData\PrimitiveInterface $typed_data
   *   The typed data holding the value.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition, whose DateOnly or DateTime marker narrows a
   *   datetime to one format.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationListInterface
   *   One violation naming the expected type, core's message for a type
   *   without a wording here, or none when the type is right.
   */
  protected function validatePrimitiveType(PrimitiveInterface $typed_data, InputDefinitionInterface $definition): ConstraintViolationListInterface {
    if (!is_array($typed_data->getValue())) {
      $typed_data_manager = $this->getTypedDataManager();
      $constraint = $typed_data_manager->getValidationConstraintManager()->create('PrimitiveType', []);
      $violations = $typed_data_manager->getValidator()->validate($typed_data, $constraint);
      if ($violations->count() === 0) {
        return $violations;
      }
    }
    // Timestamp and TimeSpan are integers; Uri, Email and the ISO 8601 types
    // are strings, so the narrower interfaces are matched first. A timestamp
    // is both an integer and a datetime, and the input coercion takes a date
    // string for it as well as integer seconds.
    $constraints = $definition->getConstraints();
    $message = match (TRUE) {
      $typed_data instanceof IntegerInterface && $typed_data instanceof DateTimeInterface => new TranslatableMarkup('This input must be an RFC 3339 date-time or a Unix timestamp in seconds.'),
      $typed_data instanceof IntegerInterface => new TranslatableMarkup('This input must be an integer.'),
      $typed_data instanceof UriInterface => new TranslatableMarkup('This input must be a URI with a scheme.'),
      $typed_data instanceof DateTimeInterface && array_key_exists('DateOnly', $constraints) => new TranslatableMarkup('This input must be a date as YYYY-MM-DD.'),
      $typed_data instanceof DateTimeInterface && array_key_exists('DateTime', $constraints) => new TranslatableMarkup('This input must be an RFC 3339 date-time.'),
      $typed_data instanceof DateTimeInterface => new TranslatableMarkup('This input must be an RFC 3339 date-time, or a date alone as YYYY-MM-DD.'),
      $typed_data instanceof DurationInterface => new TranslatableMarkup('This input must be an ISO 8601 duration.'),
      $typed_data instanceof DecimalInterface => new TranslatableMarkup('This input must be a decimal number formatted as a string.'),
      $typed_data instanceof FloatInterface => new TranslatableMarkup('This input must be a number.'),
      $typed_data instanceof BooleanInterface => new TranslatableMarkup('This input must be true or false.'),
      $typed_data instanceof StringInterface => new TranslatableMarkup('This input must be a string.'),
      default => new TranslatableMarkup('This value should be of the correct primitive type.'),
    };
    return new ConstraintViolationList([
      new ConstraintViolation($message, '', [], NULL, '', $typed_data->getValue()),
    ]);
  }

  /**
   * Gets a specific configuration value by name.
   *
   * Raw accessor: reports only explicitly configured values. Unset keys
   * return NULL — use getConfiguration() for the complete snapshot with
   * definition defaults applied, or getExecutableValue() for the full
   * input > configuration > default resolution chain.
   *
   * @param string $name
   *   The name of the configuration value.
   * @param bool $return_typed_data
   *   TRUE to return the stored typed data, FALSE (default) to return the
   *   plain value.
   *
   * @return mixed
   *   The configuration value, or NULL if not set.
   */
  public function getConfigurationValue(string $name, bool $return_typed_data = FALSE): mixed {
    if (!$this->hasConfigurationValue($name)) {
      return NULL;
    }
    $stored = $this->storage[self::STORAGE_CONFIGURATION][$name];
    if ($return_typed_data) {
      return $stored;
    }
    return $stored instanceof TypedDataInterface
      ? $this->getTypedDataManager()->getCanonicalRepresentation($stored)
      : $this->resolveNullValue($this->getInputDefinition($name));
  }

  /**
   * Sets a configuration value.
   *
   * @param string $name
   *   The name of the configuration value.
   * @param mixed $value
   *   The value to set for the configuration.
   * @param bool $skip_validation
   *   Whether to skip validation for this value.
   *
   * @return $this
   *   The current instance for method chaining.
   *
   * @throws \Drupal\tool\Exception\InputException
   *   If validation fails for the provided value.
   */
  public function setConfigurationValue(string $name, mixed $value, bool $skip_validation = FALSE): static {
    // NULL on an input that takes null as a value is valid as it stands. The
    // required check could not tell it from a missing value before it is
    // stored, so it is not validated (#3583106).
    $null_is_value = $value === NULL && $this->hasInputDefinition($name)
      && self::nullIsValue($this->getInputDefinition($name));
    if (!$skip_validation && !$null_is_value) {
      // Every violation travels, with the input's name on its path, rather
      // than the first one alone.
      $violations = $this->validateInputValues([$name => $value]);
      if ($violations->count() > 0) {
        throw InputException::fromViolations($violations);
      }
    }
    if ($this->hasInputDefinition($name)) {
      // A NULL value stores the marker, the same resolution
      // setInputValue() applies: reads fall back to the definition default,
      // unless the input takes null as a value (#3583106).
      $this->storage[self::STORAGE_CONFIGURATION][$name] = $value === NULL
        ? NULL
        : $this->getTypedDataManager()->create(EffectiveDataDefinition::createFrom($this->getInputDefinition($name)), $value);
    }
    // @todo Check what to do if definition doesn't exist.
    return $this;
  }

  /**
   * Checks if a configuration value exists.
   *
   * @param string $name
   *   The name of the configuration value to check.
   *
   * @return bool
   *   TRUE if the configuration value exists, FALSE otherwise.
   */
  public function hasConfigurationValue(string $name): bool {
    return array_key_exists($name, $this->storage[self::STORAGE_CONFIGURATION] ?? []);
  }

}
