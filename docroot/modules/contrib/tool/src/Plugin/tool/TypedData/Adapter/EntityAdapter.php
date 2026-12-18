<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\TypedData\Adapter;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Element\EntityAutocomplete;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\TypedData\EntityDataDefinitionInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\Element\Fieldset;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterBase;
use Drupal\tool\Attribute\TypedDataAdapter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Plugin implementation of the data_type_adapter.
 *
 * @internal
 *   Adapter plugin; the adapter manager resolves it from a definition, and its
 *   element is reached through the adapter interface.
 */
#[TypedDataAdapter(
  id: 'entity',
  label: new TranslatableMarkup('Entity'),
  description: new TranslatableMarkup('Entity input for entity data types.'),
)]
final class EntityAdapter extends TypedDataAdapterBase implements ContainerFactoryPluginInterface {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    return in_array($data_definition->getDataType(), ['entity'], TRUE) || $data_definition instanceof EntityDataDefinitionInterface;
  }

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * The element is a fieldset under the definition's label holding an
   * entity type select and an autocomplete for one entity of that type. The
   * inputs are drawn in a #process callback, where the element's position
   * and the posted type are known: switching the type rebuilds the
   * autocomplete for it.
   */
  public function buildElement(DataDefinitionInterface $definition, mixed $value, array $element = []): array {
    $element = $this->describeElement($definition, $element) + [
      '#type' => 'fieldset',
      '#tree' => TRUE,
      // Setting #process replaces the fieldset's own callbacks, so they are
      // repeated ahead of this one.
      '#process' => [
        [Fieldset::class, 'processGroup'],
        [Fieldset::class, 'processAjaxForm'],
        [$this, 'processEntity'],
      ],
      '#tool_entity_definition' => $definition,
      '#tool_entity_value' => $value instanceof EntityInterface ? $value : $this->loadEntity($definition, $value),
    ];
    // The autocomplete is the input that must be filled, not the legend.
    unset($element['#required']);
    return $element;
  }

  /**
   * Loads the entity a value names, when the value is an entity ID.
   *
   * A stored value or a declared default can be an entity ID (#3583053).
   * The element only offers content entity types, so a config entity gives
   * NULL, as do an ID that does not load and any other value.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition the element is built for.
   * @param mixed $value
   *   The value, when it is not an entity.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface|null
   *   The entity, or NULL.
   */
  private function loadEntity(DataDefinitionInterface $definition, mixed $value): ?ContentEntityInterface {
    if ((!is_int($value) && !is_string($value)) || !$definition instanceof EntityDataDefinitionInterface) {
      return NULL;
    }
    $entity_type_id = $definition->getEntityTypeId();
    if ($entity_type_id === NULL) {
      return NULL;
    }
    $entity = $this->entityTypeManager->getStorage($entity_type_id)->load($value);
    return $entity instanceof ContentEntityInterface ? $entity : NULL;
  }

  /**
   * Draws the type select and the autocomplete: the #process callback.
   *
   * @param array $element
   *   The fieldset.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The complete form's state.
   * @param array $complete_form
   *   The complete form.
   *
   * @return array
   *   The fieldset, with its inputs.
   */
  public function processEntity(array &$element, FormStateInterface $form_state, array &$complete_form): array {
    /** @var \Drupal\Core\TypedData\DataDefinitionInterface $definition */
    $definition = $element['#tool_entity_definition'];
    /** @var \Drupal\Core\Entity\EntityInterface|null $entity */
    $entity = $element['#tool_entity_value'];
    $options = [];
    foreach ($this->entityTypeManager->getDefinitions() as $entity_type_id => $entity_type) {
      if ($entity_type->getClass() && is_subclass_of($entity_type->getClass(), ContentEntityInterface::class)) {
        $options[$entity_type_id] = $entity_type->getLabel();
      }
    }
    if (!$options) {
      $element['entity_id'] = [
        '#type' => 'item',
        '#markup' => $this->t('No content entity types are installed.'),
      ];
      return $element;
    }

    // The type the form holds: the one posted on a rebuild, else the
    // entity's own, else the first offered. The posted input is read rather
    // than the values, which on an AJAX rebuild are the previous build's. A
    // read-only input takes no input at all, as Form API takes none for its
    // disabled elements, so a posted type cannot retype or empty it.
    $posted = $definition->isReadOnly()
      ? NULL
      : NestedArray::getValue($form_state->getUserInput(), [...$element['#parents'], 'entity_type_id']);
    $target_type = is_string($posted) && isset($options[$posted])
      ? $posted
      : ($entity?->getEntityTypeId() ?? array_key_first($options));
    $id = Html::getId('tool-entity-' . implode('-', $element['#array_parents']));

    $element['entity_type_id'] = [
      '#type' => 'select',
      '#title' => $this->t('Entity type'),
      '#options' => $options,
      '#default_value' => $target_type,
      '#disabled' => $definition->isReadOnly(),
      '#ajax' => [
        'callback' => [static::class, 'entityTypeAjax'],
        'wrapper' => $id,
        'trigger_as' => [
          'name' => $id . '-set',
        ],
      ],
    ];
    $element['entity_type_id_save'] = [
      '#type' => 'submit',
      '#value' => $this->t('Set'),
      '#name' => $id . '-set',
      '#submit' => [[static::class, 'setEntityType']],
      '#ajax' => [
        'callback' => [static::class, 'entityTypeAjax'],
        'wrapper' => $id,
        'method' => 'replaceWith',
      ],
      '#limit_validation_errors' => [[...$element['#parents'], 'entity_type_id']],
      '#attributes' => [
        'class' => ['js-hide'],
      ],
    ];
    $element['entity_id'] = [
      '#type' => 'entity_autocomplete',
      '#target_type' => $target_type,
      '#title' => $this->t('Select @type entity', ['@type' => $options[$target_type]]),
      // An entity of another type is not shown as the choice for this one.
      '#default_value' => $entity?->getEntityTypeId() === $target_type ? $entity : NULL,
      '#required' => $definition->isRequired(),
      '#disabled' => $definition->isReadOnly(),
      '#prefix' => '<div id="' . $id . '">',
      '#suffix' => '</div>',
    ];
    return $element;
  }

  /**
   * Rebuilds the autocomplete for the posted type: the hidden submit.
   *
   * What was typed into the autocomplete named an entity of the type
   * before, so it is discarded from the posted input too.
   *
   * @param array $form
   *   The complete form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function setEntityType(array &$form, FormStateInterface $form_state): void {
    $state = $form_state instanceof SubformStateInterface ? $form_state->getCompleteFormState() : $form_state;
    $parents = array_slice($state->getTriggeringElement()['#parents'] ?? [], 0, -1);
    $input = $state->getUserInput();
    NestedArray::setValue($input, [...$parents, 'entity_id'], '', TRUE);
    $state->setUserInput($input);
    $state->setRebuild();
  }

  /**
   * Returns the autocomplete of the fieldset a button belongs to.
   *
   * @param array $form
   *   The complete form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The autocomplete element.
   */
  public static function entityTypeAjax(array &$form, FormStateInterface $form_state): array {
    $parents = array_slice($form_state->getTriggeringElement()['#array_parents'], 0, -1);
    return NestedArray::getValue($form, [...$parents, 'entity_id']);
  }

  /**
   * {@inheritdoc}
   */
  public function extractValue(DataDefinitionInterface $definition, array $element, mixed $submitted): mixed {
    if (!is_array($submitted)) {
      return NULL;
    }
    $entity_type_id = $submitted['entity_type_id'] ?? NULL;
    $entity_id = $submitted['entity_id'] ?? NULL;
    if (!is_string($entity_type_id) || $entity_type_id === '' || $entity_id === NULL || $entity_id === '') {
      return NULL;
    }
    if (is_string($entity_id)) {
      // Before the autocomplete's own validation ran, the value is still
      // the "Label (id)" text typed into it.
      $entity_id = EntityAutocomplete::extractEntityIdFromAutocompleteInput($entity_id) ?? $entity_id;
    }
    try {
      return $this->entityTypeManager->getStorage($entity_type_id)->load($entity_id);
    }
    catch (InvalidPluginDefinitionException | PluginNotFoundException) {
      return NULL;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function errorElement(array $element, ConstraintViolationInterface $violation): array {
    return $element['entity_id'] ?? $element;
  }

  /**
   * {@inheritdoc}
   */
  public function getConfigurationFromData(TypedDataInterface $data): array {
    $value = $data->getValue();

    // Convert entity objects to config-safe array format.
    if ($value instanceof ContentEntityInterface) {
      return [
        'value' => [
          'entity_type_id' => $value->getEntityTypeId(),
          'entity_id' => (int) $value->id(),
        ],
      ];
    }

    // NULL or other values.
    return ['value' => $value];
  }

  /**
   * {@inheritdoc}
   */
  public function setDataFromConfiguration(TypedDataInterface $data, array $configuration): void {
    if (!isset($configuration['value'])) {
      return;
    }

    $config_value = $configuration['value'];

    // If it's already an entity, use it directly.
    if ($config_value instanceof ContentEntityInterface) {
      $data->setValue($config_value);
      return;
    }

    // If it's an array with entity_type_id and entity_id, load the entity.
    if (is_array($config_value) && isset($config_value['entity_type_id'], $config_value['entity_id'])) {
      $entity = $this->entityTypeManager->getStorage($config_value['entity_type_id'])->load($config_value['entity_id']);
      $data->setValue($entity);
      return;
    }

    // Fallback: set NULL.
    $data->setValue(NULL);
  }

  /**
   * {@inheritdoc}
   */
  public function getSchemaDefinition(DataDefinitionInterface $data_definition): array {
    $schema = [
      'type' => 'mapping',
    ];

    $label = $data_definition->getLabel();
    if ($label) {
      $schema['label'] = (string) $label;
    }

    // Define the structure for entity references with separate type and id.
    $schema['mapping'] = [
      'entity_type_id' => [
        'type' => 'string',
        'label' => 'Entity type',
        'constraints' => [
          'NotNull' => [],
        ],
      ],
      'entity_id' => [
        'type' => 'integer',
        'label' => 'Entity ID',
        'constraints' => [
          'NotNull' => [],
        ],
      ],
    ];

    // Add validation constraints based on the data definition.
    if ($data_definition->isRequired()) {
      $schema['constraints']['NotNull'] = [];
    }
    else {
      $schema['nullable'] = TRUE;
    }

    return $schema;
  }

}
