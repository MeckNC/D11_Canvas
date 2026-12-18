<?php

declare(strict_types=1);

namespace Drupal\tool_invalid_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\user\UserInterface;

/**
 * A typed tool whose access() override would skip its entity operation.
 */
#[Tool(
  id: 'entity_access_override_tool',
  label: new TranslatableMarkup('Entity Access Override Tool'),
  description: new TranslatableMarkup('Reads the email of an account.'),
  operation: ToolOperation::Read,
)]
final class EntityAccessOverrideTool extends ToolBase {

  /**
   * Reads the email.
   *
   * @param \Drupal\user\UserInterface $account
   *   The account to read.
   *
   * @return string
   *   The email.
   */
  public function __invoke(#[ToolEntityInput(op: 'update')] UserInterface $account): string {
    return (string) $account->getEmail();
  }

  /**
   * {@inheritdoc}
   */
  public function access(?AccountInterface $account = NULL, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
