<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Core\Config\ConfigBase;
use Drupal\Core\Entity\EntityInterface;
use Drupal\tool\Attribute\ToolProperty;

/**
 * Reads plain PHP objects the way a tool output needs them.
 *
 * Describes a class as named members so a schema can be built from it, and
 * turns an instance into an array by the same rule so the published value
 * matches the schema. One class decides both, so they cannot drift.
 *
 * A member is a public property or a public method marked #[ToolProperty].
 * Nothing else is published, so a class exposes what its author chose and a
 * member added later stays out until it is marked. A marked method takes no
 * required argument. Output names are snake_case: a property $targetLangcode
 * publishes as "target_langcode", getX() and isX() drop their prefix, hasX()
 * keeps it as "has_x", and any other method keeps its whole name. The
 * attribute also renames, describes, or retypes the member.
 *
 * Describing a class only reflects it. Marked methods run when an instance
 * is published, once per member, so they must be cheap and free of side
 * effects. A method that queries or reads the filesystem should not be
 * marked.
 *
 * @internal
 *   Describes and publishes value object outputs for tool discovery.
 */
final class ValueObject {

  /**
   * Classes that are values in their own right and never value objects.
   */
  private const OPAQUE = [
    EntityInterface::class,
    ConfigBase::class,
    \DateTimeInterface::class,
    \UnitEnum::class,
    \Traversable::class,
    \Closure::class,
  ];

  /**
   * Whether a class should be described member by member.
   *
   * @param class-string $class
   *   The class.
   */
  public static function isValueObject(string $class): bool {
    if (self::isOpaque($class)) {
      return FALSE;
    }
    return self::members(new \ReflectionClass($class)) !== [];
  }

  /**
   * Whether a class is a value in its own right, never read member by member.
   *
   * Entities, config, dates, enums, iterators, and closures publish through
   * their own rules, or not at all. Everything else is a value object when
   * it marks members, and an error when it marks none.
   *
   * @param class-string $class
   *   The class.
   */
  public static function isOpaque(string $class): bool {
    if (!class_exists($class) && !interface_exists($class)) {
      return TRUE;
    }
    foreach (self::OPAQUE as $opaque) {
      if (is_a($class, $opaque, TRUE)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Describes the members of a class.
   *
   * @param \ReflectionClass $class
   *   The class.
   * @param array<int|string, mixed>|null $only
   *   Members to keep, in the order to return them, or NULL for every marked
   *   member. An entry is a member name, or a member name keyed to the
   *   selection for that member's own value object. A name in the list is
   *   itself a mark: it may select a public property or getter the class
   *   does not mark, which is how a call site publishes a class it cannot
   *   annotate.
   *
   * @return array<string, \Drupal\tool\Tool\Method\ValueObjectMember>
   *   Members keyed by output name, in declaration order or in $only's order.
   *
   * @throws \InvalidArgumentException
   *   When $only names something that is not a member.
   */
  public static function members(\ReflectionClass $class, ?array $only = NULL): array {
    $members = self::allMembers($class);
    if ($only === NULL) {
      return $members;
    }
    $kept = [];
    foreach (self::selectedNames($only) as $name) {
      $member = $members[$name] ?? self::unmarkedMember($class, $name);
      if ($member === NULL) {
        throw new \InvalidArgumentException(self::unknownMemberMessage($class, $name, $members));
      }
      $kept[$name] = $member;
    }
    return $kept;
  }

  /**
   * Lists the member names a selection keeps, in order.
   *
   * @param array<int|string, mixed> $selection
   *   Member names, or member names keyed to a nested selection.
   *
   * @return string[]
   *   The member names.
   */
  public static function selectedNames(array $selection): array {
    $names = [];
    foreach ($selection as $key => $entry) {
      $names[] = is_string($key) ? $key : $entry;
    }
    return $names;
  }

  /**
   * Finds an unmarked public property or getter by output name.
   *
   * A marked member is skipped: its mark decides its name, so a selection
   * that still uses the name it had before a rename must not publish it
   * without the mark's description and media type.
   */
  private static function unmarkedMember(\ReflectionClass $class, string $name): ?ValueObjectMember {
    foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
      if (!$property->isStatic() && self::attribute($property) === NULL && TypedMethodDescriber::snakeCase($property->getName()) === $name) {
        return ValueObjectMember::fromProperty($property, NULL);
      }
    }
    foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
      if (!$method->isStatic() && $method->getNumberOfRequiredParameters() === 0 && self::attribute($method) === NULL && self::getterName($method->getName()) === $name) {
        return ValueObjectMember::fromGetter($method, NULL);
      }
    }
    return NULL;
  }

  /**
   * Explains why a selected name is not a member, naming a rename if any.
   *
   * @param \ReflectionClass $class
   *   The class.
   * @param string $name
   *   The selected name.
   * @param array<string, \Drupal\tool\Tool\Method\ValueObjectMember> $members
   *   The marked members, keyed by output name.
   */
  private static function unknownMemberMessage(\ReflectionClass $class, string $name, array $members): string {
    foreach ($members as $published_name => $member) {
      $reflector = $member->reflector;
      $unmarked_name = $reflector instanceof \ReflectionMethod
        ? self::memberName($reflector->getName())
        : TypedMethodDescriber::snakeCase($reflector->getName());
      if ($unmarked_name === $name) {
        $where = $reflector instanceof \ReflectionMethod
          ? sprintf('%s::%s()', $class->getName(), $reflector->getName())
          : sprintf('%s::$%s', $class->getName(), $reflector->getName());
        return sprintf('%s has no member "%s"; %s is published as "%s".', $class->getName(), $name, $where, $published_name);
      }
    }
    return sprintf('%s has no member "%s"; it has %s.', $class->getName(), $name, implode(', ', array_keys($members)) ?: 'none');
  }

  /**
   * Describes every marked member of a class.
   *
   * A mark on something that cannot be read as a member is an error rather
   * than a silent skip: a private promoted property, a static member, or a
   * method that needs an argument.
   *
   * @return array<string, \Drupal\tool\Tool\Method\ValueObjectMember>
   *   Members keyed by output name, properties first, in declaration order.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   When a marked member cannot be read.
   */
  private static function allMembers(\ReflectionClass $class): array {
    $members = [];
    foreach ($class->getProperties() as $property) {
      $attribute = self::attribute($property);
      if ($attribute === NULL) {
        continue;
      }
      self::requireReadable($property, $class);
      $name = $attribute->name ?? TypedMethodDescriber::snakeCase($property->getName());
      $members[$name] = ValueObjectMember::fromProperty($property, $attribute);
    }
    foreach ($class->getMethods() as $method) {
      $attribute = self::attribute($method);
      if ($attribute === NULL) {
        continue;
      }
      self::requireReadable($method, $class);
      $name = $attribute->name ?? self::memberName($method->getName());
      $members[$name] = ValueObjectMember::fromGetter($method, $attribute);
    }
    return $members;
  }

  /**
   * Fails discovery when a marked member cannot be read from an instance.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   */
  private static function requireReadable(\ReflectionProperty|\ReflectionMethod $member, \ReflectionClass $class): void {
    $where = $member instanceof \ReflectionMethod
      ? sprintf('%s::%s()', $class->getName(), $member->getName())
      : sprintf('%s::$%s', $class->getName(), $member->getName());
    if (!$member->isPublic()) {
      throw new InvalidPluginDefinitionException($class->getName(), sprintf('%s is marked #[ToolProperty] but is not public, so it cannot be read as a member.', $where));
    }
    if ($member->isStatic()) {
      throw new InvalidPluginDefinitionException($class->getName(), sprintf('%s is marked #[ToolProperty] but is static, so it cannot be read as a member.', $where));
    }
    if ($member instanceof \ReflectionMethod && $member->getNumberOfRequiredParameters() > 0) {
      throw new InvalidPluginDefinitionException($class->getName(), sprintf('%s is marked #[ToolProperty] but takes a required argument, so it cannot be read as a member.', $where));
    }
  }

  /**
   * Turns a value into what the output schema promised, recursively.
   *
   * Value objects become arrays of their members. A JsonSerializable object
   * that marks no member publishes what jsonSerialize() returns, the encoding
   * its class chose. Lists and maps are walked.
   * Entities stay entities so the handle transformer still sees them, and
   * enums and DateTime objects become the scalars their definitions declare.
   *
   * @param mixed $value
   *   The value returned by the method.
   * @param array<int, true> $seen
   *   Object ids already being converted, to stop on cycles.
   * @param array<int|string, mixed>|null $only
   *   Members to publish for the top-level value object, or for each item of
   *   a top-level list of them, in the form members() takes; NULL publishes
   *   every member. A nested object publishes every member unless its
   *   member name is keyed to a selection.
   * @param string[] $omit_when_null
   *   Members of the top-level value object to leave out when NULL, on top
   *   of those the class marks with #[ToolProperty(omit_when_null: TRUE)],
   *   which are honored at every level.
   */
  public static function normalize(mixed $value, array &$seen = [], ?array $only = NULL, array $omit_when_null = []): mixed {
    if (is_array($value)) {
      return array_map(static fn(mixed $item): mixed => self::normalize($item, $seen, $only, $omit_when_null), $value);
    }
    if (!is_object($value)) {
      return $value;
    }
    if ($value instanceof \BackedEnum) {
      return $value->value;
    }
    if ($value instanceof \UnitEnum) {
      return $value->name;
    }
    if ($value instanceof \DateTimeInterface) {
      return $value->format(\DateTimeInterface::ATOM);
    }
    if ($value instanceof ConfigBase) {
      return $value->get();
    }
    // A generator or other iterator publishes what it yields. An entity is
    // iterable over its fields and publishes as an entity instead.
    if ($value instanceof \Traversable && !$value instanceof EntityInterface) {
      return self::normalize(self::iterate($value), $seen, $only, $omit_when_null);
    }
    if (self::isOpaque($value::class)) {
      return $value;
    }
    $id = spl_object_id($value);
    if (isset($seen[$id])) {
      return NULL;
    }
    $seen[$id] = TRUE;
    $members = self::members(new \ReflectionClass($value), $only);
    if ($members === [] && $value instanceof \JsonSerializable) {
      $result = self::normalize($value->jsonSerialize(), $seen);
      unset($seen[$id]);
      return $result;
    }
    $result = [];
    foreach ($members as $name => $member) {
      $read = $member->read($value);
      if ($read === NULL && ($member->attribute?->omit_when_null || in_array($name, $omit_when_null, TRUE))) {
        continue;
      }
      $nested = $only[$name] ?? NULL;
      $result[$name] = self::normalize($read, $seen, is_array($nested) ? $nested : NULL);
    }
    unset($seen[$id]);
    return $result;
  }

  /**
   * Collects what an iterator yields, keeping its keys when they are unique.
   *
   * A generator using "yield from" can repeat keys, which would overwrite
   * values; then only the values are kept, as a list.
   *
   * @return array<int|string, mixed>
   *   The yielded values.
   */
  private static function iterate(\Traversable $value): array {
    $keyed = [];
    $values = [];
    foreach ($value as $key => $item) {
      $values[] = $item;
      if (is_int($key) || is_string($key)) {
        $keyed[$key] = $item;
      }
    }
    return count($keyed) === count($values) ? $keyed : $values;
  }

  /**
   * Reads the #[ToolProperty] attribute of a member, if any.
   *
   * PHP does not inherit attributes, so a method that overrides or implements
   * a marked method takes the nearest mark. Otherwise a return type declared
   * as an interface would describe members its implementations never publish.
   */
  private static function attribute(\ReflectionProperty|\ReflectionMethod $member): ?ToolProperty {
    foreach (self::declarations($member) as $declaration) {
      $attributes = $declaration->getAttributes(ToolProperty::class);
      if ($attributes !== []) {
        return $attributes[0]->newInstance();
      }
    }
    return NULL;
  }

  /**
   * Lists a member and the declarations it overrides or implements.
   *
   * @return iterable<\ReflectionProperty|\ReflectionMethod>
   *   The member first, then parent classes nearest first, then interfaces.
   */
  private static function declarations(\ReflectionProperty|\ReflectionMethod $member): iterable {
    yield $member;
    $name = $member->getName();
    $class = $member->getDeclaringClass();
    for ($parent = $class->getParentClass(); $parent !== FALSE; $parent = $parent->getParentClass()) {
      if ($member instanceof \ReflectionMethod && $parent->hasMethod($name)) {
        yield $parent->getMethod($name);
      }
      elseif ($member instanceof \ReflectionProperty && $parent->hasProperty($name)) {
        yield $parent->getProperty($name);
      }
    }
    if ($member instanceof \ReflectionMethod) {
      foreach ($class->getInterfaces() as $interface) {
        if ($interface->hasMethod($name)) {
          yield $interface->getMethod($name);
        }
      }
    }
  }

  /**
   * Builds an output name from a method name.
   *
   * A getter drops its prefix. Any other method keeps its whole name, so
   * total() becomes "total".
   */
  private static function memberName(string $method): string {
    return self::getterName($method) ?? TypedMethodDescriber::snakeCase($method);
  }

  /**
   * Builds an output name from a getter name, or NULL for a non-getter.
   *
   * "get" and "is" are dropped, so getReleaseYear() and isExplicit() become
   * "release_year" and "explicit". "has" is kept, so hasCover() becomes
   * "has_cover", because "cover" would read as the cover itself.
   */
  private static function getterName(string $method): ?string {
    if (!preg_match('/^(get|is|has)([A-Z].*)$/', $method, $matches)) {
      return NULL;
    }
    $snake = TypedMethodDescriber::snakeCase($matches[2]);
    return $matches[1] === 'has' ? 'has_' . $snake : $snake;
  }

}
