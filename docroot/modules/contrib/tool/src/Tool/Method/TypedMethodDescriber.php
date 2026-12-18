<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Attribute\ToolInput;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\Attribute\ToolProperty;
use Drupal\tool\ExecutableResult;
use Drupal\tool\TypedData\EntityInputDefinition;
use Drupal\tool\TypedData\EntityOutputDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\ListDefinitionBase;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapDefinitionBase;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;

/**
 * Describes a typed PHP method as tool inputs, outputs, and a signature.
 *
 * Used for the __invoke() of a tool plugin and for a service method behind
 * #[ToolMethod]; it knows nothing about either, only about the method.
 *
 * Precedence for each parameter, highest first:
 * 1. A complete definition passed in by the caller or given with
 *    #[ToolInput(definition: ...)].
 * 2. Individual #[ToolInput] properties such as data_type or constraints.
 * 3. The native parameter type, when it is specific.
 * 4. The docblock param type, which also wins over a bare native "array"
 *    because "string[]" says more than "array".
 *
 * Outputs follow the same idea. Without #[ToolOutput] the return value is the
 * single output "result", typed from the native return type or the return
 * tag of the docblock. One #[ToolOutput] refines that output. Several declare
 * an output map the method must return as a keyed array; each needs its own
 * type. A documented "array{title: string, year: int}" shape is such a map
 * too, with one typed output per key and nothing else to declare; there a
 * #[ToolOutput] names one of the keys and refines it.
 *
 * Docblock shapes and lists nest: "array{tags: string[], cover: array{url:
 * string}}" becomes map and list definitions with property and item
 * definitions, for inputs and outputs alike.
 *
 * A plain PHP object in a return type is described member by member, from
 * its typed public properties or its getters, as a map output. See
 * ValueObject. Value objects are not accepted as inputs: a method expects
 * the object, and nothing here knows how to construct one from an array.
 *
 * Inference is deliberately strict: a parameter whose type cannot be mapped
 * fails discovery with a message naming the method, rather than exposing an
 * input a caller cannot fill correctly. An entity-typed input without a
 * #[ToolEntityInput] fails the same way, so no entity ever reaches a method
 * without an access operation to check.
 *
 * @internal
 *   Discovery machinery behind #[ToolMethod] and typed __invoke().
 */
final class TypedMethodDescriber {


  /**
   * Typed data types for PHP scalar and pseudo types.
   */
  private const SCALAR_TYPES = [
    'int' => 'integer',
    'integer' => 'integer',
    'float' => 'float',
    'double' => 'float',
    'string' => 'string',
    'bool' => 'boolean',
    'boolean' => 'boolean',
    'mixed' => 'any',
  ];

  /**
   * Declared constraints that describe a list itself rather than its items.
   *
   * NotBlank means "not empty" and Count bounds the number of items. Every
   * other constraint, such as Choice or Length, checks one value at a time.
   */
  private const LIST_CONSTRAINTS = [
    'Count' => TRUE,
    'NotBlank' => TRUE,
  ];

  /**
   * Native parameter types that can receive a list input.
   */
  private const LIST_PARAMETER_TYPES = ['array', 'iterable', 'mixed'];

  /**
   * Constructs a TypedMethodDescriber.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager, used to map entity classes to entity types.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager, used to describe inputs and outputs that
   *   carry a config object's values.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $entityTypeBundleInfo
   *   The bundle info, used to map bundle classes to their bundles.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TypedConfigManagerInterface $typedConfigManager,
    private readonly EntityTypeBundleInfoInterface $entityTypeBundleInfo,
  ) {}

  /**
   * Builds the definition exposed by the public value object describer.
   *
   * @param class-string $class
   *   The value object class or interface.
   * @param array<int|string, mixed> $members
   *   The member selection.
   *
   * @return \Drupal\tool\TypedData\OutputDefinitionInterface
   *   The object's output definition.
   *
   * @throws \InvalidArgumentException
   *   When the class or selection cannot be described.
   *
   * @see \Drupal\tool\Tool\Method\ValueObjectDescriber::describe()
   */
  public function describeValueObject(string $class, array $members = []): OutputDefinitionInterface {
    $class = ltrim($class, '\\');
    if (ValueObject::isOpaque($class)) {
      throw new \InvalidArgumentException(sprintf('%s is not a value object class or interface that can be described.', $class));
    }
    try {
      self::rejectNestedOmitWhenNull($members, FALSE, $class, '');
      $label = self::humanize((new \ReflectionClass($class))->getShortName());
      $definition = $this->valueObjectOutput($class, $label, '', TRUE, FALSE, [], $members, '', $class);
    }
    catch (InvalidPluginDefinitionException | \InvalidArgumentException $e) {
      throw new \InvalidArgumentException(sprintf('Cannot describe value object %s: %s', $class, $e->getMessage()), 0, $e);
    }
    if ($definition === NULL) {
      throw new \InvalidArgumentException(sprintf('%s has no member marked #[ToolProperty]. Mark the members to describe or select them explicitly.', $class));
    }
    return $definition;
  }

  /**
   * Describes a typed method as tool inputs, outputs, and a signature.
   *
   * The shared core of both discovery paths: a service method behind
   * #[ToolMethod], and the __invoke() of a tool plugin class.
   * Explicit definitions, from a #[Tool] attribute's input_definitions and
   * output_definitions, are kept as written; everything else is inferred
   * from the signature.
   *
   * @param \ReflectionMethod $method
   *   The method.
   * @param string $tool_id
   *   The tool ID, for error messages.
   * @param array<string, \Drupal\tool\TypedData\InputDefinitionInterface> $explicit_inputs
   *   Input definitions keyed by parameter name that replace inference.
   * @param array<string, \Drupal\tool\TypedData\OutputDefinitionInterface> $explicit_outputs
   *   Output definitions keyed by name that are declared as written.
   * @param \ReflectionAttribute[] $output_attributes
   *   The #[ToolOutput] attributes on the method or its class.
   *
   * @return array{inputs: array<string, \Drupal\tool\TypedData\InputDefinitionInterface>, outputs: array<string, \Drupal\tool\TypedData\OutputDefinitionInterface>, signature: \Drupal\tool\Tool\Method\MethodSignature}
   *   The definitions and the signature.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   When the method cannot be described.
   */
  public function describe(\ReflectionMethod $method, string $tool_id, array $explicit_inputs, array $explicit_outputs, array $output_attributes): array {
    $class = $method->getDeclaringClass()->getName();
    $where = sprintf('%s::%s()', $class, $method->getName());
    $doc = MethodDocBlock::fromMethod($method);

    // PHP only checks an attribute's target when it is instantiated, so a
    // #[ToolInput] on the method itself would sit there unread.
    $misplaced = $method->getAttributes(ToolInput::class, \ReflectionAttribute::IS_INSTANCEOF);
    if ($misplaced === [] && $method->getName() === '__invoke') {
      $misplaced = $method->getDeclaringClass()->getAttributes(ToolInput::class, \ReflectionAttribute::IS_INSTANCEOF);
    }
    if ($misplaced !== []) {
      throw new InvalidPluginDefinitionException($tool_id, sprintf('#[%s] on %s describes no parameter. Put it on the parameter it refines.', (new \ReflectionClass($misplaced[0]->getName()))->getShortName(), $where));
    }

    $parameter_names = array_map(static fn(\ReflectionParameter $parameter): string => $parameter->getName(), $method->getParameters());
    foreach (array_keys($explicit_inputs) as $name) {
      if (!in_array($name, $parameter_names, TRUE)) {
        throw new InvalidPluginDefinitionException($tool_id, sprintf('%s::%s() declares an input "%s" that is not one of its parameters.', $class, $method->getName(), $name));
      }
    }

    $inputs = [];
    $entity_access = [];
    $converters = [];
    foreach ($method->getParameters() as $parameter) {
      $name = $parameter->getName();
      $input_attributes = $parameter->getAttributes(ToolInput::class, \ReflectionAttribute::IS_INSTANCEOF);
      $input = $input_attributes ? $input_attributes[0]->newInstance() : new ToolInput();
      $explicit = $explicit_inputs[$name] ?? $input->definition;
      if ($explicit !== NULL) {
        if (!$explicit instanceof InputDefinitionInterface) {
          throw new InvalidPluginDefinitionException($tool_id, sprintf('The explicit definition for parameter $%s of %s::%s() must implement InputDefinitionInterface.', $name, $class, $method->getName()));
        }
        $inputs[$name] = $explicit;
      }
      elseif ($input->config !== NULL) {
        $native = $parameter->getType();
        if (!$native instanceof \ReflectionNamedType || $native->getName() !== 'array') {
          throw new InvalidPluginDefinitionException($tool_id, sprintf('Parameter $%s of %s::%s() carries a config name and must be typed array, so the method receives the config values.', $name, $class, $method->getName()));
        }
        $inputs[$name] = $this->configDefinition($input->config, $input->label, $input->description, !$parameter->isOptional(), sprintf('parameter $%s of %s::%s()', $name, $class, $method->getName()), $tool_id);
      }
      else {
        $inputs[$name] = $this->buildInput($parameter, $input, $doc, $tool_id, $converters);
      }
      // A data_type or a complete definition replaces what is advertised, not
      // the object the method expects.
      if (!isset($converters[$name]) && ($converter = $this->parameterConverter($parameter, $doc)) !== NULL) {
        $converters[$name] = $converter;
      }
      if ($explicit === NULL && $input->example !== NULL) {
        self::exampleTarget($inputs[$name])->setExamples([$input->example]);
      }

      $takes_entity = $this->isEntityDefinition($inputs[$name]);
      if ($takes_entity && !$input instanceof ToolEntityInput) {
        throw new InvalidPluginDefinitionException($tool_id, sprintf('Parameter $%s of %s::%s() takes an entity and must carry #[ToolEntityInput(op: ...)] naming the access operation to check.', $name, $class, $method->getName()));
      }
      if (!$takes_entity && $input instanceof ToolEntityInput) {
        throw new InvalidPluginDefinitionException($tool_id, sprintf('Parameter $%s of %s::%s() carries #[ToolEntityInput] but its input type "%s" is not an entity.', $name, $class, $method->getName(), $inputs[$name]->getDataType()));
      }
      if ($input instanceof ToolEntityInput) {
        $entity_access[$name] = $input->op;
      }
      if ($this->holdsEntityInMap($inputs[$name])) {
        throw new InvalidPluginDefinitionException($tool_id, sprintf('Parameter $%s of %s::%s() holds an entity inside a map or array shape, where no access operation can be checked. Take the entity as its own parameter with #[ToolEntityInput(op: ...)].', $name, $class, $method->getName()));
      }
    }

    $attributes = array_map(static fn(\ReflectionAttribute $found): ToolOutput => $found->newInstance(), $output_attributes);
    foreach ($explicit_outputs as $name => $explicit_output) {
      $attributes[] = new ToolOutput($name, definition: $explicit_output);
    }
    $outputs = $this->buildOutputs($method, $attributes, $doc, $tool_id);
    foreach ($attributes as $attribute) {
      if ($attribute->definition === NULL && $attribute->example !== NULL && isset($outputs[$attribute->name])) {
        self::exampleTarget($outputs[$attribute->name])->setExamples([$attribute->example]);
      }
    }
    $returns_result = $this->returnsResult($method);
    $returns_output_map = !$returns_result && (count($attributes) > 1 || $this->returnShape($method, $doc, $where, $tool_id) !== NULL);
    $output_name = $returns_result || $returns_output_map || $outputs === [] ? NULL : array_key_first($outputs);
    $output_members = [];
    $omitted_when_null = [];
    foreach ($attributes as $attribute) {
      if ($attribute->members !== []) {
        $overrides = $this->memberOverrides($attribute->members, $where, $tool_id);
        self::rejectNestedOmitWhenNull($attribute->members, FALSE, $where, $tool_id);
        $output_members[$attribute->name] = self::selection($attribute->members);
        $omitted = array_keys(array_filter($overrides, static fn(?ToolProperty $override): bool => $override?->omit_when_null ?? FALSE));
        if ($omitted !== []) {
          $omitted_when_null[$attribute->name] = $omitted;
        }
      }
    }

    return [
      'inputs' => $inputs,
      'outputs' => $outputs,
      'signature' => new MethodSignature($parameter_names, $converters, $output_name, $returns_output_map, $entity_access, $output_members, $omitted_when_null, self::nullableWithoutDefault($method), self::scalarTypes($method), $returns_result && $this->resultDocType($doc, $where, $tool_id) !== NULL),
    ];
  }

  /**
   * The native scalar type of each parameter that has one.
   *
   * @return array<string, 'int'|'float'|'string'|'bool'>
   *   Scalar type names keyed by parameter name.
   */
  private static function scalarTypes(\ReflectionMethod $method): array {
    $types = [];
    foreach ($method->getParameters() as $parameter) {
      $type = $parameter->getType();
      if ($type instanceof \ReflectionNamedType && in_array($type->getName(), ['int', 'float', 'string', 'bool'], TRUE)) {
        $types[$parameter->getName()] = $type->getName();
      }
    }
    return $types;
  }

  /**
   * Names the parameters that accept NULL but have no default value.
   *
   * @return string[]
   *   The parameter names.
   */
  private static function nullableWithoutDefault(\ReflectionMethod $method): array {
    $names = [];
    foreach ($method->getParameters() as $parameter) {
      if (!$parameter->isOptional() && $parameter->allowsNull()) {
        $names[] = $parameter->getName();
      }
    }
    return $names;
  }

  /**
   * The enum or DateTime class a parameter's values convert into, if any.
   *
   * Read from the native type, or from the documented item type of a list.
   */
  private function parameterConverter(\ReflectionParameter $parameter, MethodDocBlock $doc): ?string {
    $native = $parameter->getType();
    if ($native instanceof \ReflectionNamedType && !$native->isBuiltin()) {
      return self::converterFor($native->getName());
    }
    $doc_type = $doc->paramTypes[$parameter->getName()] ?? NULL;
    if ($doc_type === NULL) {
      return NULL;
    }
    try {
      $parsed = DocType::parse($doc_type);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
    if ($parsed->kind === DocType::LIST && $parsed->item?->kind === DocType::NAMED && !$parsed->item->isBuiltin()) {
      return self::converterFor($parsed->item->name);
    }
    return NULL;
  }

  /**
   * The class to convert a scalar into for an enum or DateTime type.
   *
   * @return class-string|null
   *   The class, or NULL when the type needs no conversion.
   */
  private static function converterFor(string $class): ?string {
    if (is_a($class, \UnitEnum::class, TRUE)) {
      return $class;
    }
    if (is_a($class, \DateTimeInterface::class, TRUE)) {
      return $class === \DateTimeInterface::class ? \DateTimeImmutable::class : $class;
    }
    return NULL;
  }

  /**
   * Fails discovery for an enum or DateTime that would reach the method raw.
   *
   * Only a parameter, or the items of a list parameter, are converted. Inside
   * an array shape or a nested list the method would get the scalar.
   */
  private static function rejectNestedConverter(array $resolved, ?string $convertible_name, string $where, string $tool_id): void {
    if ($resolved['converter'] !== NULL && $convertible_name === NULL) {
      throw new InvalidPluginDefinitionException($tool_id, sprintf('The %s type of %s sits inside an array shape or a nested list, where it reaches the method as a plain value, not as %s. Take it as its own parameter, or as a list parameter.', $resolved['data_type'], $where, $resolved['converter']));
    }
  }

  /**
   * Builds the input definition for one parameter.
   *
   * @param \ReflectionParameter $parameter
   *   The parameter.
   * @param \Drupal\tool\Attribute\ToolInput $input
   *   The parameter's attribute, or an empty one.
   * @param \Drupal\tool\Tool\Method\MethodDocBlock $doc
   *   The method docblock.
   * @param string $tool_id
   *   The tool ID, for error messages.
   * @param array<string, class-string> $converters
   *   Collects converter classes for enum and DateTime parameters.
   */
  private function buildInput(\ReflectionParameter $parameter, ToolInput $input, MethodDocBlock $doc, string $tool_id, array &$converters): InputDefinitionInterface {
    $definition = $this->describeInput($parameter, $input, $doc, $tool_id, $converters);
    // A nullable parameter with a non-NULL default tells "not given" (the
    // default) from an explicit NULL, so its input is nullable: leaving it
    // out gives the default, and sending null gives NULL (#3583106). Only a
    // native type says so; an untyped parameter also allows NULL in PHP, but
    // its docblock type may not.
    if (($parameter->getType()?->allowsNull() ?? FALSE) && $parameter->isDefaultValueAvailable()
      && is_scalar($parameter->getDefaultValue())) {
      $definition->setNullable();
    }
    return $definition;
  }

  /**
   * Describes one parameter as an input definition.
   *
   * @param \ReflectionParameter $parameter
   *   The parameter.
   * @param \Drupal\tool\Attribute\ToolInput $input
   *   The parameter's attribute, or an empty one.
   * @param \Drupal\tool\Tool\Method\MethodDocBlock $doc
   *   The method docblock.
   * @param string $tool_id
   *   The tool ID, for error messages.
   * @param array<string, class-string> $converters
   *   Collects converter classes for enum and DateTime parameters.
   */
  private function describeInput(\ReflectionParameter $parameter, ToolInput $input, MethodDocBlock $doc, string $tool_id, array &$converters): InputDefinitionInterface {
    $name = $parameter->getName();
    $where = sprintf('parameter $%s of %s::%s()', $name, $parameter->getDeclaringClass()?->getName() ?? '', $parameter->getDeclaringFunction()->getName());

    if ($parameter->isVariadic()) {
      throw new InvalidPluginDefinitionException($tool_id, "Variadic $where cannot be a tool input.");
    }
    $native = $parameter->getType();
    if ($input->multiple && $native instanceof \ReflectionNamedType && !in_array($native->getName(), self::LIST_PARAMETER_TYPES, TRUE)) {
      throw new InvalidPluginDefinitionException($tool_id, "#[ToolInput(multiple: TRUE)] on $where makes it a list, but the parameter is typed {$native->getName()}. Type it array.");
    }

    $label = $input->label ?? self::humanize($name);
    $description = $input->description ?? ($doc->paramDescriptions[$name] ?? '');
    $required = !$parameter->isOptional() && !$parameter->allowsNull();
    $default = NULL;
    if ($parameter->isDefaultValueAvailable() && is_scalar($parameter->getDefaultValue())) {
      $default = $parameter->getDefaultValue();
    }
    $constraints = ($input->constraints ?? []) + self::mediaTypeConstraint($input->media_type);
    // An untyped parameter with a non-NULL default is not nullable, so an
    // explicit NULL from a caller resolves to the default and the method can
    // never receive it. Advertising null there would promise a value the
    // method cannot get.
    if ($default !== NULL && $parameter->getType() === NULL) {
      $constraints += ['NotNull' => []];
    }

    if ($input->data_type !== NULL) {
      if ($input->multiple) {
        $definition = $this->inputDefinition($input->data_type, $label, $description, $required, TRUE, $default, array_diff_key($constraints, self::LIST_CONSTRAINTS));
        return self::addListConstraints($definition, $input->constraints ?? []);
      }
      return $this->inputDefinition($input->data_type, $label, $description, $required, FALSE, $default, $constraints);
    }

    if ($native !== NULL && !$native instanceof \ReflectionNamedType) {
      throw new InvalidPluginDefinitionException($tool_id, "Union or intersection typed $where cannot be inferred. Add a #[ToolInput(data_type: ...)] attribute.");
    }
    $doc_type = $doc->paramTypes[$name] ?? NULL;

    if ($native instanceof \ReflectionNamedType && $native->getName() !== 'array') {
      $resolved = $this->resolveTypeName($native->getName(), $native->isBuiltin(), $where, $tool_id);
      if ($resolved['converter'] !== NULL) {
        $converters[$name] = $resolved['converter'];
      }
      $required = !$parameter->isOptional() && !$native->allowsNull();
      return $this->inputDefinition($resolved['data_type'], $label, $description, $required, $input->multiple ?? FALSE, $default, $constraints + $resolved['constraints']);
    }
    if ($doc_type === NULL) {
      if ($native === NULL) {
        throw new InvalidPluginDefinitionException($tool_id, "Untyped $where has no @param type. Add a type or a #[ToolInput(data_type: ...)] attribute.");
      }
      throw new InvalidPluginDefinitionException($tool_id, "The type array of $where cannot be inferred. Document it as \"string[]\" or an array shape, or add a #[ToolInput(data_type: ...)] attribute.");
    }

    if (strtolower(trim($doc_type, '?')) === 'array') {
      // A bare "array" says nothing about the shape. An explicit
      // "array<string, mixed>" is accepted as a map with unknown keys.
      throw new InvalidPluginDefinitionException($tool_id, "The type array of $where cannot be inferred. Document it as \"string[]\" or an array shape, or add a #[ToolInput(data_type: ...)] attribute.");
    }
    $parsed = $this->parseDocType($doc_type, $where, $tool_id);
    $required = !$parameter->isOptional() && !$parsed->nullable && !($native?->allowsNull() ?? FALSE);
    if ($parsed->kind !== DocType::LIST) {
      $definition = $this->inputFromDocType($parsed, $label, $description, $required, $default, $constraints, $where, $tool_id, $converters, $name);
      return self::withMultiple($definition, $input->multiple);
    }
    // NotBlank and Count describe the list, so NotBlank means "not empty".
    // Every other declared constraint, such as Choice, checks each item,
    // along with the media type and what the item type implies.
    $declared = $input->constraints ?? [];
    $item_constraints = self::mediaTypeConstraint($input->media_type) + array_diff_key($declared, self::LIST_CONSTRAINTS);
    $definition = $this->inputFromDocType($parsed, $label, $description, $required, $default, $item_constraints, $where, $tool_id, $converters, $name);
    return self::withMultiple(self::addListConstraints($definition, $declared), $input->multiple);
  }

  /**
   * Puts the declared NotBlank and Count constraints on a list itself.
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $list
   *   The list definition.
   * @param array<string, mixed> $declared
   *   The constraints the attribute declares.
   */
  private static function addListConstraints(InputDefinitionInterface $list, array $declared): InputDefinitionInterface {
    assert($list instanceof DataDefinition);
    foreach (array_intersect_key($declared, self::LIST_CONSTRAINTS) as $constraint => $options) {
      $list->addConstraint($constraint, $options);
    }
    return $list;
  }

  /**
   * Creates an input definition, choosing the entity flavor when needed.
   *
   * The bare "entity" type accepts any entity and must not be prefixed the
   * way EntityInputDefinition does, so it stays a plain definition.
   */
  private function inputDefinition(string $data_type, TranslatableMarkup|string $label, TranslatableMarkup|string $description, bool $required, bool $multiple, mixed $default, array $constraints): InputDefinitionInterface {
    $definition = str_starts_with($data_type, 'entity:')
      ? new EntityInputDefinition($data_type, $label, $description, $required, NULL, $constraints)
      : new InputDefinition($data_type, $label, $description, $required, $default, $constraints);
    return self::withMultiple($definition, $multiple);
  }

  /**
   * Parses a docblock type, rethrowing parse errors as definition errors.
   */
  private function parseDocType(string $doc_type, string $where, string $tool_id): DocType {
    try {
      return DocType::parse($doc_type);
    }
    catch (\InvalidArgumentException $e) {
      throw new InvalidPluginDefinitionException($tool_id, sprintf('The documented type of %s cannot be inferred: %s', $where, $e->getMessage()), 0, $e);
    }
  }

  /**
   * Turns a parsed docblock type into an input definition, recursively.
   *
   * @param \Drupal\tool\Tool\Method\DocType $type
   *   The parsed type.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $label
   *   The label for the definition.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $description
   *   The description for the definition.
   * @param bool $required
   *   Whether the value is required.
   * @param mixed $default
   *   The default value, for scalars only.
   * @param array $constraints
   *   Constraints from the attribute, merged over inferred ones.
   * @param string $where
   *   Where the type was found, for error messages.
   * @param string $tool_id
   *   The tool ID, for error messages.
   * @param array<string, class-string> $converters
   *   Collects converter classes; only a top-level enum or DateTime, or a
   *   top-level list of them, can be converted, so a nested one fails
   *   discovery rather than reaching the method as a scalar.
   * @param string|null $convertible_name
   *   The parameter name to record a converter under, or NULL when nested.
   */
  private function inputFromDocType(DocType $type, TranslatableMarkup|string $label, TranslatableMarkup|string $description, bool $required, mixed $default, array $constraints, string $where, string $tool_id, array &$converters, ?string $convertible_name): InputDefinitionInterface {
    switch ($type->kind) {
      case DocType::SHAPE:
        $properties = [];
        foreach ($type->properties as $key => $property) {
          // A shape key has no description of its own, so the schema
          // advertises it with its label as the title and no description.
          $properties[$key] = $this->inputFromDocType($property['type'], self::humanize($key), '', !$property['optional'] && !$property['type']->nullable, NULL, [], $where, $tool_id, $converters, NULL);
          // A key whose type is nullable takes null as a value, so a null
          // sent for it reaches the method instead of reading as left out
          // (#3583106).
          if ($property['type']->nullable) {
            $properties[$key]->setNullable();
          }
        }
        return new MapInputDefinition($label, $description, $required, NULL, $constraints, $properties);

      case DocType::MAP:
        return new MapInputDefinition($label, $description, $required, NULL, $constraints);

      case DocType::LIST:
        assert($type->item !== NULL);
        $item = $type->item;
        // A list of scalars, entities, or shapes is a list of that single
        // definition, carrying its constraints on the item. Anything deeper
        // is a list definition whose item is described on its own.
        if ($item->kind === DocType::NAMED) {
          $resolved = $this->resolveTypeName($item->name, $this->isBuiltinName($item, $where, $tool_id), $where, $tool_id);
          self::rejectNestedConverter($resolved, $convertible_name, $where, $tool_id);
          if ($resolved['converter'] !== NULL && $convertible_name !== NULL) {
            $converters[$convertible_name] = $resolved['converter'];
          }
          return $this->inputDefinition($resolved['data_type'], $label, $description, $required, TRUE, NULL, $constraints + $resolved['constraints']);
        }
        if ($item->kind === DocType::SHAPE || $item->kind === DocType::MAP) {
          $definition = $this->inputFromDocType($item, $label, $description, $required, NULL, $constraints, $where, $tool_id, $converters, NULL);
          assert($definition instanceof MapInputDefinition);
          return self::withMultiple($definition, TRUE);
        }
        // The constraints check the innermost items, so they travel down.
        $item_definition = $this->inputFromDocType($item, new TranslatableMarkup('Item'), '', TRUE, NULL, $constraints, $where, $tool_id, $converters, NULL);
        return new ListInputDefinition($label, $description, $required, item_definition: $item_definition);

      default:
        $resolved = $this->resolveTypeName($type->name, $this->isBuiltinName($type, $where, $tool_id), $where, $tool_id);
        self::rejectNestedConverter($resolved, $convertible_name, $where, $tool_id);
        if ($resolved['converter'] !== NULL && $convertible_name !== NULL) {
          $converters[$convertible_name] = $resolved['converter'];
        }
        return $this->inputDefinition($resolved['data_type'], $label, $description, $required, FALSE, $default, $constraints + $resolved['constraints']);
    }
  }

  /**
   * Whether a named docblock type is a PHP builtin rather than a class.
   *
   * Docblock names are not resolved against the file's use statements, so a
   * short class name would otherwise be read as an unknown type.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   When the name is neither a PHP type nor a class that can be loaded.
   */
  private function isBuiltinName(DocType $type, string $where, string $tool_id): bool {
    if ($type->isBuiltin()) {
      return TRUE;
    }
    if (class_exists($type->name) || interface_exists($type->name) || enum_exists($type->name)) {
      return FALSE;
    }
    throw new InvalidPluginDefinitionException($tool_id, sprintf('The documented type %s of %s is not a class that can be loaded. Write classes in docblocks fully qualified, such as \\Drupal\\node\\NodeInterface.', $type->name, $where));
  }

  /**
   * Resolves a single scalar, enum, DateTime, or entity type name.
   *
   * @return array{data_type: string, constraints: array, converter: class-string|null}
   *   The data type, its constraints, and the class to convert the input
   *   value into, if any.
   */
  private function resolveTypeName(string $name, bool $builtin, string $where, string $tool_id): array {
    if (isset(self::SCALAR_TYPES[$name])) {
      return ['data_type' => self::SCALAR_TYPES[$name], 'constraints' => [], 'converter' => NULL];
    }
    if ($builtin) {
      throw new InvalidPluginDefinitionException($tool_id, "The type $name of $where cannot be inferred. Add a #[ToolInput(data_type: ...)] attribute.");
    }
    if (is_a($name, EntityInterface::class, TRUE)) {
      return $this->entityType($name, $where, $tool_id) + ['converter' => NULL];
    }
    $scalar = self::scalarForClass($name);
    if ($scalar === NULL) {
      throw new InvalidPluginDefinitionException($tool_id, "The type $name of $where cannot be inferred. Add a #[ToolInput(data_type: ...)] attribute.");
    }
    return $scalar + ['converter' => $name === \DateTimeInterface::class ? \DateTimeImmutable::class : $name];
  }

  /**
   * The scalar type an enum or DateTime class travels as, in or out.
   *
   * A backed enum travels as its backing type limited to the case values, a
   * unit enum as a string limited to the case names, and a DateTime as an
   * RFC 3339 string.
   *
   * @return array{data_type: string, constraints: array}|null
   *   The data type and its constraints, or NULL for any other class.
   */
  private static function scalarForClass(string $class): ?array {
    if (is_a($class, \BackedEnum::class, TRUE)) {
      $backing = (string) (new \ReflectionEnum($class))->getBackingType();
      return [
        'data_type' => $backing === 'int' ? 'integer' : 'string',
        'constraints' => ['Choice' => ['choices' => array_map(static fn(\BackedEnum $case): int|string => $case->value, $class::cases())]],
      ];
    }
    if (is_a($class, \UnitEnum::class, TRUE)) {
      return [
        'data_type' => 'string',
        'constraints' => ['Choice' => ['choices' => array_map(static fn(\UnitEnum $case): string => $case->name, $class::cases())]],
      ];
    }
    if (is_a($class, \DateTimeInterface::class, TRUE)) {
      return ['data_type' => 'datetime_iso8601', 'constraints' => ['DateTime' => []]];
    }
    return NULL;
  }

  /**
   * Builds outputs that are fully declared by their #[ToolOutput] attributes.
   *
   * @param \Drupal\tool\Attribute\ToolOutput[] $attributes
   *   The #[ToolOutput] attributes on the method.
   * @param string $where
   *   The method, for error messages.
   * @param string $tool_id
   *   The tool ID, for error messages.
   * @param string $why
   *   Why the return type cannot describe the outputs, for error messages.
   *
   * @return array<string, \Drupal\tool\TypedData\OutputDefinitionInterface>
   *   The output definitions keyed by name.
   */
  private function declaredOutputs(array $attributes, string $where, string $tool_id, string $why): array {
    $outputs = [];
    foreach ($attributes as $attribute) {
      if (isset($outputs[$attribute->name])) {
        throw new InvalidPluginDefinitionException($tool_id, "$where declares the output \"{$attribute->name}\" twice.");
      }
      if ($attribute->config !== NULL) {
        $this->rejectMembers($attribute, $where, $tool_id, 'the output is described from a config schema');
        $outputs[$attribute->name] = $this->configOutput($attribute, $where, $tool_id);
        continue;
      }
      if ($attribute->definition === NULL && $attribute->data_type === NULL) {
        throw new InvalidPluginDefinitionException($tool_id, "The output \"{$attribute->name}\" of $where needs a data_type or a definition: $why.");
      }
      $this->rejectMembers($attribute, $where, $tool_id, $attribute->definition === NULL ? 'a data_type replaces the inferred type' : 'a complete definition replaces inference');
      $outputs[$attribute->name] = $attribute->definition ?? $this->outputDefinition(
        $attribute->data_type,
        $attribute->label ?? self::humanize($attribute->name),
        $attribute->description ?? '',
        TRUE,
        $attribute->multiple ?? FALSE,
      );
    }
    return $outputs;
  }

  /**
   * Whether the method returns the object it was called on, for chaining.
   *
   * A fluent return tells the caller nothing, so it publishes no output.
   */
  private static function returnsItself(\ReflectionMethod $method): bool {
    $native = $method->getReturnType();
    return $native instanceof \ReflectionNamedType
      && in_array($native->getName(), ['static', 'self', $method->getDeclaringClass()->getName()], TRUE);
  }

  /**
   * Rejects a return type that names no single class to describe.
   *
   * "object", a union, or an intersection that includes a class would
   * publish whatever the value encodes to under an "any" schema, which is
   * what an unmarked class is rejected for.
   */
  private static function rejectAmbiguousObjectReturn(\ReflectionMethod $method, string $where, string $tool_id): void {
    $native = $method->getReturnType();
    $names_an_object = match (TRUE) {
      $native instanceof \ReflectionNamedType => $native->getName() === 'object',
      $native instanceof \ReflectionUnionType, $native instanceof \ReflectionIntersectionType => array_filter(
        $native->getTypes(),
        static fn(\ReflectionType $type): bool => !$type instanceof \ReflectionNamedType || !$type->isBuiltin() || $type->getName() === 'object',
      ) !== [],
      default => FALSE,
    };
    if ($names_an_object) {
      throw new InvalidPluginDefinitionException($tool_id, sprintf('%s returns %s, which does not name one class to describe. Declare #[ToolOutput(data_type: ...)] or a complete definition, or return a single class.', $where, $native));
    }
  }

  /**
   * Whether the method returns an ExecutableResult to be used as is.
   */
  private function returnsResult(\ReflectionMethod $method): bool {
    $native = $method->getReturnType();
    return $native instanceof \ReflectionNamedType && $native->getName() === ExecutableResult::class;
  }

  /**
   * The T of "@return ExecutableResult<T>", or NULL when not documented.
   *
   * The native return type already pins the class, so the name before "<" is
   * not checked, and an import alias reads like the fully qualified name.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   When a space before "<" left the type argument in the description, or
   *   the type argument cannot be read, as with a missing ">".
   */
  private function resultDocType(MethodDocBlock $doc, string $where, string $tool_id): ?DocType {
    if ($doc->returnType === NULL) {
      return NULL;
    }
    if (str_starts_with($doc->returnDescription, '<')) {
      throw new InvalidPluginDefinitionException($tool_id, "The @return of $where has a space before its type argument. Write it as \"ExecutableResult<...>\".");
    }
    if (!preg_match('/^[^<\\s]+<(.+)>$/s', trim($doc->returnType), $matches)) {
      if (str_contains($doc->returnType, '<')) {
        throw new InvalidPluginDefinitionException($tool_id, "The @return of $where has a type argument that cannot be read. Write it as \"ExecutableResult<...>\".");
      }
      return NULL;
    }
    return $this->parseDocType($matches[1], "the outputs of $where", $tool_id);
  }

  /**
   * Builds the output definitions from the attributes and the return type.
   *
   * @param \ReflectionMethod $method
   *   The method.
   * @param \Drupal\tool\Attribute\ToolOutput[] $attributes
   *   The #[ToolOutput] attributes on the method, possibly none.
   * @param \Drupal\tool\Tool\Method\MethodDocBlock $doc
   *   The method docblock.
   * @param string $tool_id
   *   The tool ID, for error messages.
   *
   * @return array<string, \Drupal\tool\TypedData\OutputDefinitionInterface>
   *   The output definitions keyed by name. Empty for a void method.
   */
  private function buildOutputs(\ReflectionMethod $method, array $attributes, MethodDocBlock $doc, string $tool_id): array {
    $where = sprintf('%s::%s()', $method->getDeclaringClass()->getName(), $method->getName());

    if ($this->returnsResult($method)) {
      $published = $this->resultDocType($doc, $where, $tool_id);
      if ($published === NULL) {
        return $this->declaredOutputs($attributes, $where, $tool_id, 'it returns an ExecutableResult, so nothing can be inferred from the return type. Document what it publishes as "@return \\Drupal\\tool\\ExecutableResult<array{name: type}>"');
      }
      if ($published->kind === DocType::SHAPE) {
        return $this->outputsFromShape($published, $attributes, $where, $tool_id);
      }
      if (count($attributes) > 1) {
        throw new InvalidPluginDefinitionException($tool_id, "$where declares several outputs, so the type argument of its @return ExecutableResult must be an array shape with one key per output.");
      }
      $attribute = $attributes[0] ?? new ToolOutput();
      $label = $attribute->label ?? self::humanize($attribute->name);
      $description = $attribute->description ?? $doc->returnDescription;
      return [$attribute->name => $this->refinedOutput($attribute, $published, $label, $description, !$published->nullable, $where, $tool_id)];
    }

    $shape = $this->returnShape($method, $doc, $where, $tool_id);
    if ($shape !== NULL) {
      return $this->outputsFromShape($shape, $attributes, $where, $tool_id);
    }

    if (count($attributes) > 1) {
      return $this->declaredOutputs($attributes, $where, $tool_id, 'with several outputs nothing can be inferred from the return type');
    }

    $attribute = $attributes[0] ?? new ToolOutput();
    if ($attribute->definition !== NULL) {
      $this->rejectMembers($attribute, $where, $tool_id, 'a complete definition replaces inference');
      return [$attribute->name => $attribute->definition];
    }
    if ($attribute->config !== NULL) {
      $this->rejectMembers($attribute, $where, $tool_id, 'the output is described from a config schema');
      return [$attribute->name => $this->configOutput($attribute, $where, $tool_id)];
    }

    if ($attribute->data_type === NULL && self::returnsItself($method)) {
      if ($attributes !== []) {
        throw new InvalidPluginDefinitionException($tool_id, "$where carries #[ToolOutput] but returns the object it was called on, which has nothing to publish. Remove the attribute or declare a data_type.");
      }
      return [];
    }

    $label = $attribute->label ?? self::humanize($attribute->name);
    $description = $attribute->description ?? $doc->returnDescription;

    if ($attribute->data_type === NULL) {
      $parsed = $this->returnDocType($method, $doc, $where, $tool_id);
      if ($parsed !== NULL) {
        if ($parsed->kind === DocType::NAMED && in_array($parsed->name, ['void', 'never'], TRUE)) {
          return [];
        }
        // A nullable return is always sent and holds null when there is no
        // value: present, and nullable (#3583043).
        $nullable = $parsed->nullable || ($method->getReturnType()?->allowsNull() ?? FALSE);
        return [$attribute->name => self::nullable($this->refinedOutput($attribute, $parsed, $label, $description, TRUE, $where, $tool_id), $nullable)];
      }
    }

    $native = $method->getReturnType();
    if ($attribute->data_type === NULL && $native instanceof \ReflectionNamedType && !$native->isBuiltin()) {
      $value_object = $this->valueObjectOutput($native->getName(), $label, $description, TRUE, $attribute->multiple ?? FALSE, [], $attribute->members, $tool_id, $where);
      if ($value_object !== NULL) {
        return [$attribute->name => self::nullable($value_object, $native->allowsNull())];
      }
    }

    if ($attribute->data_type === NULL) {
      self::rejectAmbiguousObjectReturn($method, $where, $tool_id);
    }
    $inferred = $this->inferReturn($method);
    if ($inferred === NULL && $attribute->data_type === NULL) {
      if ($attributes !== []) {
        throw new InvalidPluginDefinitionException($tool_id, "$where carries #[ToolOutput] but returns nothing. Add a return type or a data_type.");
      }
      return [];
    }
    $this->rejectMembers($attribute, $where, $tool_id, $attribute->data_type === NULL ? 'the output is not a value object or a list of them' : 'a data_type replaces the inferred type');

    return [
      $attribute->name => self::nullable($this->outputDefinition(
        $attribute->data_type ?? $inferred['data_type'],
        $label,
        $description,
        TRUE,
        $attribute->multiple ?? $inferred['multiple'] ?? FALSE,
        ($attribute->data_type === NULL ? ($inferred['constraints'] ?? []) : []) + self::mediaTypeConstraint($attribute->media_type),
      ), $inferred['nullable'] ?? FALSE),
    ];
  }

  /**
   * Whether a native type is an array or an iterator other than an entity.
   */
  private static function isIterableType(string $name): bool {
    return in_array($name, ['array', 'iterable'], TRUE)
      || (is_a($name, \Traversable::class, TRUE) && !is_a($name, EntityInterface::class, TRUE));
  }

  /**
   * The documented return shape, when the return is "array{...}".
   */
  private function returnShape(\ReflectionMethod $method, MethodDocBlock $doc, string $where, string $tool_id): ?DocType {
    $parsed = $this->returnDocType($method, $doc, $where, $tool_id);
    if ($parsed === NULL || $parsed->kind !== DocType::SHAPE) {
      return NULL;
    }
    if ($parsed->nullable || ($method->getReturnType()?->allowsNull() ?? FALSE)) {
      throw new InvalidPluginDefinitionException($tool_id, "The documented return shape of $where allows NULL, but the shape is the output map and must always be returned. Return every key, and make the types of keys that may be missing nullable.");
    }
    return $parsed;
  }

  /**
   * Builds one typed output per key of a documented return shape.
   *
   * The shape is the output map. A #[ToolOutput] names one of its keys and
   * layers onto it, the way a ToolProperty in members layers onto a member
   * the class declares. A name that is not a key fails discovery rather
   * than wrapping the whole shape in one output, so the shape stays the one
   * statement of what the method returns.
   *
   * @param \Drupal\tool\Tool\Method\DocType $shape
   *   The parsed shape.
   * @param \Drupal\tool\Attribute\ToolOutput[] $attributes
   *   The #[ToolOutput] attributes, each naming a key to refine.
   * @param string $where
   *   The method, for error messages.
   * @param string $tool_id
   *   The tool ID, for error messages.
   *
   * @return array<string, \Drupal\tool\TypedData\OutputDefinitionInterface>
   *   The output definitions keyed by shape key, in the shape's order.
   */
  private function outputsFromShape(DocType $shape, array $attributes, string $where, string $tool_id): array {
    $refinements = [];
    foreach ($attributes as $attribute) {
      if (isset($refinements[$attribute->name])) {
        throw new InvalidPluginDefinitionException($tool_id, "$where declares the output \"{$attribute->name}\" twice.");
      }
      if (!isset($shape->properties[$attribute->name])) {
        throw new InvalidPluginDefinitionException($tool_id, sprintf('#[ToolOutput(name: "%s")] on %s names no key of the documented return shape, which has %s. With a documented shape, each attribute refines the key it names.', $attribute->name, $where, implode(', ', array_keys($shape->properties))));
      }
      $refinements[$attribute->name] = $attribute;
    }

    $outputs = [];
    foreach ($shape->properties as $key => $property) {
      // "key?:" is an optional key; a nullable type is a key that is always
      // present and may hold null (#3583043).
      $required = !$property['optional'];
      $attribute = $refinements[$key] ?? NULL;
      if ($attribute === NULL) {
        $outputs[$key] = self::nullable($this->outputFromDocType($property['type'], self::humanize($key), '', $required, $where, $tool_id), $property['type']->nullable);
      }
      elseif ($attribute->definition !== NULL) {
        $this->rejectMembers($attribute, $where, $tool_id, 'a complete definition replaces inference');
        $outputs[$key] = $attribute->definition;
      }
      elseif ($attribute->config !== NULL) {
        $this->rejectMembers($attribute, $where, $tool_id, 'the output is described from a config schema');
        $outputs[$key] = $this->configOutput($attribute, $where, $tool_id);
      }
      else {
        $outputs[$key] = self::nullable($this->refinedOutput($attribute, $property['type'], $attribute->label ?? self::humanize($key), $attribute->description ?? '', $required, $where, $tool_id), $property['type']->nullable);
      }
    }
    return $outputs;
  }

  /**
   * Describes a documented type as the output a #[ToolOutput] refines.
   *
   * The attribute adds to what the type says: a description, a label, a
   * media type, a members list when the type is a value object, or a
   * data_type that replaces the type while the required-ness still comes
   * from it.
   */
  private function refinedOutput(ToolOutput $attribute, DocType $type, TranslatableMarkup|string $label, TranslatableMarkup|string $description, bool $required, string $where, string $tool_id): OutputDefinitionInterface {
    if ($attribute->data_type !== NULL) {
      $this->rejectMembers($attribute, $where, $tool_id, 'a data_type replaces the inferred type');
      return $this->outputDefinition($attribute->data_type, $label, $description, $required, $attribute->multiple ?? FALSE, self::mediaTypeConstraint($attribute->media_type));
    }
    if (!$this->describesValueObject($type)) {
      $this->rejectMembers($attribute, $where, $tool_id, 'the output is not a value object or a list of them');
    }
    $definition = $this->outputFromDocType($type, $label, $description, $required, $where, $tool_id, $attribute->members);
    self::addConstraints($definition, self::mediaTypeConstraint($attribute->media_type));
    return self::withMultiple($definition, $attribute->multiple);
  }

  /**
   * Whether a documented type is a class with members, or a list of them.
   *
   * The class need not mark members itself: a members list on the output
   * marks them at the call site.
   */
  private function describesValueObject(DocType $type): bool {
    if ($type->kind === DocType::LIST && $type->item !== NULL) {
      $type = $type->item;
    }
    return $type->kind === DocType::NAMED && !ValueObject::isOpaque(ltrim($type->name, '\\'));
  }

  /**
   * Fails discovery when a members list would have nothing to select from.
   *
   * The list applies to a value object or a list of them. Anywhere else it
   * would be dropped in silence, and a typo in it would never be reported.
   */
  private function rejectMembers(ToolOutput $attribute, string $where, string $tool_id, string $why): void {
    if ($attribute->members !== []) {
      throw new InvalidPluginDefinitionException($tool_id, sprintf('The members of #[ToolOutput(name: "%s")] on %s (tool "%s") have nothing to select from: %s.', $attribute->name, $where, $tool_id, $why));
    }
  }

  /**
   * The parsed docblock return type, when it is the one to use.
   *
   * The docblock wins when there is no native return type, or the native
   * type is an array or an iterator and the docblock says what it holds.
   * An iterator is published as the array of what it yields.
   */
  private function returnDocType(\ReflectionMethod $method, MethodDocBlock $doc, string $where, string $tool_id): ?DocType {
    if ($doc->returnType === NULL) {
      return NULL;
    }
    $type = $method->getReturnType();
    $use_doc = $type === NULL || ($type instanceof \ReflectionNamedType && self::isIterableType($type->getName()));
    return $use_doc ? $this->parseDocType($doc->returnType, "the return of $where", $tool_id) : NULL;
  }

  /**
   * Turns a parsed docblock type into an output definition, recursively.
   *
   * @param \Drupal\tool\Tool\Method\DocType $type
   *   The parsed type.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $label
   *   The label.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $description
   *   The description.
   * @param bool $required
   *   Whether the value is required.
   * @param string $where
   *   Where the type was found, for error messages.
   * @param string $tool_id
   *   The tool ID, or the class that declares the type, for error messages.
   * @param array<int|string, mixed> $members
   *   A call-site selection of the value object's members, if any.
   * @param array<class-string, true> $ancestors
   *   Value object classes being described further up. Every recursive call
   *   carries them, so a class that refers to itself through a shape or a
   *   nested list stops the recursion like a direct self reference does.
   * @param string|null $selecting_tool_id
   *   The tool that selects members, for error messages. Defaults to
   *   $tool_id.
   */
  private function outputFromDocType(DocType $type, TranslatableMarkup|string $label, TranslatableMarkup|string $description, bool $required, string $where, string $tool_id, array $members = [], array $ancestors = [], ?string $selecting_tool_id = NULL): OutputDefinitionInterface {
    $selecting_tool_id ??= $tool_id;
    switch ($type->kind) {
      case DocType::SHAPE:
        $properties = [];
        foreach ($type->properties as $key => $property) {
          $properties[$key] = self::nullable($this->outputFromDocType($property['type'], self::humanize($key), '', !$property['optional'], $where, $tool_id, [], $ancestors, $selecting_tool_id), $property['type']->nullable);
        }
        return new MapOutputDefinition($label, $description, $required, NULL, [], $properties);

      case DocType::MAP:
        return new MapOutputDefinition($label, $description, $required);

      case DocType::LIST:
        assert($type->item !== NULL);
        $item = $type->item;
        if ($item->kind === DocType::NAMED) {
          return $this->valueObjectOutput($item->name, $label, $description, $required, TRUE, $ancestors, $members, $selecting_tool_id, $where)
            ?? $this->outputForType($item->name, $this->isBuiltinName($item, $where, $tool_id), $label, $description, $required, TRUE);
        }
        if ($item->kind === DocType::SHAPE || $item->kind === DocType::MAP) {
          return self::withMultiple($this->outputFromDocType($item, $label, $description, $required, $where, $tool_id, [], $ancestors, $selecting_tool_id), TRUE);
        }
        $item_definition = self::nullable($this->outputFromDocType($item, new TranslatableMarkup('Item'), '', TRUE, $where, $tool_id, [], $ancestors, $selecting_tool_id), $item->nullable);
        return new ListOutputDefinition($label, $description, $required, item_definition: $item_definition);

      default:
        return $this->valueObjectOutput($type->name, $label, $description, $required, FALSE, $ancestors, $members, $selecting_tool_id, $where)
          ?? $this->outputForType($type->name, $this->isBuiltinName($type, $where, $tool_id), $label, $description, $required, FALSE);
    }
  }

  /**
   * Builds a definition from a config object's schema.
   *
   * The schema supplies the keys, their types, and their labels, so a tool
   * that reads or writes "system.site" advertises exactly what the config
   * holds. The label and description of the top-level definition can still
   * be overridden by the attribute.
   *
   * @param string $config
   *   The config object name, such as "system.site".
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $label
   *   A label override, or NULL for the schema's own label.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $description
   *   A description override, or NULL for the schema's own.
   * @param bool $required
   *   Whether the value is required.
   * @param string $where
   *   Where the config name was found, for error messages.
   * @param string $tool_id
   *   The tool ID, for error messages.
   */
  private function configDefinition(string $config, TranslatableMarkup|string|null $label, TranslatableMarkup|string|null $description, bool $required, string $where, string $tool_id): InputDefinitionInterface {
    if (!$this->typedConfigManager->hasConfigSchema($config)) {
      throw new InvalidPluginDefinitionException($tool_id, sprintf('The %s names the config "%s", which has no config schema.', $where, $config));
    }
    $definition = InputDefinition::fromConfigSchema($this->typedConfigManager->getDefinition($config));
    assert($definition instanceof DataDefinition);
    if ($label !== NULL) {
      $definition->setLabel($label);
    }
    if ($description !== NULL) {
      $definition->setDescription($description);
    }
    $definition->setRequired($required);
    return $definition;
  }

  /**
   * Builds an output definition from a config object's schema.
   *
   * The schema is read the way inputs read it, then converted to the output
   * family, so both directions describe the config identically.
   */
  private function configOutput(ToolOutput $attribute, string $where, string $tool_id): OutputDefinitionInterface {
    assert($attribute->config !== NULL);
    $input = $this->configDefinition($attribute->config, $attribute->label, $attribute->description, TRUE, "output \"{$attribute->name}\" of $where", $tool_id);
    return OutputDefinition::fromInputDefinition($input, $attribute->name);
  }

  /**
   * Describes a value object class as a map output, or NULL if it is not one.
   *
   * @param string $class
   *   The class or interface name from the type.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $label
   *   The output label.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $description
   *   The output description.
   * @param bool $required
   *   Whether the output is required.
   * @param bool $multiple
   *   Whether the output is a list of these objects.
   * @param array<class-string, true> $ancestors
   *   Classes being described further up, so a self-referencing member
   *   becomes "any" instead of recursing forever.
   * @param array<int|string, mixed> $members
   *   From #[ToolOutput(members: ...)] or a nested selection in it: the
   *   members to publish, in order, each with an optional call-site
   *   refinement or nested selection. Empty publishes every member.
   * @param string $tool_id
   *   The tool ID, for error messages.
   * @param string $where
   *   The method that declares the output, for error messages.
   */
  private function valueObjectOutput(string $class, TranslatableMarkup|string $label, TranslatableMarkup|string $description, bool $required, bool $multiple, array $ancestors, array $members = [], string $tool_id = '', string $where = ''): ?OutputDefinitionInterface {
    $class = ltrim($class, '\\');
    if (ValueObject::isOpaque($class)) {
      return NULL;
    }
    if ($members === [] && !ValueObject::isValueObject($class)) {
      return NULL;
    }
    if (isset($ancestors[$class])) {
      return self::withMultiple(new OutputDefinition('any', $label, $description, $required), $multiple);
    }
    $ancestors[$class] = TRUE;

    $member_overrides = $this->memberOverrides($members, $where, $tool_id);
    try {
      $found = ValueObject::members(new \ReflectionClass($class), $members === [] ? NULL : array_keys($member_overrides));
    }
    catch (\InvalidArgumentException $e) {
      if ($tool_id === '') {
        throw $e;
      }
      throw new InvalidPluginDefinitionException($tool_id, sprintf('The members of #[ToolOutput] on %s (tool "%s") do not match the class: %s', $where, $tool_id, $e->getMessage()), 0, $e);
    }
    $properties = [];
    foreach ($found as $name => $member) {
      $nested = $members[$name] ?? [];
      $properties[$name] = $this->memberOutput($member, $name, $class, $ancestors, $member_overrides[$name] ?? NULL, is_array($nested) ? $nested : [], $tool_id);
    }
    return self::withMultiple(new MapOutputDefinition($label, $description, $required, NULL, [], $properties), $multiple);
  }

  /**
   * Reads a members list into member name => refinement.
   *
   * @param array<int|string, mixed> $members
   *   From #[ToolOutput(members: ...)] or a nested selection in it.
   * @param string $where
   *   The method that declares the output, for error messages.
   * @param string $tool_id
   *   The tool ID, for error messages.
   *
   * @return array<string, \Drupal\tool\Attribute\ToolProperty|null>
   *   The allowlist in declaration order; NULL where no refinement was given.
   */
  private function memberOverrides(array $members, string $where, string $tool_id): array {
    $overrides = [];
    foreach ($members as $key => $entry) {
      if (is_string($key) && is_array($entry) && $entry !== []) {
        $overrides[$key] = NULL;
      }
      elseif (is_int($key) && is_string($entry)) {
        $overrides[$entry] = NULL;
      }
      elseif (is_int($key) && $entry instanceof ToolProperty && $entry->name !== NULL) {
        $overrides[$entry->name] = $entry;
      }
      else {
        throw new InvalidPluginDefinitionException($tool_id, sprintf('Each entry of a members list on %s is a member name, a ToolProperty whose name says which member it refines, or a member name keyed to a non-empty list of its own members.', self::selectionContext($where, $tool_id)));
      }
    }
    return $overrides;
  }

  /**
   * Fails discovery for omit_when_null below the top of a members list.
   *
   * Only the output's own members are left out at the call site. Deeper
   * down, the class's own #[ToolProperty(omit_when_null: TRUE)] decides.
   *
   * @param array<int|string, mixed> $members
   *   A members list or a nested selection in it.
   * @param bool $nested
   *   Whether $members is a nested selection.
   * @param string $where
   *   The method that declares the output, for error messages.
   * @param string $tool_id
   *   The tool ID, for error messages.
   */
  private static function rejectNestedOmitWhenNull(array $members, bool $nested, string $where, string $tool_id): void {
    foreach ($members as $key => $entry) {
      if (is_string($key) && is_array($entry)) {
        self::rejectNestedOmitWhenNull($entry, TRUE, $where, $tool_id);
      }
      elseif ($nested && $entry instanceof ToolProperty && $entry->omit_when_null) {
        throw new InvalidPluginDefinitionException($tool_id, sprintf('The members list on %s sets omit_when_null on the nested member %s. Only the output\'s own members can be left out at the call site; mark the nested class\'s member instead.', self::selectionContext($where, $tool_id), $entry->name));
      }
    }
  }

  /**
   * Names a selection's location, including a tool ID when there is one.
   */
  private static function selectionContext(string $where, string $tool_id): string {
    return $tool_id === '' ? $where : sprintf('%s (tool "%s")', $where, $tool_id);
  }

  /**
   * Reduces a members list to the names ValueObject::normalize() selects.
   *
   * @param array<int|string, mixed> $members
   *   From #[ToolOutput(members: ...)], already checked by memberOverrides().
   *
   * @return array<int|string, mixed>
   *   Member names, or member names keyed to a nested selection.
   */
  private static function selection(array $members): array {
    $selection = [];
    foreach ($members as $key => $entry) {
      if (is_string($key) && is_array($entry)) {
        $selection[$key] = self::selection($entry);
      }
      else {
        $selection[] = $entry instanceof ToolProperty ? $entry->name : $entry;
      }
    }
    return $selection;
  }

  /**
   * The constraint that carries a media type, or nothing.
   *
   * @return array<string, array<string, string>>
   *   Constraints to merge into a definition.
   */
  private static function mediaTypeConstraint(?string $media_type): array {
    return $media_type === NULL ? [] : ['MediaType' => ['type' => $media_type]];
  }

  /**
   * Describes one member of a value object.
   *
   * @param \Drupal\tool\Tool\Method\ValueObjectMember $member
   *   The member.
   * @param string $name
   *   The output name of the member.
   * @param string $class
   *   The class that owns the member, for error messages.
   * @param array<class-string, true> $ancestors
   *   Classes being described further up.
   * @param \Drupal\tool\Attribute\ToolProperty|null $override
   *   A refinement from the call site, layered over the class's own.
   * @param array<int|string, mixed> $members
   *   A selection from the call site of the members of this member's own
   *   value object. Empty publishes every member.
   * @param string $tool_id
   *   The tool ID, for error messages.
   */
  private function memberOutput(ValueObjectMember $member, string $name, string $class, array $ancestors, ?ToolProperty $override = NULL, array $members = [], string $tool_id = ''): OutputDefinitionInterface {
    $attribute = $override === NULL ? $member->attribute : ($member->attribute ?? new ToolProperty())->overriddenBy($override);
    $label = $attribute?->label ?? self::humanize($name);
    $description = $attribute?->description ?? $member->description;
    $where = "member $name of $class";
    if ($attribute?->omit_when_null && !$this->memberAllowsNull($member, $where, $class)) {
      throw new InvalidPluginDefinitionException($class, sprintf('The %s is marked omit_when_null, but its type does not allow NULL, so there is never anything to omit.', $where));
    }
    // A member whose type allows NULL is always sent, holding null when
    // there is no value, unless omit_when_null leaves the key out instead:
    // then it is optional and never holds null (#3583043).
    $omitted = (bool) $attribute?->omit_when_null;
    $nullable = $this->memberAllowsNull($member, $where, $class) && !$omitted;
    $required = !$omitted;

    if ($members !== [] && !$this->memberHoldsValueObject($member, $attribute, $where, $class)) {
      throw new InvalidPluginDefinitionException($tool_id, sprintf('The members selected for the %s have nothing to select from: it does not hold a value object or a list of them.', self::selectionContext($where, $tool_id)));
    }
    if ($attribute?->data_type !== NULL) {
      $definition = $this->outputDefinition($attribute->data_type, $label, $description, $required, $attribute->multiple ?? FALSE, ($attribute->constraints ?? []) + self::mediaTypeConstraint($attribute->media_type));
      return $this->withExample(self::nullable($definition, $nullable), $attribute);
    }

    $native = $member->type;
    if ($native instanceof \ReflectionNamedType && $native->getName() !== 'array') {
      $definition = $native->isBuiltin()
        ? $this->outputForType($native->getName(), TRUE, $label, $description, $required, FALSE)
        : ($this->valueObjectOutput($native->getName(), $label, $description, $required, FALSE, $ancestors, $members, $tool_id, $where)
          ?? $this->outputForType($native->getName(), FALSE, $label, $description, $required, FALSE));
    }
    elseif ($member->docType !== NULL) {
      $parsed = $this->parseDocType($member->docType, $where, $class);
      $definition = $this->outputFromDocType($parsed, $label, $description, $required, $where, $class, $members, $ancestors, $tool_id);
    }
    else {
      $definition = new OutputDefinition('any', $label, $description, $required);
    }
    self::addConstraints($definition, ($attribute?->constraints ?? []) + self::mediaTypeConstraint($attribute?->media_type));
    return $this->withExample(self::nullable(self::withMultiple($definition, $attribute?->multiple), $nullable), $attribute);
  }

  /**
   * Sets the example a member declares on its output definition.
   */
  private function withExample(OutputDefinitionInterface $definition, ?ToolProperty $attribute): OutputDefinitionInterface {
    if ($attribute?->example !== NULL) {
      self::exampleTarget($definition)->setExamples([$attribute->example]);
    }
    return $definition;
  }

  /**
   * Whether a member's type allows NULL.
   *
   * This is nullability, not key presence: a nullable member without
   * omit_when_null always sends its key and is published as required and
   * nullable (#3583043). A data_type refinement changes what the value is,
   * not whether it may be NULL, so the nullability still comes from the
   * member's own type.
   */
  private function memberAllowsNull(ValueObjectMember $member, string $where, string $class): bool {
    if ($member->type !== NULL) {
      return $member->type->allowsNull();
    }
    if ($member->docType !== NULL) {
      return $this->parseDocType($member->docType, $where, $class)->nullable;
    }
    return FALSE;
  }

  /**
   * Marks an output definition nullable when its source type allows NULL.
   */
  private static function nullable(OutputDefinitionInterface $definition, bool $nullable): OutputDefinitionInterface {
    if ($nullable) {
      $definition->setNullable();
    }
    return $definition;
  }

  /**
   * Whether a member holds a value object or a list of them.
   */
  private function memberHoldsValueObject(ValueObjectMember $member, ?ToolProperty $attribute, string $where, string $class): bool {
    if ($attribute?->data_type !== NULL) {
      return FALSE;
    }
    if ($member->type instanceof \ReflectionNamedType && $member->type->getName() !== 'array') {
      return !$member->type->isBuiltin() && !ValueObject::isOpaque($member->type->getName());
    }
    return $member->docType !== NULL && $this->describesValueObject($this->parseDocType($member->docType, $where, $class));
  }

  /**
   * Infers the single output from the native return type, or NULL for void.
   *
   * Docblock return types are handled by returnDocType() before this runs.
   *
   * @return array{data_type: string, constraints: array, nullable: bool, multiple: bool}|null
   *   The inferred type, or NULL when the method returns nothing.
   */
  private function inferReturn(\ReflectionMethod $method): ?array {
    $type = $method->getReturnType();
    if ($type === NULL) {
      return NULL;
    }
    if ($type instanceof \ReflectionNamedType) {
      if (in_array($type->getName(), ['void', 'never'], TRUE)) {
        return NULL;
      }
      $info = $this->outputTypeInfo($type->getName(), $type->isBuiltin());
      return [
        'data_type' => $info['data_type'],
        'constraints' => $info['constraints'],
        'nullable' => $type->allowsNull(),
        'multiple' => FALSE,
      ];
    }
    return ['data_type' => 'any', 'constraints' => [], 'nullable' => $type->allowsNull(), 'multiple' => FALSE];
  }

  /**
   * Creates an output definition, choosing the entity flavor when needed.
   *
   * A list output is required when its PHP type is: an empty array is still
   * a value, and on the wire "required" means the key is present, which a
   * non-nullable array always is.
   */
  private function outputDefinition(string $data_type, TranslatableMarkup|string $label, TranslatableMarkup|string $description, bool $required, bool $multiple, array $constraints = []): OutputDefinitionInterface {
    $definition = str_starts_with($data_type, 'entity:')
      ? new EntityOutputDefinition($data_type, $label, $description, $required, NULL, $constraints)
      : new OutputDefinition($data_type, $label, $description, $required, NULL, $constraints);
    return self::withMultiple($definition, $multiple);
  }

  /**
   * Turns a definition into a list of it, or a list back into its item.
   *
   * A list built here splits the constraints declared for the value
   * between list and item: Count binds the list and every other constraint
   * each item, the way an attribute declares them.
   *
   * @param T $definition
   *   The definition as described so far.
   * @param bool|null $multiple
   *   TRUE for a list, FALSE for a single value, NULL to keep it as is.
   *
   * @return T
   *   The definition with the requested multiplicity.
   *
   * @template T of \Drupal\tool\TypedData\InputDefinitionInterface|\Drupal\tool\TypedData\OutputDefinitionInterface
   */
  private static function withMultiple(InputDefinitionInterface|OutputDefinitionInterface $definition, ?bool $multiple): InputDefinitionInterface|OutputDefinitionInterface {
    $is_list = $definition instanceof ListDefinitionBase;
    if ($multiple === NULL || $multiple === $is_list) {
      return $definition;
    }
    if ($multiple) {
      // A list keeps its item in the same family, so the list is a T too.
      // @phpstan-ignore return.type
      return ListDefinitionBase::listOf($definition);
    }
    assert($definition instanceof ListDefinitionBase);
    $item = clone $definition->getItemDefinition();
    assert($item instanceof DataDefinition && ($item instanceof InputDefinitionInterface || $item instanceof OutputDefinitionInterface));
    $item->setLabel($definition->getLabel())
      ->setDescription($definition->getDescription())
      ->setRequired($definition->isRequired());
    // A list keeps its item in the same family, so the item is a T too.
    // @phpstan-ignore return.type
    return $item;
  }

  /**
   * Adds constraints, putting item constraints on the item of a list.
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface|\Drupal\tool\TypedData\OutputDefinitionInterface $definition
   *   The definition to constrain.
   * @param array<string, mixed> $constraints
   *   The constraints, keyed by name.
   */
  private static function addConstraints(InputDefinitionInterface|OutputDefinitionInterface $definition, array $constraints): void {
    if ($definition instanceof ListDefinitionBase) {
      [$constraints, $item_constraints] = ListDefinitionBase::splitMultipleConstraints($constraints);
      foreach ($item_constraints as $constraint => $options) {
        $definition->getItemDefinition()->addConstraint($constraint, $options);
      }
    }
    foreach ($constraints as $constraint => $options) {
      $definition->addConstraint($constraint, $options);
    }
  }

  /**
   * The definition an example describes: the item of a list of values.
   */
  private static function exampleTarget(InputDefinitionInterface|OutputDefinitionInterface $definition): InputDefinitionInterface|OutputDefinitionInterface {
    if (!$definition instanceof ListDefinitionBase) {
      return $definition;
    }
    $item = $definition->getItemDefinition();
    assert($item instanceof InputDefinitionInterface || $item instanceof OutputDefinitionInterface);
    return $item;
  }

  /**
   * Maps a return type name to a typed data type, defaulting to "any".
   *
   * Enums advertise their cases as a Choice constraint and DateTime objects
   * advertise as datetime strings, the same as parameters do, so a value
   * object's enum member reads as its values rather than as "any".
   *
   * @return array{data_type: string, constraints: array}
   *   The typed data type and any constraints it implies.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   When the type is a class with no marked member.
   */
  private function outputTypeInfo(string $name, bool $builtin): array {
    $lower = strtolower($name);
    if (isset(self::SCALAR_TYPES[$lower])) {
      return ['data_type' => self::SCALAR_TYPES[$lower], 'constraints' => []];
    }
    if ($builtin) {
      return ['data_type' => 'any', 'constraints' => []];
    }
    if (is_a($name, EntityInterface::class, TRUE)) {
      return $this->entityType($name, 'an output', $name);
    }
    $scalar = self::scalarForClass($name);
    if ($scalar !== NULL) {
      return $scalar;
    }
    // A class Tool API cannot describe would publish whatever it encodes to,
    // public properties included, under an "any" schema. A JsonSerializable
    // class chose its own encoding; anything else must mark its members.
    if (!ValueObject::isOpaque($name) && !is_a($name, \JsonSerializable::class, TRUE)) {
      throw new InvalidPluginDefinitionException($name, sprintf('%s has no member marked #[ToolProperty], so there is nothing to publish. Mark the members to publish, or return a documented array shape.', $name));
    }
    return ['data_type' => 'any', 'constraints' => []];
  }

  /**
   * Creates an output definition for a named type, with its constraints.
   */
  private function outputForType(string $name, bool $builtin, TranslatableMarkup|string $label, TranslatableMarkup|string $description, bool $required, bool $multiple): OutputDefinitionInterface {
    $info = $this->outputTypeInfo($name, $builtin);
    return $this->outputDefinition($info['data_type'], $label, $description, $required, $multiple, $info['constraints']);
  }

  /**
   * Whether an input definition holds an entity or a list of entities.
   */
  private function isEntityDefinition(InputDefinitionInterface $definition): bool {
    if ($definition instanceof ListDefinitionBase) {
      return $this->isEntityDefinition($definition->getItemDefinition());
    }
    $data_type = $definition->getDataType();
    return $data_type === 'entity' || str_starts_with($data_type, 'entity:');
  }

  /**
   * Whether an entity sits inside a map, at any depth.
   *
   * Entity access is checked on a parameter that is an entity or a list of
   * them. An entity inside a map, such as a key of "array{account:
   * UserInterface}", would reach the method unchecked.
   */
  private function holdsEntityInMap(InputDefinitionInterface $definition, bool $in_map = FALSE): bool {
    if ($definition instanceof ListDefinitionBase) {
      $item = $definition->getItemDefinition();
      return $item instanceof InputDefinitionInterface && $this->holdsEntityInMap($item, $in_map);
    }
    if ($definition instanceof MapDefinitionBase) {
      foreach ($definition->getPropertyDefinitions() as $property) {
        if ($property instanceof InputDefinitionInterface && $this->holdsEntityInMap($property, TRUE)) {
          return TRUE;
        }
      }
      return FALSE;
    }
    return $in_map && $this->isEntityDefinition($definition);
  }

  /**
   * Finds the entity data type, and any bundles, for an entity class.
   *
   * Returns a specific "entity:TYPE" when exactly one entity type uses a
   * class that satisfies the given type, and the generic "entity" when
   * several do: an interface such as EntityPublishedInterface can be
   * implemented by several entity types, so the generic type keeps every one
   * of them valid.
   *
   * A bundle class, or an interface only bundle classes implement, is that
   * entity type limited to the bundles whose class satisfies it, since an
   * entity of another bundle is not an instance of it.
   *
   * @return array{data_type: string, constraints: array<string, mixed>}
   *   The data type and a Bundle constraint when the class names bundles.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   When no loaded entity can be an instance of the class.
   */
  private function entityType(string $class, string $where, string $tool_id): array {
    $type_matches = [];
    $subclass_of = NULL;
    foreach ($this->entityTypeManager->getDefinitions() as $entity_type_id => $entity_type) {
      if (is_a($entity_type->getClass(), $class, TRUE)) {
        $type_matches[] = $entity_type_id;
      }
      elseif (is_subclass_of($class, $entity_type->getClass())) {
        $subclass_of ??= $entity_type_id;
      }
    }
    if ($type_matches !== []) {
      return ['data_type' => count($type_matches) === 1 ? 'entity:' . $type_matches[0] : 'entity', 'constraints' => []];
    }

    $bundles = [];
    foreach ($this->entityTypeBundleInfo->getAllBundleInfo() as $entity_type_id => $bundle_info) {
      foreach ($bundle_info as $bundle => $info) {
        if (!empty($info['class']) && is_a($info['class'], $class, TRUE)) {
          $bundles[$entity_type_id][] = $bundle;
        }
      }
    }
    if (count($bundles) === 1) {
      $entity_type_id = array_key_first($bundles);
      return [
        'data_type' => 'entity:' . $entity_type_id,
        'constraints' => ['Bundle' => ['bundle' => $bundles[$entity_type_id]]],
      ];
    }
    if (count($bundles) > 1) {
      throw new InvalidPluginDefinitionException($tool_id, sprintf('The type %s of %s is the bundle class of bundles of several entity types (%s), which one input cannot check. Type it as a single entity type.', $class, $where, implode(', ', array_keys($bundles))));
    }
    if ($subclass_of !== NULL) {
      throw new InvalidPluginDefinitionException($tool_id, sprintf('The type %s of %s extends the %s entity class but is not the class of any of its bundles, so no loaded entity is an instance of it.', $class, $where, $subclass_of));
    }
    return ['data_type' => 'entity', 'constraints' => []];
  }

  /**
   * Converts camelCase to snake_case.
   */
  public static function snakeCase(string $name): string {
    return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $name) ?? $name);
  }

  /**
   * Turns a camelCase or snake_case identifier into words.
   */
  public static function humanize(string $name): string {
    return ucfirst(str_replace('_', ' ', self::snakeCase($name)));
  }

}
