<?php

namespace Drupal\tool\Tool;

use Drupal\Component\Plugin\Definition\DerivablePluginDefinitionInterface;
use Drupal\Component\Plugin\Definition\PluginDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Tool\Method\MethodSignature;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use Drupal\Component\Plugin\Exception\ContextException;

/**
 * Defines a tool plugin definition.
 *
 * @api
 */
class ToolDefinition extends PluginDefinition implements DerivablePluginDefinitionInterface {

  /**
   * The human-readable name.
   *
   * @var \Drupal\Core\StringTranslation\TranslatableMarkup
   */
  protected TranslatableMarkup $label;

  /**
   * A description of the tool.
   *
   * @var \Drupal\Core\StringTranslation\TranslatableMarkup
   */
  protected TranslatableMarkup $description;
  /**
   * The input definitions for this plugin definition.
   *
   * @var \Drupal\tool\TypedData\InputDefinitionInterface[]
   */
  protected array $inputDefinitions = [];

  /**
   * The output definitions for this plugin definition.
   *
   * @var \Drupal\tool\TypedData\OutputDefinitionInterface[]
   */
  protected array $outputDefinitions = [];

  /**
   * An array of form class names or FALSE, keyed by a string.
   *
   * @var array<string, string|false>
   */
  protected array $forms = [];

  /**
   * The permission an account must hold to run the tool, if any.
   *
   * A string in the syntax of a route's _permission requirement.
   *
   * @var string|null
   */
  protected ?string $permission = NULL;

  /**
   * Whether the tool is destructive and requires confirmation.
   *
   * NULL means the tool did not say; isDestructive() then answers from the
   * operation (#3583086).
   *
   * @var bool|null
   */
  protected ?bool $destructive = NULL;

  /**
   * Input definition refiners configuration for dynamic input refinement.
   *
   * @var array
   */
  protected array $inputDefinitionRefiners = [];

  /**
   * The operation type that defines the nature and expectations of the tool.
   *
   * @var \Drupal\tool\Tool\ToolOperation
   */
  protected ToolOperation $operation;

  /**
   * How to call the typed method behind this tool, when it has one.
   *
   * Set at discovery for service methods behind #[ToolMethod] and for
   * plugins that declare a public __invoke(); NULL for a plugin that
   * implements doExecute() itself.
   */
  protected ?MethodSignature $signature = NULL;

  /**
   * The name of the deriver of this tool definition, if any.
   *
   * @var string|null
   */
  protected string|null $deriver;

  /**
   * The icon reference for this tool, if any.
   *
   * A core Icon API full icon ID in the form "pack_id:icon_id". Stored
   * as-is; consumers resolve it through the icon pack manager where
   * available and treat an unresolvable reference as no icon.
   *
   * @var string|null
   */
  protected ?string $icon = NULL;

  /**
   * Constructs a new tool definition object.
   *
   * @param array $definition
   *   An array of values from the attribute.
   *
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   When input definition refiners reference non-existent input definitions.
   */
  public function __construct(array $definition) {
    if (isset($definition['input_definitions'])) {
      foreach ($definition['input_definitions'] as $name => $input_definition) {
        $this->addInputDefinition($name, $input_definition);
      }
      unset($definition['input_definitions']);
    }

    if (isset($definition['output_definitions'])) {
      foreach ($definition['output_definitions'] as $name => $output_definition) {
        $this->addOutputDefinition($name, $output_definition);
      }
      unset($definition['output_definitions']);
    }

    if (isset($definition['input_definition_refiners'])) {
      $this->setInputDefinitionRefiners($definition['input_definition_refiners']);
      unset($definition['input_definition_refiners']);
    }

    foreach ($definition as $property => $value) {
      $this->set($property, $value);
    }
  }

  /**
   * Gets any arbitrary property.
   *
   * @param string $property
   *   The property to retrieve.
   *
   * @return mixed
   *   The value for that property, or NULL if the property does not exist.
   */
  public function get(string $property): mixed {
    // isset() semantics: declared-but-uninitialized typed properties (e.g. a
    // definition without a 'deriver') must return NULL, not throw.
    return $this->{$property} ?? NULL;
  }

  /**
   * Sets a value to an arbitrary property.
   *
   * @param string $property
   *   The property to use for the value.
   * @param mixed $value
   *   The value to set.
   *
   * @return $this
   *   The current instance.
   */
  public function set(string $property, mixed $value): static {
    if (property_exists($this, $property)) {
      $this->{$property} = $value;
    }
    return $this;
  }

  /**
   * Checks if an input definition exists.
   *
   * @param string $name
   *   The name of the input definition.
   *
   * @return bool
   *   TRUE if the input definition exists, FALSE otherwise.
   */
  public function hasInputDefinition(string $name): bool {
    return array_key_exists($name, $this->inputDefinitions);
  }

  /**
   * Gets input definitions.
   *
   * @param bool $include_locked
   *   Whether to include locked inputs.
   *
   * @return \Drupal\tool\TypedData\InputDefinitionInterface[]
   *   An array of input definitions keyed by their names.
   */
  public function getInputDefinitions(bool $include_locked = FALSE): array {
    if ($include_locked) {
      return $this->inputDefinitions;
    }
    return array_filter($this->inputDefinitions, function ($definition) {
      return !$definition->isLocked();
    });
  }

  /**
   * Gets a specific input definition by name.
   *
   * @param string $name
   *   The name of the input definition.
   *
   * @return \Drupal\tool\TypedData\InputDefinitionInterface
   *   The input definition object.
   *
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   If the input definition does not exist.
   */
  public function getInputDefinition(string $name): InputDefinitionInterface {
    if ($this->hasInputDefinition($name)) {
      return $this->inputDefinitions[$name];
    }
    throw new ContextException($this->id() . " does not define a '$name' input");
  }

  /**
   * Adds a new input definition.
   *
   * @param string $name
   *   The name of the input definition.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition object.
   *
   * @return $this
   *   The current instance for chaining.
   */
  public function addInputDefinition(string $name, InputDefinitionInterface $definition): static {
    $this->inputDefinitions[$name] = $definition;
    return $this;
  }

  /**
   * Removes an input definition by name.
   *
   * @param string $name
   *   The name of the input definition to remove.
   *
   * @return $this
   *   The current instance for chaining.
   */
  public function removeInputDefinition(string $name): static {
    unset($this->inputDefinitions[$name]);
    return $this;
  }

  /**
   * Checks if a specific output context definition exists by name.
   *
   * @param string $name
   *   The name of the output context.
   *
   * @return bool
   *   TRUE if the context definition exists, FALSE otherwise.
   */
  public function hasOutputDefinition(string $name): bool {
    return array_key_exists($name, $this->outputDefinitions);
  }

  /**
   * Gets the definitions of all output contexts.
   *
   * @return \Drupal\tool\TypedData\OutputDefinitionInterface[]
   *   An array of output definitions keyed by their names.
   */
  public function getOutputDefinitions(): array {
    return $this->outputDefinitions;
  }

  /**
   * Gets the definition of a specific output context by name.
   *
   * @param string $name
   *   The name of the output context.
   *
   * @return \Drupal\tool\TypedData\OutputDefinitionInterface
   *   The output definition object.
   *
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   If the output definition does not exist.
   */
  public function getOutputDefinition(string $name): OutputDefinitionInterface {
    if ($this->hasOutputDefinition($name)) {
      return $this->outputDefinitions[$name];
    }
    throw new ContextException($this->id() . " does not define a '$name' output");
  }

  /**
   * Adds a new output context definition.
   *
   * @param string $name
   *   The name of the output context.
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface $definition
   *   The output definition object.
   *
   * @return $this
   *   The current instance for chaining.
   */
  public function addOutputDefinition(string $name, OutputDefinitionInterface $definition): static {
    $this->outputDefinitions[$name] = $definition;
    return $this;
  }

  /**
   * Removes a specific output context definition by name.
   *
   * @param string $name
   *   The name of the output context.
   *
   * @return $this
   *   The current instance for chaining.
   */
  public function removeOutputDefinition(string $name): static {
    unset($this->outputDefinitions[$name]);
    return $this;
  }

  /**
   * Gets the signature of the typed method behind this tool, if any.
   *
   * @internal
   *   Set by discovery and read at execution; MethodSignature is not a
   *   public API.
   */
  public function getSignature(): ?MethodSignature {
    return $this->signature;
  }

  /**
   * Sets the signature of the typed method behind this tool.
   *
   * @return $this
   *
   * @internal
   *   Set by discovery and read at execution; MethodSignature is not a
   *   public API.
   */
  public function setSignature(?MethodSignature $signature): static {
    $this->signature = $signature;
    return $this;
  }

  /**
   * Gets the human-readable name of the tool definition.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The human-readable name of the tool definition.
   */
  public function getLabel(): TranslatableMarkup {
    return $this->label;
  }

  /**
   * Sets the human-readable name of the tool definition.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The human-readable name of the tool definition.
   *
   * @return $this
   */
  public function setLabel(TranslatableMarkup $label): static {
    $this->label = $label;
    return $this;
  }

  /**
   * Gets the description of the tool definition.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The description of the tool definition.
   */
  public function getDescription(): TranslatableMarkup {
    return $this->description;
  }

  /**
   * Sets the description of the tool definition.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   The description of the tool definition.
   *
   * @return $this
   */
  public function setDescription(TranslatableMarkup $description): static {
    $this->description = $description;
    return $this;
  }

  /**
   * Gets the icon reference for this tool.
   *
   * @return string|null
   *   The core Icon API full icon ID ("pack_id:icon_id"), or NULL when the
   *   tool declares no icon.
   */
  public function getIcon(): ?string {
    return $this->icon;
  }

  /**
   * {@inheritdoc}
   */
  public function getDeriver(): ?string {
    if (empty($this->deriver)) {
      return NULL;
    }
    return $this->deriver;
  }

  /**
   * {@inheritdoc}
   */
  public function setDeriver($deriver): static {
    $this->deriver = $deriver;
    return $this;
  }

  /**
   * Gets the forms for this tool definition.
   *
   * @return array<string, string|false>
   *   An array of form class names or FALSE, keyed by a string.
   */
  public function getForms(): array {
    return $this->forms;
  }

  /**
   * Gets a specific form class name by its.
   */
  public function getForm(string $name): ?string {
    return $this->forms[$name] ?? NULL;
  }

  /**
   * Sets the forms for this tool definition.
   *
   * @param array<string, string|false> $forms
   *   An array of form class names or FALSE, keyed by a string.
   *
   * @return $this
   */
  public function setForms(array $forms): static {
    $this->forms = $forms;
    return $this;
  }

  /**
   * Adds a form to this tool definition.
   *
   * @param string $name
   *   The form name.
   * @param string $form_class
   *   The form class name.
   *
   * @return $this
   *   The current instance.
   */
  public function addForm(string $name, string $form_class): static {
    $this->forms[$name] = $form_class;
    return $this;
  }

  /**
   * Removes a form from this tool definition.
   *
   * @param string $name
   *   The form name to remove.
   *
   * @return $this
   */
  public function removeForm(string $name): static {
    unset($this->forms[$name]);
    return $this;
  }

  /**
   * Gets the permission an account must hold to run this tool.
   *
   * @return string|null
   *   The permission, in the syntax of a route's _permission requirement, or
   *   NULL when the tool declares no permission gate.
   */
  public function getPermission(): ?string {
    return $this->permission === '' ? NULL : $this->permission;
  }

  /**
   * Sets the permission an account must hold to run this tool.
   *
   * @param string|null $permission
   *   The permission, in the syntax of a route's _permission requirement, or
   *   NULL to declare no permission gate. An empty string means no permission
   *   gate and is stored as NULL.
   *
   * @return $this
   */
  public function setPermission(?string $permission): static {
    $this->permission = $permission === '' ? NULL : $permission;
    return $this;
  }

  /**
   * Gets whether this tool is destructive.
   *
   * A tool that declared nothing is destructive when its operation modifies
   * state (Write, Trigger) and not otherwise: an undeclared write tool is
   * treated the way MCP treats a tool without a destructive hint, rather than
   * advertised as only adding data (#3583086).
   *
   * @return bool
   *   TRUE if the tool is destructive and requires confirmation.
   */
  public function isDestructive(): bool {
    return $this->destructive ?? $this->getOperation()->isModifying();
  }

  /**
   * Sets whether this tool is destructive.
   *
   * @param bool|null $destructive
   *   TRUE if the tool is destructive and requires confirmation, FALSE if it
   *   is not, NULL to leave it to the operation.
   *
   * @return $this
   */
  public function setDestructive(?bool $destructive): static {
    $this->destructive = $destructive;
    return $this;
  }

  /**
   * Gets input definition refiners.
   *
   * @return array<string, array<string>>
   *   An array of input definition refiners.
   */
  public function getInputDefinitionRefiners(): array {
    return $this->inputDefinitionRefiners;
  }

  /**
   * Sets the input definition refiners configuration.
   *
   * @param array<string, array<string>> $input_definition_refiners
   *   The input definition refiners configuration array.
   *
   * @return $this
   *   The current instance for method chaining.
   *
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   When input definition refiners reference non-existent input definitions.
   */
  public function setInputDefinitionRefiners(array $input_definition_refiners): static {
    // Validate that all referenced inputs exist in input definitions.
    foreach ($input_definition_refiners as $input_name => $dependencies) {
      if (!$this->hasInputDefinition($input_name)) {
        throw new ContextException("Input definition refiner references non-existent input definition '{$input_name}'");
      }
      foreach ($dependencies as $dependency) {
        if (!$this->hasInputDefinition($dependency)) {
          throw new ContextException("Input definition refiner for '{$input_name}' references non-existent dependency '{$dependency}'");
        }
      }
    }

    $this->inputDefinitionRefiners = $input_definition_refiners;
    return $this;
  }

  /**
   * Gets input definition refiners for a specific input.
   *
   * @param string $input_name
   *   The input name to get input definition refiners for.
   *
   * @return string[]|null
   *   The array of input dependencies for the given input, or NULL if none.
   */
  public function getInputDefinitionRefiner(string $input_name): ?array {
    return $this->inputDefinitionRefiners[$input_name] ?? NULL;
  }

  /**
   * Adds an input definition refiner for a specific input.
   *
   * @param string $input_name
   *   The input name to add an input definition refiner for.
   * @param string[] $dependencies
   *   The array of input dependencies.
   *
   * @return $this
   *
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   When input definition refiners reference non-existent input definitions.
   */
  public function addInputDefinitionRefiner(string $input_name, array $dependencies): static {
    // Validate that the input and its dependencies exist.
    if (!$this->hasInputDefinition($input_name)) {
      throw new ContextException("Input definition refiner references non-existent input definition '{$input_name}'");
    }
    foreach ($dependencies as $dependency) {
      if (!$this->hasInputDefinition($dependency)) {
        throw new ContextException("Input definition refiner for '{$input_name}' references non-existent dependency '{$dependency}'");
      }
    }

    $this->inputDefinitionRefiners[$input_name] = $dependencies;
    return $this;
  }

  /**
   * Removes an input definition refiner for a specific input.
   *
   * @param string $input_name
   *   The input name to remove the input definition refiner for.
   *
   * @return $this
   *   The current instance.
   */
  public function removeInputDefinitionRefiner(string $input_name): static {
    unset($this->inputDefinitionRefiners[$input_name]);
    return $this;
  }

  /**
   * Gets the operation type for this tool.
   *
   * @return \Drupal\tool\Tool\ToolOperation
   *   The operation type that defines the nature and expectations of the tool.
   */
  public function getOperation(): ToolOperation {
    return $this->operation ?? ToolOperation::Transform;
  }

  /**
   * Sets the operation type for this tool.
   *
   * @param \Drupal\tool\Tool\ToolOperation $operation
   *   The operation type that defines the nature and expectations of the tool.
   *
   * @return $this
   */
  public function setOperation(ToolOperation $operation): static {
    $this->operation = $operation;
    return $this;
  }

}
