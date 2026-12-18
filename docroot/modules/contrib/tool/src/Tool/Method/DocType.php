<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

/**
 * A parsed docblock type.
 *
 * Understands the PHPStan and Psalm spellings that describe structure a PHP
 * signature cannot: "string[]", "list<int>", "array<string, int>", and
 * "array{title: string, year?: int}" shapes, nested to any depth. Union
 * types other than "T|null" are not supported, because a tool input has one
 * data type. Refinements of a scalar, such as "positive-int",
 * "non-empty-string", "class-string" or "int<0, 10>", are not supported
 * either: parse() names the supported spellings when it meets one.
 *
 * @internal
 *   Docblock parsing for tool discovery.
 */
final class DocType {


  /**
   * Builtin names with a corresponding tool data type.
   */
  private const TOOL_TYPES = [
    'int', 'integer', 'float', 'double', 'string', 'bool', 'boolean', 'mixed',
  ];

  /**
   * Type names that are PHP types, not classes, lowercased.
   */
  private const BUILTIN_TYPES = [
    ...self::TOOL_TYPES,
    'void', 'never', 'true', 'false', 'scalar', 'callable', 'object', 'resource',
  ];

  /**
   * Key types that make array<K, V> a list of V, lowercased.
   */
  private const INTEGER_KEY_TYPES = ['int', 'integer', 'non-negative-int', 'positive-int'];

  /**
   * The kind of a plain named type such as "string" or a class name.
   */
  public const NAMED = 'named';

  /**
   * The kind of a list: "T[]", "list<T>", "array<T>", "iterable<T>".
   */
  public const LIST = 'list';

  /**
   * The kind of a keyed array without known keys: "array", "array<K, V>".
   */
  public const MAP = 'map';

  /**
   * The kind of an array shape: "array{key: T, other?: U}".
   */
  public const SHAPE = 'shape';

  /**
   * Constructs a DocType.
   *
   * @param string $kind
   *   One of the kind constants.
   * @param bool $nullable
   *   Whether "null" was part of the type.
   * @param string $name
   *   The type name for a named type, lowercased for builtins.
   * @param \Drupal\tool\Tool\Method\DocType|null $item
   *   The item type of a list.
   * @param array<string, array{type: \Drupal\tool\Tool\Method\DocType, optional: bool}> $properties
   *   The properties of a shape keyed by name.
   */
  private function __construct(
    public readonly string $kind,
    public readonly bool $nullable,
    public readonly string $name = '',
    public readonly ?DocType $item = NULL,
    public readonly array $properties = [],
  ) {}

  /**
   * Parses a docblock type, optionally checking it can refine a plain tag.
   *
   * @throws \InvalidArgumentException
   *   When the type is a union of several non-null types or is malformed.
   */
  public static function parse(string $type, bool $refinement = FALSE): self {
    $type = trim($type);
    $nullable = FALSE;
    if (str_starts_with($type, '?')) {
      $nullable = TRUE;
      $type = substr($type, 1);
    }
    $members = [];
    foreach (self::splitTopLevel($type, '|') as $member) {
      if (strtolower($member) === 'null') {
        $nullable = TRUE;
        continue;
      }
      $members[] = $member;
    }
    if (count($members) !== 1) {
      throw new \InvalidArgumentException(sprintf('The type "%s" is a union of several types and cannot be a single tool input or output.', $type));
    }
    $parsed = self::parseSingle($members[0], $refinement);
    return $nullable ? new self($parsed->kind, TRUE, $parsed->name, $parsed->item, $parsed->properties) : $parsed;
  }

  /**
   * Parses one non-union type.
   */
  private static function parseSingle(string $type, bool $refinement): self {
    $type = trim($type);
    if (str_ends_with($type, '[]')) {
      return new self(self::LIST, FALSE, item: self::parse(substr($type, 0, -2), $refinement));
    }
    // Iterators read like iterable: a generator is published as the array of
    // what it yields. Integer keys make a list, as in array<int, string>;
    // any other key makes a map.
    if (preg_match('/^(array|list|iterable|non-empty-array|non-empty-list|\\\\?Generator|\\\\?Traversable|\\\\?Iterator|\\\\?IteratorAggregate)\s*<(.+)>$/s', $type, $matches)) {
      $arguments = self::splitTopLevel($matches[2], ',');
      if (count($arguments) === 1) {
        return new self(self::LIST, FALSE, item: self::parse($arguments[0], $refinement));
      }
      if (count($arguments) === 2 && in_array(strtolower($arguments[0]), self::INTEGER_KEY_TYPES, TRUE)) {
        return new self(self::LIST, FALSE, item: self::parse($arguments[1], $refinement));
      }
      if ($refinement && count($arguments) !== 2) {
        throw new \InvalidArgumentException(sprintf('The type "%s" has more generic arguments than discovery supports.', $type));
      }
      return new self(self::MAP, FALSE);
    }
    if (preg_match('/^(array|object)\s*\{(.*)\}$/s', $type, $matches)) {
      $properties = [];
      foreach (self::splitTopLevel($matches[2], ',') as $entry) {
        if (trim($entry) === '') {
          continue;
        }
        if (!preg_match('/^\s*([A-Za-z0-9_\-]+|\'[^\']*\'|"[^"]*")(\?)?\s*:\s*(.+)$/s', $entry, $property)) {
          throw new \InvalidArgumentException(sprintf('The shape entry "%s" must look like "name: type" or "name?: type".', trim($entry)));
        }
        $properties[trim($property[1], '\'"')] = [
          'type' => self::parse($property[3], $refinement),
          'optional' => $property[2] === '?',
        ];
      }
      return new self(self::SHAPE, FALSE, properties: $properties);
    }
    if (strtolower($type) === 'array') {
      return new self(self::MAP, FALSE);
    }
    $builtin = in_array(strtolower($type), self::BUILTIN_TYPES, TRUE);
    // What is left is a class name or nothing this parser knows. A PHPStan
    // refinement such as positive-int or int<0, 10> cannot be a class, so
    // it is reported as unsupported rather than as a class that does not
    // load (#3583100).
    if (!$builtin && !preg_match('/^\\\\?[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*(\\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*$/', $type)) {
      throw new \InvalidArgumentException(sprintf('The type "%s" is not supported. Supported spellings: a PHP type such as int, string or bool; a fully qualified class name; T|null; T[], list<T>, array<T>, iterable<T> and array<int, T>; array<K, V>; and array{name: T, other?: U} shapes.', $type));
    }
    $name = $builtin ? strtolower($type) : ltrim($type, '\\');
    if ($refinement) {
      $supported = $builtin
        ? in_array($name, self::TOOL_TYPES, TRUE)
        : str_starts_with($type, '\\') && (class_exists($name) || interface_exists($name));
      if (!$supported) {
        throw new \InvalidArgumentException(sprintf('The type "%s" cannot refine a tool type.', $type));
      }
    }
    return new self(self::NAMED, FALSE, $name);
  }

  /**
   * Whether this is a named PHP type rather than a class name.
   */
  public function isBuiltin(): bool {
    return $this->kind === self::NAMED && in_array($this->name, self::BUILTIN_TYPES, TRUE);
  }

  /**
   * How a character changes the bracket depth: opens, closes, or neither.
   */
  private static function depthChange(string $char): int {
    return match ($char) {
      '{', '<', '(', '[' => 1,
      '}', '>', ')', ']' => -1,
      default => 0,
    };
  }

  /**
   * Splits a string on a separator, ignoring separators inside brackets.
   *
   * @return string[]
   *   The trimmed parts.
   */
  private static function splitTopLevel(string $text, string $separator): array {
    $parts = [];
    $depth = 0;
    $current = '';
    foreach (str_split($text) as $char) {
      $depth += self::depthChange($char);
      if ($char === $separator && $depth === 0) {
        $parts[] = trim($current);
        $current = '';
        continue;
      }
      $current .= $char;
    }
    $parts[] = trim($current);
    return $parts;
  }

  /**
   * Reads a type from the start of a docblock tag line.
   *
   * A type runs to the first whitespace outside brackets, so
   * "array{title: string, year: int} The albums." yields the shape and
   * leaves the description.
   *
   * @return array{string, string}
   *   The type and the rest of the line.
   */
  public static function takeFromLine(string $line): array {
    $depth = 0;
    $length = strlen($line);
    for ($i = 0; $i < $length; $i++) {
      $char = $line[$i];
      $depth += self::depthChange($char);
      if (ctype_space($char) && $depth === 0) {
        return [substr($line, 0, $i), trim(substr($line, $i))];
      }
    }
    return [$line, ''];
  }

}
