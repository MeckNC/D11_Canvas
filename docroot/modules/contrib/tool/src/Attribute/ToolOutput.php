<?php

declare(strict_types=1);

namespace Drupal\tool\Attribute;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\TypedData\OutputDefinitionInterface;

/**
 * Describes an output of a #[ToolMethod].
 *
 * Goes on the method, or on the class next to a class-level #[ToolMethod].
 *
 * A tool result is always an array of values keyed by output name. A method
 * without this attribute publishes its return value as the single output
 * "result", typed from the return type or the docblock @return. One
 * #[ToolOutput] renames or refines that single output; the return value is
 * still published as is. Two or more declare several outputs, and the method
 * must then return an array keyed by their names.
 *
 * A documented return shape, "array{total: int, results: Image[]}", is
 * already several outputs, one per key. There a #[ToolOutput] names a key
 * and refines it, and a name that is not a key fails discovery.
 *
 * @code
 * #[ToolMethod(id: 'album.summarize', operation: ToolOperation::Read, permission: 'access content')]
 * #[ToolOutput(name: 'count', data_type: 'integer', description: 'How many tracks.')]
 * #[ToolOutput(name: 'titles', data_type: 'string', multiple: TRUE, description: 'Track titles.')]
 * public function summarize(#[ToolEntityInput(op: 'view')] NodeInterface $album): array {
 *   return ['count' => 12, 'titles' => [...]];
 * }
 * @endcode
 *
 * @see \Drupal\tool\Attribute\ToolMethod
 * @see \Drupal\tool\Attribute\ToolInput
 * @api
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final class ToolOutput {

  /**
   * Constructs a ToolOutput attribute.
   *
   * @param string $name
   *   The output name.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $description
   *   The output description. Defaults to the docblock @return text when this
   *   is the only output.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $label
   *   The output label. Defaults to the name split into words.
   * @param string|null $data_type
   *   The typed data type. Inferred from the return type when this is the
   *   only output; required otherwise, unless $definition is given.
   * @param bool|null $multiple
   *   Whether the output is a list of values.
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface|null $definition
   *   A complete output definition. When set, the other properties except
   *   $name are ignored.
   * @param string|null $config
   *   A config object name such as "system.site". The output is described
   *   from the config schema, and the method may return the config object
   *   itself or its array of values.
   * @param array<int|string, string|\Drupal\tool\Attribute\ToolProperty|array<int|string, mixed>> $members
   *   For a value object output, the members to publish, in this order, and
   *   nothing else. A string names a member; what the member holds is
   *   declared on the class with #[ToolProperty]. A ToolProperty with a
   *   name refines the member here instead, for a class you cannot
   *   annotate. A member name as a key selects the members of a nested
   *   value object the same way, so 'documents' => ['uri', 'problems']
   *   publishes only those two members of each document. A name that is not
   *   a member fails discovery, and so does a list on an output that is not
   *   a value object or a list of them. For a list of value objects the
   *   allowlist applies to each item.
   * @param string|null $media_type
   *   What a string output contains, such as "text/html", published as the
   *   JSON Schema contentMediaType keyword.
   * @param mixed $example
   *   One value the output could publish, emitted as the JSON Schema
   *   "examples" keyword. For an output that is a list, one item of that
   *   list.
   */
  public function __construct(
    public readonly string $name = 'result',
    public readonly TranslatableMarkup|string|null $description = NULL,
    public readonly TranslatableMarkup|string|null $label = NULL,
    public readonly ?string $data_type = NULL,
    public readonly ?bool $multiple = NULL,
    public readonly ?OutputDefinitionInterface $definition = NULL,
    public readonly ?string $config = NULL,
    public readonly array $members = [],
    public readonly ?string $media_type = NULL,
    public readonly mixed $example = NULL,
  ) {
    if (trim($name) === '') {
      throw new InvalidPluginDefinitionException('', 'ToolOutput needs a non-empty name.');
    }
  }

}
