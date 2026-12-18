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
use Drupal\tool\TypedData\OutputDefinition;

/**
 * Test tool with flat scalar inputs for form submissions.
 *
 * Its single 'received' output lets tests observe what doExecute() was
 * given when the tool runs from a form.
 */
#[Tool(
  id: 'form_values_tool',
  label: new TranslatableMarkup('Form Values Tool'),
  description: new TranslatableMarkup('A test tool with flat inputs for form submissions.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'count' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Count'),
      description: new TranslatableMarkup('A required integer input.'),
    ),
    'ratio' => new InputDefinition(
      data_type: 'float',
      label: new TranslatableMarkup('Ratio'),
      description: new TranslatableMarkup('An optional float input.'),
      required: FALSE,
    ),
    'enabled' => new InputDefinition(
      data_type: 'boolean',
      label: new TranslatableMarkup('Enabled'),
      description: new TranslatableMarkup('An optional boolean input.'),
      required: FALSE,
    ),
    'limit' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Limit'),
      description: new TranslatableMarkup('An optional integer input with a default.'),
      required: FALSE,
      default_value: 3,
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
final class FormValuesTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Done.'), ['received' => $values]);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
