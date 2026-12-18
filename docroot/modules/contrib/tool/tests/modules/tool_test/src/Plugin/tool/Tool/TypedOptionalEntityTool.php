<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\user\UserInterface;

/**
 * A typed tool whose only access rule is an operation on an optional entity.
 */
#[Tool(
  id: 'typed_optional_entity_tool',
  label: new TranslatableMarkup('Typed Optional Entity Tool'),
  description: new TranslatableMarkup('Reads the display name of an account, if one is given.'),
  operation: ToolOperation::Read,
)]
final class TypedOptionalEntityTool extends ToolBase {

  /**
   * Reads the display name.
   *
   * @param \Drupal\user\UserInterface|null $account
   *   The account to read.
   *
   * @return string
   *   The display name, or an empty string without an account.
   */
  public function __invoke(#[ToolEntityInput(op: 'view')] ?UserInterface $account = NULL): string {
    return (string) $account?->getDisplayName();
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $access = $this->entityInputAccess($values, $account);
    return $return_as_object ? $access : $access->isAllowed();
  }

}
