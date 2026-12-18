<?php

declare(strict_types=1);

namespace Drupal\tool\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinitionRefinerInterface;

/**
 * The tool attribute.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class Tool extends Plugin {

  /**
   * Constructs a new Tool instance.
   *
   * @param string $id
   *   The plugin ID. There are some implementation bugs that make the plugin
   *   available only if the ID follows a specific pattern. It must be either
   *   identical to group or prefixed with the group. E.g. if the group is
   *   "foo" the ID must be either "foo" or "foo:bar".
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The human-readable name of the plugin.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   A brief description of the plugin.
   * @param \Drupal\tool\Tool\ToolOperation $operation
   *   The operation type that defines the nature and expectations
   *    of the tool.
   * @param bool|null $destructive
   *   (optional) Whether the tool is destructive, so callers confirm before
   *   running it. NULL, the default, leaves it undeclared: a Write or Trigger
   *   tool then counts as destructive, which is what MCP clients assume of a
   *   tool that says nothing, and a Read tool does not. A tool that only adds
   *   data declares FALSE.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface[] $input_definitions
   *   (optional) An array of context definitions describing the context.
   * @param array|null $input_definition_refiners
   *   (optional) Input definition refiners configuration for dynamic input
   *    refinement.
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface[] $output_definitions
   *   (optional) An array of output definitions describing what the tool
   *   returns, keyed by output name.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   * @param array<string, string|false> $forms
   *   (optional) An array of form class names or FALSE, keyed by a string.
   * @param string|null $icon
   *   (optional) An icon representing the tool, as a core Icon API full icon
   *   ID in the form "pack_id:icon_id". The reference is stored as-is:
   *   consumers resolve it through the icon pack manager where available
   *   (Drupal 11.1+) and must treat an unresolvable reference as no icon.
   *   Derivers may set the "icon" definition property per derivative.
   * @param string|null $permission
   *   (optional) The permission an account must hold to run the tool, in the
   *   syntax of a route's _permission requirement: names joined with "," are
   *   all required, and of names joined with "+" any one is enough. The two
   *   operators cannot be combined in one string: a part still holding a "+"
   *   after the split on "," names a permission that does not exist, which
   *   denies every ordinary account. A tool using ToolBase's default
   *   checkAccess() needs only this declaration to define its access rule;
   *   overrides can impose additional restrictions. NULL or an empty string
   *   means no declared permission, so the tool must override checkAccess()
   *   to grant access. Input validation still applies in either case.
   */
  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup $label,
    public readonly TranslatableMarkup $description,
    public readonly ToolOperation $operation,
    public readonly ?bool $destructive = NULL,
    public readonly ?array $input_definitions = [],
    public readonly ?array $input_definition_refiners = [],
    public readonly ?array $output_definitions = [],
    public readonly ?string $deriver = NULL,
    public readonly ?array $forms = [],
    public readonly ?string $icon = NULL,
    public readonly ?string $permission = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function get(): ToolDefinition {
    $definition_array = parent::get();

    // If input definition refiners are specified, assert that the plugin class
    // implements InputDefinitionRefinerInterface.
    if (!empty($this->input_definition_refiners) && isset($definition_array['class'])) {
      $class = $definition_array['class'];
      if (!is_subclass_of($class, InputDefinitionRefinerInterface::class)) {
        throw new \InvalidArgumentException(
          "Plugin class '{$class}' must implement InputDefinitionRefinerInterface when input_definition_refiners are defined."
        );
      }
    }

    return new ToolDefinition($definition_array);
  }

}
