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
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedData\OutputDefinition;

/**
 * A test tool whose map inputs declare property defaults.
 *
 * The settings map has a property with a default, one without, a required
 * property with a default, a nested map whose property has a default, and a
 * nested map whose own default omits a property that has one. The variants
 * list and the regions map hold maps whose property has a default. The preset
 * and pinned maps read from their default and locked values, which omit a
 * property that has a default. The tool echoes every executable value back
 * through the received output, so tests can observe which defaults reached
 * doExecute() (#3583135).
 */
#[Tool(
  id: 'map_property_default_tool',
  label: new TranslatableMarkup('Map property default tool'),
  description: new TranslatableMarkup('A test tool whose map inputs declare property defaults.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'settings' => new MapInputDefinition(
      label: new TranslatableMarkup('Settings'),
      description: new TranslatableMarkup('Optional settings.'),
      required: FALSE,
      property_definitions: [
        'size' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Size'),
          description: new TranslatableMarkup('An optional property with a default.'),
          required: FALSE,
          default_value: 'medium',
        ),
        'color' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Color'),
          description: new TranslatableMarkup('An optional property without a default.'),
          required: FALSE,
        ),
        'title' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Title'),
          description: new TranslatableMarkup('A required property with a default.'),
          default_value: 'Untitled',
        ),
        'layout' => new MapInputDefinition(
          label: new TranslatableMarkup('Layout'),
          description: new TranslatableMarkup('An optional nested map.'),
          required: FALSE,
          property_definitions: [
            'columns' => new InputDefinition(
              data_type: 'integer',
              label: new TranslatableMarkup('Columns'),
              description: new TranslatableMarkup('An optional nested property with a default.'),
              required: FALSE,
              default_value: 2,
            ),
          ],
        ),
        'border' => new MapInputDefinition(
          label: new TranslatableMarkup('Border'),
          description: new TranslatableMarkup('An optional nested map with a default.'),
          required: FALSE,
          default_value: ['style' => 'dashed'],
          property_definitions: [
            'style' => new InputDefinition(
              data_type: 'string',
              label: new TranslatableMarkup('Style'),
              description: new TranslatableMarkup('An optional nested property with a default.'),
              required: FALSE,
              default_value: 'solid',
            ),
            'width' => new InputDefinition(
              data_type: 'integer',
              label: new TranslatableMarkup('Width'),
              description: new TranslatableMarkup('An optional nested property with a default.'),
              required: FALSE,
              default_value: 1,
            ),
          ],
        ),
      ],
    ),
    'variants' => new ListInputDefinition(
      label: new TranslatableMarkup('Variants'),
      description: new TranslatableMarkup('Optional list of variants.'),
      required: FALSE,
      item_definition: new MapInputDefinition(
        label: new TranslatableMarkup('Variant'),
        description: new TranslatableMarkup('A variant.'),
        property_definitions: [
          'sku' => new InputDefinition(
            data_type: 'string',
            label: new TranslatableMarkup('SKU'),
            description: new TranslatableMarkup('The variant SKU.'),
          ),
          'stock' => new InputDefinition(
            data_type: 'integer',
            label: new TranslatableMarkup('Stock'),
            description: new TranslatableMarkup('An optional item property with a default.'),
            required: FALSE,
            default_value: 0,
          ),
        ],
      ),
    ),
    'regions' => new MapInputDefinition(
      label: new TranslatableMarkup('Regions'),
      description: new TranslatableMarkup('Optional regions, keyed by machine name.'),
      required: FALSE,
      item_definition: new MapInputDefinition(
        label: new TranslatableMarkup('Region'),
        description: new TranslatableMarkup('A region.'),
        property_definitions: [
          'label' => new InputDefinition(
            data_type: 'string',
            label: new TranslatableMarkup('Label'),
            description: new TranslatableMarkup('The region label.'),
          ),
          'weight' => new InputDefinition(
            data_type: 'integer',
            label: new TranslatableMarkup('Weight'),
            description: new TranslatableMarkup('An optional item property with a default.'),
            required: FALSE,
            default_value: 0,
          ),
        ],
      ),
    ),
    'preset' => new MapInputDefinition(
      label: new TranslatableMarkup('Preset'),
      description: new TranslatableMarkup('An optional map whose default omits a property.'),
      required: FALSE,
      default_value: ['name' => 'basic'],
      property_definitions: [
        'name' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Name'),
          description: new TranslatableMarkup('The preset name.'),
          required: FALSE,
        ),
        'level' => new InputDefinition(
          data_type: 'integer',
          label: new TranslatableMarkup('Level'),
          description: new TranslatableMarkup('An optional property with a default.'),
          required: FALSE,
          default_value: 1,
        ),
      ],
    ),
    'pinned' => new MapInputDefinition(
      label: new TranslatableMarkup('Pinned'),
      description: new TranslatableMarkup('A locked map whose default omits a property.'),
      required: FALSE,
      default_value: ['name' => 'fixed'],
      property_definitions: [
        'name' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Name'),
          description: new TranslatableMarkup('The pinned name.'),
          required: FALSE,
        ),
        'level' => new InputDefinition(
          data_type: 'integer',
          label: new TranslatableMarkup('Level'),
          description: new TranslatableMarkup('An optional property with a default.'),
          required: FALSE,
          default_value: 1,
        ),
      ],
      locked: TRUE,
    ),
  ],
  output_definitions: [
    'received' => new OutputDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Received'),
      description: new TranslatableMarkup('Every executable value the tool received.'),
    ),
  ],
)]
final class MapPropertyDefaultTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Map property defaults executed.'),
      ['received' => $values],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
