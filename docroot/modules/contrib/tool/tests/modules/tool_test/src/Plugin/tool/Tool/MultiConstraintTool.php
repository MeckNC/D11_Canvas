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
 * A tool with a single input that carries two failing constraints.
 *
 * Minimal on purpose: it has no other required inputs, so a form test can
 * submit a single value that violates both the Regex and Length constraints
 * on 'code' at once, to check that every violation is surfaced and not just
 * the first one.
 */
#[Tool(
  id: 'multi_constraint_tool',
  label: new TranslatableMarkup('Multi Constraint Tool'),
  description: new TranslatableMarkup('A test tool with a doubly-constrained input.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'code' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Code'),
      description: new TranslatableMarkup('A pattern- and length-constrained string input.'),
      required: FALSE,
      constraints: [
        'Regex' => ['pattern' => '/^[a-z]{3}-\d{2}$/'],
        'Length' => ['min' => 4],
      ],
    ),
  ],
)]
final class MultiConstraintTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Executed with code: @code', ['@code' => $values['code'] ?? '']),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
