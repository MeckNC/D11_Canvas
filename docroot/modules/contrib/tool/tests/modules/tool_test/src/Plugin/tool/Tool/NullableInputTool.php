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
 * A test tool whose inputs tell null from "not given" (#3583106).
 *
 * The summary input is optional and nullable with a default, so leaving it
 * out keeps the default and sending null clears it. The title input is
 * required and nullable. The heading input is required and nullable with a
 * default, so null still reaches the tool instead of the default. The
 * fallback input is optional with a default and not nullable, as every input
 * was before the flag. The label input is nullable but declares NotBlank,
 * which turns the flag off. The limit input is an optional nullable integer
 * with a default. The settings map has an optional property with a
 * default and an optional nullable property. The filter map has a required
 * nullable property. The tags list has nullable items, the names list does
 * not. The tool echoes every executable value back through the received
 * output.
 */
#[Tool(
  id: 'nullable_input_tool',
  label: new TranslatableMarkup('Nullable input tool'),
  description: new TranslatableMarkup('A test tool whose inputs tell null from not given.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'summary' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Summary'),
      description: new TranslatableMarkup('Optional and nullable, with a default.'),
      required: FALSE,
      default_value: 'keep',
      nullable: TRUE,
    ),
    'title' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Title'),
      description: new TranslatableMarkup('Required and nullable.'),
      nullable: TRUE,
    ),
    'heading' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Heading'),
      description: new TranslatableMarkup('Required and nullable, with a default.'),
      default_value: 'Heading',
      nullable: TRUE,
    ),
    'fallback' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Fallback'),
      description: new TranslatableMarkup('Optional with a default, not nullable.'),
      required: FALSE,
      default_value: 'fallback',
    ),
    'label' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Label'),
      description: new TranslatableMarkup('Optional and nullable, with a default, but NotBlank.'),
      required: FALSE,
      default_value: 'Label',
      constraints: ['NotBlank' => []],
      nullable: TRUE,
    ),
    'limit' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Limit'),
      description: new TranslatableMarkup('Optional and nullable, with a default.'),
      required: FALSE,
      default_value: 10,
      nullable: TRUE,
    ),
    'settings' => new MapInputDefinition(
      label: new TranslatableMarkup('Settings'),
      description: new TranslatableMarkup('Optional settings.'),
      required: FALSE,
      property_definitions: [
        'color' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Color'),
          description: new TranslatableMarkup('Optional with a default, not nullable.'),
          required: FALSE,
          default_value: 'blue',
        ),
        'note' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Note'),
          description: new TranslatableMarkup('Optional and nullable.'),
          required: FALSE,
          nullable: TRUE,
        ),
      ],
    ),
    'filter' => new MapInputDefinition(
      label: new TranslatableMarkup('Filter'),
      description: new TranslatableMarkup('Optional filter.'),
      required: FALSE,
      property_definitions: [
        'status' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Status'),
          description: new TranslatableMarkup('Required and nullable.'),
          nullable: TRUE,
        ),
      ],
    ),
    'tags' => new ListInputDefinition(
      label: new TranslatableMarkup('Tags'),
      description: new TranslatableMarkup('Optional list with nullable items.'),
      required: FALSE,
      item_definition: new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Tag'),
        description: new TranslatableMarkup('A tag, or null.'),
        nullable: TRUE,
      ),
    ),
    'names' => new ListInputDefinition(
      label: new TranslatableMarkup('Names'),
      description: new TranslatableMarkup('Optional list whose items are not nullable.'),
      required: FALSE,
      item_definition: new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Name'),
        description: new TranslatableMarkup('A name.'),
      ),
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
final class NullableInputTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Nullable inputs executed.'),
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
