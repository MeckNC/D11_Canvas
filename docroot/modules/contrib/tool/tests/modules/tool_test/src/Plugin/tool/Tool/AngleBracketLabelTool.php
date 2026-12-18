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

/**
 * A tool whose input label contains angle brackets.
 *
 * The label reaches the suggested config schema on the Tool Explorer view
 * page, which must show it as text.
 */
#[Tool(
  id: 'angle_bracket_label_tool',
  label: new TranslatableMarkup('Angle Bracket Label Tool'),
  description: new TranslatableMarkup('A test tool with angle brackets in an input label.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'fallback' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Fallback (<none>)'),
      description: new TranslatableMarkup('The value to use when nothing is set.'),
      required: FALSE,
    ),
  ],
)]
final class AngleBracketLabelTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Done.'));
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
