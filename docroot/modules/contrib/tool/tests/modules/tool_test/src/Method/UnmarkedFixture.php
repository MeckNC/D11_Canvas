<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\ToolOperation;

/**
 * Returns a class that marks no member. Not registered as a service.
 */
final class UnmarkedFixture {

  /**
   * Gets the current session.
   */
  #[ToolMethod(id: 'fixture.session', operation: ToolOperation::Read, permission: 'access content')]
  public function session(): UnmarkedSession {
    return new UnmarkedSession('abc');
  }

}
