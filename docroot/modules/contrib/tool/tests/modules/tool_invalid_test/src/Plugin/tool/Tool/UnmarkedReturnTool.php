<?php

declare(strict_types=1);

namespace Drupal\tool_invalid_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool_test\Method\UnmarkedSession;

/**
 * A typed tool returning a class that marks no member, so it cannot be built.
 */
#[Tool(
  id: 'unmarked_return_tool',
  label: new TranslatableMarkup('Unmarked Return Tool'),
  description: new TranslatableMarkup('Returns the current session.'),
  operation: ToolOperation::Read,
)]
final class UnmarkedReturnTool extends ToolBase {

  /**
   * Returns the current session.
   */
  public function __invoke(): UnmarkedSession {
    return new UnmarkedSession('abc');
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
