<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Marks a protected method as a tool. Not registered as a service.
 */
final class NonPublicMethodFixture {

  /**
   * Cannot be called from outside the class.
   */
  #[ToolMethod(id: 'fixture.hidden', permission: 'access content')]
  protected function hidden(): string {
    return 'hidden';
  }

}
