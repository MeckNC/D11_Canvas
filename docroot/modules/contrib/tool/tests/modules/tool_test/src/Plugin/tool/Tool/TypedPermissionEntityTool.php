<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\user\UserInterface;

/**
 * A typed tool with a permission and an entity operation, and no override.
 */
#[Tool(
  id: 'typed_permission_entity_tool',
  label: new TranslatableMarkup('Typed Permission Entity Tool'),
  description: new TranslatableMarkup('Reads the email address of an account.'),
  operation: ToolOperation::Read,
  permission: 'access content',
)]
final class TypedPermissionEntityTool extends ToolBase {

  /**
   * Reads the email address.
   *
   * @param \Drupal\user\UserInterface $account
   *   The account to read.
   *
   * @return string
   *   The email address.
   */
  public function __invoke(#[ToolEntityInput(op: 'view')] UserInterface $account): string {
    return (string) $account->getEmail();
  }

}
