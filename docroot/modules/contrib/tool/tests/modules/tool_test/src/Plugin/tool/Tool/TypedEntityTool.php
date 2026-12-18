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
 * A typed tool whose only access rule is the entity operation it declares.
 */
#[Tool(
  id: 'typed_entity_tool',
  label: new TranslatableMarkup('Typed Entity Tool'),
  description: new TranslatableMarkup('Reads the display name of an account.'),
  operation: ToolOperation::Read,
)]
final class TypedEntityTool extends ToolBase {

  /**
   * Reads the display name.
   *
   * @param \Drupal\user\UserInterface $account
   *   The account to read.
   *
   * @return string
   *   The display name.
   */
  public function __invoke(#[ToolEntityInput(op: 'view')] UserInterface $account): string {
    return (string) $account->getDisplayName();
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $access = $this->entityInputAccess($values, $account);
    return $return_as_object ? $access : $access->isAllowed();
  }

}
