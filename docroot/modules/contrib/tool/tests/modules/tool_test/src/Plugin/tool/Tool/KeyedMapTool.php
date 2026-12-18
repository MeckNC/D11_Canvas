<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;

/**
 * A test tool whose maps hold items under keys they do not declare.
 *
 * The bundles map is shaped like target_bundles, a sequence keyed by bundle
 * ID. The weights map also declares a property beside its items. The
 * changed output holds a date in storage format keyed from zero, so its item
 * is transformed and the map is still sent as an object (#3583070).
 */
#[Tool(
  id: 'keyed_map_tool',
  label: new TranslatableMarkup('Keyed Map Tool'),
  description: new TranslatableMarkup('A test tool with maps keyed by name.'),
  operation: ToolOperation::Transform,
  input_definitions: [
    'bundles' => new MapInputDefinition(
      label: new TranslatableMarkup('Bundles'),
      description: new TranslatableMarkup('The bundle IDs, keyed by bundle ID.'),
      item_definition: new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Bundle'),
        description: new TranslatableMarkup('A bundle ID.'),
      ),
    ),
    'weights' => new MapInputDefinition(
      label: new TranslatableMarkup('Weights'),
      description: new TranslatableMarkup('A weight per name, and whether to sort by them.'),
      required: FALSE,
      property_definitions: [
        'sort' => new InputDefinition(
          data_type: 'boolean',
          label: new TranslatableMarkup('Sort'),
          description: new TranslatableMarkup('Whether to sort by weight.'),
          required: FALSE,
        ),
      ],
      item_definition: new InputDefinition(
        data_type: 'integer',
        label: new TranslatableMarkup('Weight'),
        description: new TranslatableMarkup('The weight of one name.'),
      ),
    ),
  ],
  output_definitions: [
    'bundles' => new MapOutputDefinition(
      label: new TranslatableMarkup('Bundles'),
      description: new TranslatableMarkup('The bundle IDs, keyed by bundle ID.'),
      item_definition: new OutputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Bundle'),
        description: new TranslatableMarkup('A bundle ID.'),
      ),
    ),
    'weights' => new MapOutputDefinition(
      label: new TranslatableMarkup('Weights'),
      description: new TranslatableMarkup('A weight per name.'),
      required: FALSE,
      item_definition: new OutputDefinition(
        data_type: 'integer',
        label: new TranslatableMarkup('Weight'),
        description: new TranslatableMarkup('The weight of one name.'),
      ),
    ),
    'labels' => new MapOutputDefinition(
      label: new TranslatableMarkup('Labels'),
      description: new TranslatableMarkup('A label per bundle ID, left out when a bundle has none.'),
      required: FALSE,
      item_definition: new OutputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Label'),
        description: new TranslatableMarkup('The label of one bundle.'),
        required: FALSE,
      ),
    ),
    'changed' => new MapOutputDefinition(
      label: new TranslatableMarkup('Changed'),
      description: new TranslatableMarkup('When each revision changed, keyed from zero.'),
      item_definition: new OutputDefinition(
        data_type: 'datetime_iso8601',
        label: new TranslatableMarkup('Changed'),
        description: new TranslatableMarkup('When one revision changed.'),
        constraints: ['DateTime' => []],
      ),
    ),
  ],
)]
final class KeyedMapTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $weights = $values['weights'] ?? [];
    unset($weights['sort']);
    return ExecutableResult::success(
      new TranslatableMarkup('Maps reported.'),
      [
        'bundles' => $values['bundles'],
        'weights' => $weights,
        'labels' => ['article' => 'Article', 'page' => NULL],
        'changed' => ['2026-08-01T12:35:07'],
      ],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
