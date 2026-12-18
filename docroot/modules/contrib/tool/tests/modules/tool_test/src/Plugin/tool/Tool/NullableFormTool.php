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
use Drupal\tool\TypedData\OutputDefinition;

/**
 * A test tool for the plugin forms with nullable inputs (#3583106).
 *
 * The title input is required and nullable. The summary input is optional
 * and nullable, with a default. The settings input is an optional map, so
 * the forms also render a map's property fields.
 */
#[Tool(
  id: 'nullable_form_tool',
  label: new TranslatableMarkup('Nullable form tool'),
  description: new TranslatableMarkup('A test tool for the plugin forms with nullable inputs.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'title' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Title'),
      description: new TranslatableMarkup('Required and nullable.'),
      nullable: TRUE,
    ),
    'summary' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Summary'),
      description: new TranslatableMarkup('Optional and nullable, with a default.'),
      required: FALSE,
      default_value: 'keep',
      nullable: TRUE,
    ),
    'settings' => new MapInputDefinition(
      label: new TranslatableMarkup('Settings'),
      description: new TranslatableMarkup('An optional map with one property.'),
      required: FALSE,
      property_definitions: [
        'color' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Color'),
          description: new TranslatableMarkup('An optional string property.'),
          required: FALSE,
        ),
      ],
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
final class NullableFormTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Nullable form tool executed.'),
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
