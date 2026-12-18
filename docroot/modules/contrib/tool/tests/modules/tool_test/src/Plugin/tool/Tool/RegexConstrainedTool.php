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
 * A tool with a single non-required, Regex-constrained input.
 *
 * Minimal on purpose: it has no other required inputs, so a form test can
 * submit an invalid value for 'code' without also having to satisfy
 * unrelated required inputs.
 */
#[Tool(
  id: 'regex_constrained_tool',
  label: new TranslatableMarkup('Regex Constrained Tool'),
  description: new TranslatableMarkup('A test tool with a single pattern-constrained input.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'code' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Code'),
      description: new TranslatableMarkup('A pattern-constrained string input.'),
      required: FALSE,
      constraints: ['Regex' => ['pattern' => '/^[a-z]{3}-\d{2}$/']],
    ),
  ],
)]
final class RegexConstrainedTool extends ToolBase {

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
