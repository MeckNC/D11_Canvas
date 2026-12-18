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

/**
 * A test tool that denies access with a reason that looks like markup.
 *
 * The reason is plain text holding a tag-like word and an entity, so a
 * caller can check that neither is stripped nor decoded on the way out.
 */
#[Tool(
  id: 'locked_tool',
  label: new TranslatableMarkup('Locked Tool'),
  description: new TranslatableMarkup('A tool whose access check always denies with a literal reason.'),
  operation: ToolOperation::Transform,
)]
final class LockedTool extends ToolBase {

  /**
   * The reason the access check gives.
   */
  public const REASON = 'About <us> &amp; "team" is locked.';

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('This should never execute.'),
      [],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $forbidden = AccessResult::forbidden(self::REASON);
    return $return_as_object ? $forbidden : FALSE;
  }

}
