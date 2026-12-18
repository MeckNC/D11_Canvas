<?php

declare(strict_types=1);

namespace Drupal\tool\Handle;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\TypedData\ComplexDataDefinitionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinitionInterface;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\OutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;

/**
 * Handles entity handle upcasting/downcasting logic.
 *
 * This service provides reusable methods for resolving handles to entities
 * (input) and storing entities as handles (output). Connector modules
 * delegate to this after their own invoker checks.
 *
 * @internal
 *   Service behind the EntityHandleTransformSubscriber and the Drush commands;
 *   not a public API.
 */
final class EntityHandleTransformer {

  /**
   * Constructs an EntityHandleTransformer.
   *
   * @param \Drupal\tool\Handle\ToolHandleStoreInterface $handleStore
   *   The handle store service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected readonly ToolHandleStoreInterface $handleStore,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  /**
   * Resolves a handle to its stored value.
   *
   * If the value is a handle string, resolves it to a content entity. If not a
   * handle, returns the value as-is.
   *
   * @param mixed $value
   *   The input value (possibly a handle string).
   *
   * @return mixed
   *   The resolved value, or the original if not a handle.
   *
   * @throws \Drupal\tool\Handle\InvalidHandleException
   *   Thrown if the value has the handle prefix but is malformed.
   * @throws \Drupal\tool\Handle\UnexpectedHandleValueException
   *   Thrown if the handle resolves to a non-content-entity value.
   */
  public function resolveInput(mixed $value): mixed {
    if (!$this->handleStore->hasHandlePrefix($value)) {
      return $value;
    }
    if (!$this->handleStore->isHandle($value)) {
      throw new InvalidHandleException(sprintf(
        'The handle "%s" is not a valid handle.',
        $value,
      ));
    }

    $resolved = $this->handleStore->resolve($value);
    if (!$resolved instanceof ContentEntityInterface) {
      throw new UnexpectedHandleValueException(sprintf(
        'The handle "%s" does not reference a content entity.',
        $value,
      ));
    }

    return $resolved;
  }

  /**
   * Transforms an entity output value into a handle.
   *
   * If the value is a ContentEntityInterface, stores it and returns a
   * HandleTransformResult with the handle string and a hint. If not an
   * entity, returns NULL (no transformation needed).
   *
   * @param string $output_name
   *   The output key name.
   * @param mixed $value
   *   The output value.
   * @param bool $with_hint
   *   (optional) Whether to build the identity hint. Callers that aggregate
   *   their own hint (e.g. batch transforms) can pass FALSE to skip the hint
   *   construction and its label access check.
   *
   * @return \Drupal\tool\Handle\HandleTransformResult|null
   *   The transform result, or NULL if the value is not an entity.
   */
  public function transformOutput(string $output_name, mixed $value, bool $with_hint = TRUE): ?HandleTransformResult {
    if (!$value instanceof ContentEntityInterface) {
      return NULL;
    }

    $handle = $this->handleStore->store($value);

    if (!$with_hint) {
      return new HandleTransformResult($handle);
    }

    // Build a markdown-kv identity hint for LLM accuracy.
    $hint = "Output `{$output_name}` entity handle:\n";
    $hint .= $this->buildEntityHintLines($value, $handle);
    $hint .= 'Pass this handle to subsequent tool calls that accept entity inputs.';

    return new HandleTransformResult($handle, $hint);
  }

  /**
   * Builds the markdown-kv identity lines for one entity handle.
   *
   * Shared by the single-entity hint and batch hint builders so the per-entity
   * format cannot drift between them.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param string $handle
   *   The handle referencing the entity.
   *
   * @return string
   *   The identity lines, each terminated by a newline.
   */
  public function buildEntityHintLines(ContentEntityInterface $entity, string $handle): string {
    $hint = "- handle: `{$handle}`\n";
    $hint .= "  type: {$entity->getEntityTypeId()}\n";

    if ($entity->bundle() !== $entity->getEntityTypeId()) {
      $hint .= "  bundle: {$entity->bundle()}\n";
    }

    if ($entity->isNew()) {
      $hint .= "  status: new, unsaved\n";
    }
    else {
      $hint .= "  id: {$entity->id()}\n";
    }

    if ($entity->language()) {
      $hint .= "  language: {$entity->language()->getId()}\n";
    }

    $label = $this->getAccessibleLabel($entity);
    if ($label !== NULL) {
      $hint .= "  label: {$label}\n";
    }

    return $hint;
  }

  /**
   * Transforms an entity input definition to a string for schema.
   *
   * A content entity type becomes a string InputDefinition describing a
   * handle, and a config entity type one describing a machine name. Any
   * other definition returns NULL. The transform is local to the definition:
   * the normalizer dispatches the item of a list and each property of a map
   * on their own, so an entity becomes a handle wherever it sits, and a
   * definition without a label keeps none.
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition.
   *
   * @return \Drupal\tool\TypedData\InputDefinitionInterface|null
   *   The transformed definition, or NULL if not an entity type the
   *   transform covers.
   */
  public function transformInputDefinition(InputDefinitionInterface $definition): ?InputDefinitionInterface {
    if ($this->isConfigEntityDefinition($definition)) {
      $description = $this->appendHandleNote($definition, 'pass the machine name of the ' . substr($definition->getDataType(), strlen('entity:')));
    }
    elseif ($this->isContentEntityDefinition($definition)) {
      $description = $this->appendHandleNote($definition, 'pass a handle from a previous tool call');
    }
    else {
      return NULL;
    }

    return new InputDefinition(
      'string',
      $definition->getLabel() ?? '',
      // Passed as a plain string: wrapping in a TranslatableMarkup '@'
      // placeholder would HTML-escape it (apostrophes become &#039; in
      // LLM-facing schemas), and the fragments are already translated.
      $description,
      $definition->isRequired(),
    );
  }

  /**
   * Transforms an entity output definition to a string for schema.
   *
   * A content entity type becomes a string output definition describing a
   * handle, and a config entity type one describing a machine name. Any
   * other definition returns NULL. Like transformInputDefinition(), the
   * transform is local to the definition.
   *
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface $definition
   *   The output definition.
   *
   * @return \Drupal\tool\TypedData\OutputDefinitionInterface|null
   *   The transformed definition, or NULL if not an entity type the
   *   transform covers.
   */
  public function transformOutputDefinition(OutputDefinitionInterface $definition): ?OutputDefinitionInterface {
    if ($this->isConfigEntityDefinition($definition)) {
      $description = $this->appendHandleNote($definition, 'the machine name of the ' . substr($definition->getDataType(), strlen('entity:')));
    }
    elseif ($this->isContentEntityDefinition($definition)) {
      $description = $this->appendHandleNote($definition, 'returns a handle for use in subsequent tool calls');
    }
    else {
      return NULL;
    }

    return new OutputDefinition(
      'string',
      $definition->getLabel() ?? '',
      // Passed as a plain string: wrapping in a TranslatableMarkup '@'
      // placeholder would HTML-escape it (apostrophes become &#039; in
      // LLM-facing schemas), and the fragments are already translated.
      $description,
      $definition->isRequired(),
    );
  }

  /**
   * Appends the handle note to a definition's description.
   *
   * The label is left out on purpose: InputOutputDefinitionNormalizer prefixes
   * it when building the schema description, so including it here doubles it.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface|\Drupal\Core\Plugin\Context\ContextDefinitionInterface $definition
   *   The original definition.
   * @param string $note
   *   The handle note, without parentheses.
   *
   * @return string
   *   The original description followed by the parenthesized note.
   */
  private function appendHandleNote(DataDefinitionInterface|ContextDefinitionInterface $definition, string $note): string {
    $description = (string) $definition->getDescription();
    return ($description === '' ? '' : $description . ' ') . '(' . $note . ')';
  }

  /**
   * Determines whether a definition represents a specific config entity type.
   *
   * Config entities have no handles: their machine name is already a stable,
   * human-readable identifier, so that is what crosses the wire. The bare
   * "entity" type is not covered, since the type is needed to load by ID.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface|\Drupal\Core\Plugin\Context\ContextDefinitionInterface $definition
   *   The definition.
   *
   * @return bool
   *   TRUE if the definition is an "entity:TYPE" of a config entity type.
   */
  public function isConfigEntityDefinition(DataDefinitionInterface|ContextDefinitionInterface $definition): bool {
    $data_type = $definition->getDataType();
    if (!str_starts_with($data_type, 'entity:')) {
      return FALSE;
    }
    // Drop a bundle, as isContentEntityDefinition() does: the subscriber asks
    // this first for every entity input, and EntityTypeManager throws a
    // LogicException for a type ID such as "node:article".
    [$entity_type_id] = explode(':', substr($data_type, strlen('entity:')), 2);
    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id, FALSE);
    return $entity_type !== NULL && is_subclass_of($entity_type->getClass(), ConfigEntityInterface::class);
  }

  /**
   * Resolves a machine name to the config entity a definition expects.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface|\Drupal\Core\Plugin\Context\ContextDefinitionInterface $definition
   *   A config entity definition, as isConfigEntityDefinition() accepts.
   * @param mixed $value
   *   The input value: a machine name, or already an entity.
   *
   * @return mixed
   *   The loaded config entity, or the value untouched when it is not a
   *   string.
   *
   * @throws \Drupal\tool\Handle\MachineNameNotFoundException
   *   When no config entity of that type has the given machine name.
   */
  public function resolveConfigInput(DataDefinitionInterface|ContextDefinitionInterface $definition, mixed $value): mixed {
    if (!is_string($value)) {
      return $value;
    }
    $entity_type_id = substr($definition->getDataType(), strlen('entity:'));
    $entity = $this->entityTypeManager->getStorage($entity_type_id)->load($value);
    if ($entity === NULL) {
      throw new MachineNameNotFoundException(sprintf('No %s with the machine name "%s" exists.', $entity_type_id, $value));
    }
    return $entity;
  }

  /**
   * Transforms a config entity output into its machine name.
   *
   * @param string $output_name
   *   The output key name.
   * @param mixed $value
   *   The output value.
   *
   * @return \Drupal\tool\Handle\HandleTransformResult|null
   *   The machine name with a hint, or NULL when the value is not a config
   *   entity.
   */
  public function transformConfigOutput(string $output_name, mixed $value): ?HandleTransformResult {
    if (!$value instanceof ConfigEntityInterface) {
      return NULL;
    }
    $hint = sprintf('Output `%s` is the machine name of a %s. Pass it to tool inputs that take one.', $output_name, $value->getEntityTypeId());
    return new HandleTransformResult($value->id(), $hint);
  }

  /**
   * Determines whether a definition represents a content entity.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface|\Drupal\Core\Plugin\Context\ContextDefinitionInterface $definition
   *   The definition. The definition families satisfy the typed-data side
   *   (#3583017); core context definitions stay accepted for external
   *   callers.
   *
   * @return bool
   *   TRUE if the definition represents a content entity.
   */
  public function isContentEntityDefinition(DataDefinitionInterface|ContextDefinitionInterface $definition): bool {
    $data_type = $definition->getDataType();
    if ($data_type === 'entity') {
      return TRUE;
    }
    if (!str_starts_with($data_type, 'entity:')) {
      return FALSE;
    }

    // A bundle-qualified type such as "entity:node:article" names its entity
    // type first. EntityTypeManager::getDefinition() throws a LogicException
    // for an ID that still carries the bundle, whatever $exception_on_invalid
    // says, so the bundle is dropped before the lookup.
    [$entity_type_id] = explode(':', substr($data_type, strlen('entity:')), 2);
    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id, FALSE);
    return $entity_type !== NULL
      && is_subclass_of($entity_type->getClass(), ContentEntityInterface::class);
  }

  /**
   * Determines whether any of a tool's inputs takes a content entity.
   *
   * Such an input can only be supplied as a handle returned by an earlier
   * call, under an invoker with the EntitiesAsHandles capability. Kept apart
   * from hasContentEntityOutputs() so an invoker that learns to accept
   * entities another way (an entity ID, for example) can relax the input side
   * alone (#3582977). Locked inputs do not count: the caller never supplies
   * them.
   *
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition.
   *
   * @return bool
   *   TRUE when any input definition a caller supplies is or nests a content
   *   entity definition.
   */
  public function hasContentEntityInputs(ToolDefinition $definition): bool {
    foreach ($definition->getInputDefinitions() as $input_definition) {
      if ($this->containsContentEntityDefinition($input_definition)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Determines whether a tool requires a content entity input.
   *
   * Like hasContentEntityInputs(), but an optional input does not count: a
   * tool whose entity input may be left out can be called without a handle
   * from an earlier call, so it can start a chain (#3582977).
   *
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition.
   *
   * @return bool
   *   TRUE when any required input definition a caller supplies is or nests
   *   a content entity definition.
   */
  public function hasRequiredContentEntityInputs(ToolDefinition $definition): bool {
    foreach ($definition->getInputDefinitions() as $input_definition) {
      if ($input_definition->isRequired() && $this->containsContentEntityDefinition($input_definition)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Determines whether any of a tool's outputs returns a content entity.
   *
   * Under an invoker with the EntitiesAsHandles capability such an output
   * leaves the tool as a handle, which is only useful to a later call.
   *
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition.
   *
   * @return bool
   *   TRUE when any output definition is or nests a content entity
   *   definition.
   */
  public function hasContentEntityOutputs(ToolDefinition $definition): bool {
    foreach ($definition->getOutputDefinitions() as $output_definition) {
      if ($this->containsContentEntityDefinition($output_definition)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Determines whether a definition is or nests a content entity definition.
   *
   * Recurses into list item definitions and map property definitions, the two
   * shapes the definition families nest. An entity definition that is not a
   * content entity (a config entity, or an entity type the site does not
   * have) is not walked further: its property definitions describe entity
   * fields, not tool values.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface|\Drupal\Core\Plugin\Context\ContextDefinitionInterface $definition
   *   The definition to check.
   *
   * @return bool
   *   TRUE if the definition is or nests a content entity definition.
   */
  private function containsContentEntityDefinition(DataDefinitionInterface|ContextDefinitionInterface $definition): bool {
    if ($this->isContentEntityDefinition($definition)) {
      return TRUE;
    }
    $data_type = $definition->getDataType();
    if ($data_type === 'entity' || str_starts_with($data_type, 'entity:')) {
      return FALSE;
    }
    if ($definition instanceof ListDataDefinitionInterface) {
      $item_definition = $definition->getItemDefinition();
      return $item_definition instanceof DataDefinitionInterface
        && $this->containsContentEntityDefinition($item_definition);
    }
    if ($definition instanceof ComplexDataDefinitionInterface) {
      foreach ($definition->getPropertyDefinitions() as $property_definition) {
        if ($this->containsContentEntityDefinition($property_definition)) {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

  /**
   * Gets the entity label if the account may see it.
   *
   * The account must pass the entity's `view label` operation, as core asks
   * before it prints a label it does not otherwise show (an entity reference
   * label, an autocomplete value); handlers without a dedicated operation
   * answer it with `view`, so the title of an unpublished node stays hidden.
   * Where the label is read from a field, the account must also pass field
   * access on it, so a site that hides the field hides the label; JSON:API
   * checks both for a label-only resource as well. An entity type without a
   * label field, such as the user entity, has only the entity check.
   *
   * Handle hints are built while the tool runner has made the run-as account
   * the current user, so they omit the account. Drush prints after the run
   * and passes the account the tool ran as.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity to get the label from.
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   (optional) The account to check for; the current user by default.
   *
   * @return string|null
   *   The entity label, or NULL when it is empty or access is denied.
   */
  public function getAccessibleLabel(ContentEntityInterface $entity, ?AccountInterface $account = NULL): ?string {
    if (!$entity->access('view label', $account)) {
      return NULL;
    }
    $label_key = $entity->getEntityType()->getKey('label');
    if ($label_key && $entity->hasField($label_key) && !$entity->get($label_key)->access('view', $account)) {
      return NULL;
    }

    $label = $entity->label();
    return $label !== NULL && $label !== '' ? (string) $label : NULL;
  }

}
