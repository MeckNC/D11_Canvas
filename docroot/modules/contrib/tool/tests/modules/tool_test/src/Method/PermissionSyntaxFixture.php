<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\ToolOperation;

/**
 * Methods with route-style permission strings. Not registered as a service.
 */
final class PermissionSyntaxFixture {

  /**
   * Runs for an account holding either test permission.
   */
  #[ToolMethod(id: 'fixture.either_permission', operation: ToolOperation::Read, permission: 'operate test tools+audit test tools')]
  public function either(): void {
  }

  /**
   * Declares a permission string that mixes both operators.
   */
  #[ToolMethod(id: 'fixture.mixed_permission', operation: ToolOperation::Read, permission: 'access content,operate test tools+audit test tools')]
  public function mixed(): void {
  }

}
