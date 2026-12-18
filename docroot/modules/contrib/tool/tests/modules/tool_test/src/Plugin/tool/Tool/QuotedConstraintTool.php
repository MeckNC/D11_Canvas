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
 * A test tool whose input constraint message holds quotes and an ampersand.
 *
 * It mirrors tool_belt's field name check, so a caller can check that the
 * message reaches it as plain text (#3583098).
 */
#[Tool(
  id: 'quoted_constraint_tool',
  label: new TranslatableMarkup('Quoted Constraint Tool'),
  description: new TranslatableMarkup('A test tool whose input constraint message contains quotes.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'field_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Field name'),
      description: new TranslatableMarkup('A field machine name.'),
      required: FALSE,
      constraints: ['Regex' => ['pattern' => '/^field_[a-z0-9_]+$/', 'message' => self::MESSAGE]],
    ),
  ],
)]
final class QuotedConstraintTool extends ToolBase {

  /**
   * The message the input's Regex constraint reports.
   */
  public const MESSAGE = 'Field name must start with "field_" & use only lowercase letters, digits and underscores.';

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Executed with field name: @field_name', ['@field_name' => $values['field_name'] ?? '']),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
