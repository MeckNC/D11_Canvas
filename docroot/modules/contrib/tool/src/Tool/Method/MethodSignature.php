<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

/**
 * What a tool needs to know about the typed method it calls.
 *
 * Built once at discovery from the method's reflection and attributes, and
 * carried on the plugin definition so execution never reflects again. Shared
 * by service methods behind #[ToolMethod] and plugin classes that declare
 * __invoke(), which call the same kind of method in the same way.
 *
 * @internal
 *   Carried on ToolDefinition for execution; built only by discovery.
 */
final class MethodSignature {

  /**
   * Constructs a MethodSignature.
   *
   * @param string[] $parameters
   *   Parameter names in declaration order, so values map onto arguments.
   * @param array<string, class-string> $argumentConverters
   *   Classes to convert input values into before the call, keyed by input.
   *   An enum class converts through from() or its case names; a DateTime
   *   class is constructed from the datetime string. A list input converts
   *   each item.
   * @param string|null $outputName
   *   The output the return value is published under, or NULL for void.
   * @param bool $returnsOutputMap
   *   Whether the method returns an array keyed by declared output names.
   * @param array<string, string> $entityAccess
   *   Entity access operations keyed by input name, from #[ToolEntityInput].
   * @param array<string, array<int|string, mixed>> $outputMembers
   *   For outputs that publish a value object, the members to publish, keyed
   *   by output name, from #[ToolOutput(members: ...)]: member names, or
   *   member names keyed to a nested selection. An output not listed
   *   publishes every member.
   * @param array<string, string[]> $omittedWhenNull
   *   Members a ToolProperty in that list marks omit_when_null, keyed by
   *   output name. Members the class itself marks are read from the class
   *   when the value is published.
   * @param string[] $nullableWithoutDefault
   *   Parameters that accept NULL but have no default. An input left NULL is
   *   passed to these as NULL, since leaving the argument out is an error.
   * @param array<string, 'int'|'float'|'string'|'bool'> $scalarTypes
   *   The native scalar type of each parameter that has one. Validation
   *   accepts values PHP would juggle, such as TRUE for a string, and the
   *   call is made under strict types, so values are cast to these first.
   * @param bool $normalizesResult
   *   Whether a returned ExecutableResult's outputs are normalized, because
   *   "@return ExecutableResult<T>" documents them.
   */
  public function __construct(
    public readonly array $parameters,
    public readonly array $argumentConverters = [],
    public readonly ?string $outputName = NULL,
    public readonly bool $returnsOutputMap = FALSE,
    public readonly array $entityAccess = [],
    public readonly array $outputMembers = [],
    public readonly array $omittedWhenNull = [],
    public readonly array $nullableWithoutDefault = [],
    public readonly array $scalarTypes = [],
    public readonly bool $normalizesResult = FALSE,
  ) {}

}
