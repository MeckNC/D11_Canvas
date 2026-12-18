<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\TypedData\Adapter;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\Element\Fieldset;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinitionInterface;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterBase;
use Drupal\tool\Attribute\TypedDataAdapter;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterTrait;

/**
 * Plugin implementation for handling multiple values (lists).
 *
 * @internal
 *   Adapter plugin; the adapter manager resolves it from a definition, and its
 *   element is reached through the adapter interface.
 */
#[TypedDataAdapter(
  id: 'list',
  label: new TranslatableMarkup('List'),
  description: new TranslatableMarkup('Adapter for handling multiple values in list data types.'),
// Higher priority for list items.
  weight: -10,
)]
final class ListAdapter extends TypedDataAdapterBase {
  use TypedDataAdapterTrait;

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    return $data_definition->getDataType() === 'list';
  }

  /**
   * {@inheritdoc}
   *
   * The list is a fieldset of rows: one item element per row, keyed by
   * delta, each followed by its "Remove" button, then "Add another item".
   * The rows are drawn in a #process callback, where the element's position
   * and the posted input are known: on a rebuild the rows are the ones
   * posted, as the buttons left them, not the value the form was first
   * built with.
   */
  public function buildElement(DataDefinitionInterface $definition, mixed $value, array $element = []): array {
    assert($definition instanceof ListDataDefinitionInterface);
    $element = $this->describeElement($definition, $element) + [
      '#type' => 'fieldset',
      '#tree' => TRUE,
      // Setting #process replaces the fieldset's own callbacks, so they are
      // repeated ahead of this one.
      '#process' => [
        [Fieldset::class, 'processGroup'],
        [Fieldset::class, 'processAjaxForm'],
        [$this, 'processList'],
      ],
      '#tool_list_definition' => $definition,
      '#tool_list_value' => static::rows($value),
    ];
    // A map item definition loses its property definitions when the form is
    // cached, so they travel beside the definition.
    // @see https://www.drupal.org/project/drupal/issues/3557455
    $item_definition = $definition->getItemDefinition();
    if ($item_definition instanceof MapDataDefinition) {
      $element['#tool_list_item_properties'] = $item_definition->getPropertyDefinitions();
    }
    return $element;
  }

  /**
   * Draws the rows and their buttons: the fieldset's #process callback.
   *
   * @param array $element
   *   The fieldset.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The complete form's state.
   * @param array $complete_form
   *   The complete form.
   *
   * @return array
   *   The fieldset, with its rows.
   */
  public function processList(array &$element, FormStateInterface $form_state, array &$complete_form): array {
    $definition = $this->getListDefinition($element);
    $item_definition = $definition->getItemDefinition();
    $item_adapter = $this->getAdapterInstance($item_definition, 'item');

    // The rows posted, as the buttons left them, win over the value the form
    // was first built with.
    $posted = NestedArray::getValue($form_state->getUserInput(), $element['#parents'], $exists);
    $rows = $exists && is_array($posted) ? static::postedRows($posted) : $element['#tool_list_value'];
    if (!$rows) {
      // One empty row to type into.
      $rows = [NULL];
    }
    $max = static::maximumRows($definition);
    if ($max !== NULL) {
      // A post that carries more rows than the Count allows is cut to the
      // bound before anything is drawn or read.
      $rows = array_slice($rows, 0, $max);
    }

    $id = Html::getId('tool-list-' . implode('-', $element['#array_parents']));
    $element['#prefix'] = '<div id="' . $id . '">' . ($element['#prefix'] ?? '');
    $element['#suffix'] = ($element['#suffix'] ?? '') . '</div>';
    $ajax = [
      'callback' => [static::class, 'rowsAjax'],
      'wrapper' => $id,
    ];
    foreach ($rows as $delta => $row) {
      // Each row posts a marker with it, so the rows are read by the markers
      // that come back, never by a count the post could forge into millions
      // of rows. A row that posts nothing of its own, such as an unchecked
      // checkbox, keeps its place by its marker.
      $element['present'][$delta] = [
        '#type' => 'hidden',
        '#default_value' => '1',
      ];
      $element[$delta] = $item_adapter->buildElement($item_definition, $row) + [
        '#weight' => 2 * $delta,
      ];
      $element['remove_' . $delta] = [
        '#type' => 'submit',
        '#value' => $this->t('Remove'),
        '#name' => $id . '-remove-' . $delta,
        '#submit' => [[static::class, 'removeRow']],
        '#ajax' => $ajax,
        // Nothing is judged: every value is still mid-edit.
        '#limit_validation_errors' => [],
        '#tool_list_delta' => $delta,
        '#weight' => 2 * $delta + 1,
      ];
    }
    if ($max === NULL || count($rows) < $max) {
      $element['add'] = [
        '#type' => 'submit',
        '#value' => $this->t('Add another item'),
        '#name' => $id . '-add',
        '#submit' => [[static::class, 'addRow']],
        '#ajax' => $ajax,
        '#limit_validation_errors' => [],
        '#weight' => 2 * count($rows),
      ];
    }
    return $element;
  }

  /**
   * Adds an empty row: the "Add another item" button's submit.
   *
   * @param array $form
   *   The complete form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function addRow(array &$form, FormStateInterface $form_state): void {
    static::rewriteRows($form_state, static fn (array $rows): array => [...$rows, NULL]);
  }

  /**
   * Takes one row out: its "Remove" button's submit.
   *
   * The rows after it move up one, in the posted input too, so the rebuilt
   * rows show the values that were typed into them.
   *
   * @param array $form
   *   The complete form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function removeRow(array &$form, FormStateInterface $form_state): void {
    $delta = $form_state->getTriggeringElement()['#tool_list_delta'] ?? NULL;
    if (!is_int($delta)) {
      return;
    }
    static::rewriteRows($form_state, static function (array $rows) use ($delta): array {
      unset($rows[$delta]);
      return array_values($rows);
    });
  }

  /**
   * Returns the list a button belongs to: the buttons' AJAX callback.
   *
   * @param array $form
   *   The complete form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The fieldset.
   */
  public static function rowsAjax(array &$form, FormStateInterface $form_state): array {
    $parents = array_slice($form_state->getTriggeringElement()['#array_parents'], 0, -1);
    return NestedArray::getValue($form, $parents);
  }

  /**
   * {@inheritdoc}
   *
   * Each row is read through the item's adapter, in the order drawn, and a
   * row left empty is dropped. The list is always an array, so an empty
   * list is a list, not nothing.
   */
  public function extractValue(DataDefinitionInterface $definition, array $element, mixed $submitted): mixed {
    assert($definition instanceof ListDataDefinitionInterface);
    $item_definition = $definition->getItemDefinition();
    $item_adapter = $this->getAdapterInstance($item_definition, 'item');
    $items = [];
    foreach (Element::children($element) as $delta) {
      if (!is_int($delta)) {
        continue;
      }
      $held = $item_adapter->extractValue($item_definition, $element[$delta], is_array($submitted) ? ($submitted[$delta] ?? NULL) : NULL);
      if ($held !== NULL && $held !== []) {
        $items[] = $held;
      }
    }
    return $items;
  }

  /**
   * Rewrites the posted rows of the list a button belongs to, and rebuilds.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param callable $rewrite
   *   Takes the posted rows, in order, and returns the new ones.
   */
  protected static function rewriteRows(FormStateInterface $form_state, callable $rewrite): void {
    $state = $form_state instanceof SubformStateInterface ? $form_state->getCompleteFormState() : $form_state;
    $parents = array_slice($state->getTriggeringElement()['#parents'] ?? [], 0, -1);
    $input = $state->getUserInput();
    $posted = NestedArray::getValue($input, $parents);
    $rows = $rewrite(is_array($posted) ? static::postedRows($posted) : []);
    NestedArray::setValue($input, $parents, $rows + ['present' => array_fill(0, count($rows), '1')], TRUE);
    $state->setUserInput($input);
    $state->setRebuild();
  }

  /**
   * Reads the rows a list posted, in order, as the buttons left them.
   *
   * A browser posts a marker for every row drawn, and a row that posts
   * nothing of its own (an unchecked checkbox) is read as NULL at its
   * delta. A post without markers, from a programmed submission, is read by
   * the deltas it carries. Either way the rows are bounded by what was
   * posted, so no posted number can inflate them.
   *
   * @param array $posted
   *   The posted subtree at the list's own position.
   *
   * @return array
   *   The rows, from zero.
   */
  protected static function postedRows(array $posted): array {
    if (!is_array($posted['present'] ?? NULL)) {
      return static::rows($posted);
    }
    $deltas = array_filter(array_keys($posted['present']), 'is_int');
    sort($deltas);
    $rows = [];
    foreach ($deltas as $delta) {
      $rows[] = $posted[$delta] ?? NULL;
    }
    return $rows;
  }

  /**
   * Reads a list's rows, in order, from a value or from posted input.
   *
   * @param mixed $value
   *   The list as held, or as its rows posted it, beside the buttons.
   *
   * @return array
   *   The rows, from zero.
   */
  protected static function rows(mixed $value): array {
    if (!is_array($value)) {
      return [];
    }
    $rows = [];
    foreach ($value as $delta => $row) {
      if (is_int($delta)) {
        $rows[] = $row;
      }
    }
    return $rows;
  }

  /**
   * Reads the most rows a list's Count constraint allows.
   *
   * @param \Drupal\Core\TypedData\ListDataDefinitionInterface $definition
   *   The list.
   *
   * @return int|null
   *   The most rows, or NULL for no maximum.
   */
  protected static function maximumRows(ListDataDefinitionInterface $definition): ?int {
    $count = $definition->getConstraints()['Count'] ?? NULL;
    if (!is_array($count)) {
      return is_numeric($count) ? (int) $count : NULL;
    }
    $max = $count['max'] ?? $count['exactly'] ?? NULL;
    return is_numeric($max) ? (int) $max : NULL;
  }

  /**
   * Returns the list definition an element was built for.
   *
   * @param array $element
   *   The fieldset.
   *
   * @return \Drupal\Core\TypedData\ListDataDefinitionInterface
   *   The definition, with a map item's property definitions restored.
   */
  protected function getListDefinition(array $element): ListDataDefinitionInterface {
    $definition = $element['#tool_list_definition'];
    $item_definition = $definition->getItemDefinition();
    if ($item_definition instanceof MapDataDefinition
      && !empty($element['#tool_list_item_properties'])
      && !$item_definition->getPropertyDefinitions()) {
      foreach ($element['#tool_list_item_properties'] as $name => $property_definition) {
        $item_definition->setPropertyDefinition($name, $property_definition);
      }
    }
    return $definition;
  }

  /**
   * {@inheritdoc}
   */
  public function getSchemaDefinition(DataDefinitionInterface $data_definition): array {
    $schema = parent::getSchemaDefinition($data_definition);
    $schema['type'] = 'sequence';

    /** @var \Drupal\Core\TypedData\ListDataDefinitionInterface $list_definition */
    $list_definition = $data_definition;
    $item_definition = $list_definition->getItemDefinition();

    $adapter = $this->getAdapterInstance($item_definition, 'sequence');
    $sequence_schema = $adapter->getSchemaDefinition($item_definition);

    // Add FullyValidatable constraint to the sequence item mapping.
    if ($sequence_schema['type'] === 'mapping' && !isset($sequence_schema['constraints']['FullyValidatable'])) {
      $sequence_schema['constraints']['FullyValidatable'] = [];
    }

    $schema['sequence'] = $sequence_schema;

    return $schema;
  }

  /**
   * {@inheritdoc}
   */
  public function getConfigurationFromData(TypedDataInterface $data): array {
    $value = $data->getValue();

    // If the value is NULL or empty array, store empty array.
    if ($value === NULL || (is_array($value) && empty($value))) {
      return ['value' => []];
    }

    // If it's not an array, store empty array.
    if (!is_array($value)) {
      return ['value' => []];
    }

    /** @var \Drupal\Core\TypedData\ListDataDefinitionInterface $list_definition */
    $list_definition = $data->getDataDefinition();
    $item_definition = $list_definition->getItemDefinition();
    $adapter = $this->getAdapterInstance($item_definition, 'list_item');

    // Convert each item using its adapter.
    $result = [];
    foreach ($value as $item_value) {
      // Create a temporary typed data object for the item.
      $item_data = $item_definition->getClass()::createInstance($item_definition);
      $item_data->setValue($item_value);

      // Use the adapter to get configuration.
      $item_config = $adapter->getConfigurationFromData($item_data);
      $config_value = $item_config['value'] ?? NULL;

      // Skip NULL or empty values.
      if ($config_value !== NULL && $config_value !== '') {
        $result[] = $config_value;
      }
    }

    return ['value' => $result];
  }

  /**
   * {@inheritdoc}
   */
  public function setDataFromConfiguration(TypedDataInterface $data, array $configuration): void {
    if (!isset($configuration['value'])) {
      return;
    }

    $config_value = $configuration['value'];

    // If NULL or empty, set empty array.
    if ($config_value === NULL || (is_array($config_value) && empty($config_value))) {
      $data->setValue([]);
      return;
    }

    // If it's not an array, set empty array.
    if (!is_array($config_value)) {
      $data->setValue([]);
      return;
    }

    /** @var \Drupal\Core\TypedData\ListDataDefinitionInterface $list_definition */
    $list_definition = $data->getDataDefinition();
    $item_definition = $list_definition->getItemDefinition();
    $adapter = $this->getAdapterInstance($item_definition, 'list_item_from_config');

    // Convert each config item back to runtime format.
    $result = [];
    foreach ($config_value as $item_config_value) {
      // Create a temporary typed data object for the item.
      $item_data = $item_definition->getClass()::createInstance($item_definition);

      // Use the adapter to load from configuration.
      $adapter->setDataFromConfiguration($item_data, ['value' => $item_config_value]);

      $runtime_value = $item_data->getValue();
      // Skip NULL or empty values.
      if ($runtime_value !== NULL && $runtime_value !== '') {
        $result[] = $runtime_value;
      }
    }

    $data->setValue($result);
  }

}
