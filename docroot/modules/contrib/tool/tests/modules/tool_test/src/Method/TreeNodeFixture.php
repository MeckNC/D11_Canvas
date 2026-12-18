<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\ToolOperation;

/**
 * Returns a value object that refers to itself. Not registered as a service.
 */
final class TreeNodeFixture {

  /**
   * Returns the root node.
   */
  #[ToolMethod(id: 'fixture.root', operation: ToolOperation::Read, permission: 'access content')]
  public function root(): TreeNode {
    return new TreeNode('root');
  }

}
