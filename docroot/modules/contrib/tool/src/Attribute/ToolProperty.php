<?php

declare(strict_types=1);

namespace Drupal\tool\Attribute;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Marks a member of a value object for publication in a tool output.
 *
 * Belongs on the class, so every tool that returns it describes it the same
 * way. The attribute is inert until Tool API reflects it, so the class
 * carries no runtime dependency on the module. A ToolProperty with a name
 * is also accepted in #[ToolOutput(members: [...])], to refine a member of
 * a class you cannot annotate.
 *
 * Only marked members are published. A bare #[ToolProperty] publishes the
 * member as its PHP type says, described by its docblock; the arguments
 * refine what inference gets wrong, and $omit_when_null leaves the key out
 * of the published value when the member holds NULL. A mark goes on a
 * public property or on a public method that takes no required argument.
 * getX() and isX() drop the prefix in the output name; hasX() keeps it as
 * has_x.
 *
 * @code
 * final class Image {
 *
 *   #[ToolProperty]
 *   public function getTitle(): string {}
 *
 *   #[ToolProperty(data_type: 'uri', description: 'The image page, absolute.')]
 *   public function getUrl(): string {}
 *
 *   public function isLandscape(): bool {}
 *
 * }
 * @endcode
 *
 * @see \Drupal\tool\Tool\Method\ValueObject
 * @api
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class ToolProperty {

  /**
   * Constructs a ToolProperty attribute.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $description
   *   The description. Defaults to the docblock summary of the member.
   * @param string|null $name
   *   The property name in the output. Defaults to the property name, or the
   *   getter name without its prefix in snake case.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $label
   *   The label. Defaults to the name split into words.
   * @param string|null $data_type
   *   The typed data type, such as "uri" or "email", when the PHP type is
   *   too broad.
   * @param array<string, mixed>|null $constraints
   *   Validation constraints keyed by constraint name.
   * @param bool|null $multiple
   *   Whether the member holds a list of values.
   * @param string|null $media_type
   *   What the string contains, such as "text/html" or "text/markdown",
   *   published as the JSON Schema contentMediaType keyword.
   * @param bool $omit_when_null
   *   TRUE to leave the key out of the published value when the member is
   *   NULL, instead of publishing it as null. An absent key and a null are
   *   different facts to a JSON client, and this is how a value object says
   *   absent, the way a "key?:" entry in a documented shape does. The
   *   member's type must allow NULL.
   * @param mixed $example
   *   One value the member could publish, emitted as the JSON Schema
   *   "examples" keyword. For a member that holds a list, one item of that
   *   list.
   */
  public function __construct(
    public readonly TranslatableMarkup|string|null $description = NULL,
    public readonly ?string $name = NULL,
    public readonly TranslatableMarkup|string|null $label = NULL,
    public readonly ?string $data_type = NULL,
    public readonly ?array $constraints = NULL,
    public readonly ?bool $multiple = NULL,
    public readonly ?string $media_type = NULL,
    public readonly bool $omit_when_null = FALSE,
    public readonly mixed $example = NULL,
  ) {}

  /**
   * Returns this attribute with another one's non-null values layered on top.
   *
   * Used when #[ToolOutput(members: [...])] refines a member at the call site
   * over whatever the class declared.
   */
  public function overriddenBy(?ToolProperty $override): self {
    if ($override === NULL) {
      return $this;
    }
    return new self(
      $override->description ?? $this->description,
      $override->name ?? $this->name,
      $override->label ?? $this->label,
      $override->data_type ?? $this->data_type,
      $override->constraints ?? $this->constraints,
      $override->multiple ?? $this->multiple,
      $override->media_type ?? $this->media_type,
      $override->omit_when_null || $this->omit_when_null,
      $override->example ?? $this->example,
    );
  }

}
