<?php

declare(strict_types=1);

namespace Drupal\tool\Attribute;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Tool\ToolOperation;

/**
 * Exposes a public method of a container service as a tool.
 *
 * Put the attribute on a method of any class registered as a service, or on
 * the class itself when the service is invokable: the attribute then applies
 * to __invoke(). Every tool sets its own ID. Tool API builds the input
 * definitions from the method parameters, their types, their defaults, and
 * the docblock, and builds the output definition from the return type. Use
 * #[ToolInput] on a parameter and #[ToolOutput] on the method when an
 * inferred definition needs to be narrowed, renamed, or described differently.
 *
 * Access is not inferred. Every method must declare at least one of:
 * - $permission, checked against the calling account,
 * - #[ToolEntityInput(op: ...)] on a required, single entity parameter. Every
 *   entity parameter carries the attribute, but an optional or list one can
 *   be left empty and skip the check, so it does not count on its own,
 * - $access, a public method on the same service that receives the resolved
 *   input values, the account, and the nullable invoker, and returns an
 *   AccessResultInterface.
 * All declared checks must pass.
 *
 * @code
 * #[ToolMethod(
 *   id: 'album.add_track',
 *   description: 'Adds a track to an album.',
 *   operation: ToolOperation::Write,
 *   permission: 'access content',
 * )]
 * public function addTrack(
 *   #[ToolEntityInput(op: 'update')]
 *   NodeInterface $album,
 *   #[ToolEntityInput(op: 'view')]
 *   MediaInterface $track,
 *   int $position = 0,
 * ) {}
 * @endcode
 *
 * @see \Drupal\tool\Attribute\ToolInput
 * @see \Drupal\tool\Attribute\ToolEntityInput
 * @see \Drupal\tool\Attribute\ToolOutput
 * @see \Drupal\tool\Tool\Method\MethodToolDefinitionBuilder
 * @api
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_CLASS)]
final class ToolMethod {

  /**
   * Constructs a ToolMethod attribute.
   *
   * @param string|null $id
   *   The tool plugin ID. Required: agent and workflow configuration refer
   *   to tools by ID, so it is not derived from the service ID or method
   *   name, which can change in a refactor. Nullable only so that a missing
   *   ID is reported by discovery rather than as a PHP error.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $label
   *   The human-readable name. Defaults to the method name split into words.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $description
   *   What the tool does. Defaults to the docblock summary of the method, or
   *   of the interface method it implements.
   * @param \Drupal\tool\Tool\ToolOperation $operation
   *   The nature of the operation. Defaults to Write, the most conservative
   *   choice, because a method with side effects that is described as Read
   *   would be retried freely by callers.
   * @param bool|null $destructive
   *   Whether callers should confirm before running the tool. NULL, the
   *   default, leaves it undeclared: a Write or Trigger tool then counts as
   *   destructive, which is what MCP clients assume of a tool that says
   *   nothing, and a Read tool does not. A method that only adds data
   *   declares FALSE.
   * @param string|null $permission
   *   The permission the calling account must hold, with the same syntax
   *   and meaning as the permission on #[Tool]: names joined with "," are all
   *   required, and of names joined with "+" any one is enough.
   * @param string|null $access
   *   The name of a public method on the same service that decides access. It
   *   is called with the resolved input values keyed by parameter name, the
   *   account, and the tool's invoker (\Drupal\tool\Tool\Invoker or NULL when
   *   none was set), and must return an AccessResultInterface. The callback
   *   may omit the third parameter when it does not need the invoker.
   */
  public function __construct(
    public readonly ?string $id = NULL,
    public readonly TranslatableMarkup|string|null $label = NULL,
    public readonly TranslatableMarkup|string|null $description = NULL,
    public readonly ToolOperation $operation = ToolOperation::Write,
    public readonly ?bool $destructive = NULL,
    public readonly ?string $permission = NULL,
    public readonly ?string $access = NULL,
  ) {
    if ($id !== NULL && !preg_match('/^[a-z0-9_.:-]+$/', $id)) {
      throw new InvalidPluginDefinitionException($id, sprintf("'%s' is not a valid tool ID. Use lowercase letters, digits, and the characters . _ : -", $id));
    }
  }

}
