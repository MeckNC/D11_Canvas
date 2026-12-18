<?php

declare(strict_types=1);

namespace Drupal\tool_invalid_test\Plugin\tool\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\user\UserInterface;

/**
 * A typed tool whose entity input names no operation, so it cannot be built.
 */
#[Tool(
  id: 'empty_operation_tool',
  label: new TranslatableMarkup('Empty Operation Tool'),
  description: new TranslatableMarkup('Reads the name of an account.'),
  operation: ToolOperation::Read,
  permission: 'access content',
)]
final class EmptyOperationTool extends ToolBase {

  /**
   * Reads the name of an account.
   *
   * @param \Drupal\user\UserInterface $account
   *   The account.
   */
  public function __invoke(#[ToolEntityInput(op: '')] UserInterface $account): string {
    return (string) $account->getAccountName();
  }

}
