<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolInput;
use Drupal\tool\Attribute\ToolMethod;

/**
 * Puts #[ToolInput] on the method instead of a parameter. Not a service.
 */
final class InputOnMethodFixture {

  /**
   * Greets someone.
   */
  #[ToolMethod(id: 'fixture.greet', permission: 'access content')]
  #[ToolInput(description: 'Who to greet.')]
  public function greet(string $name): string {
    return $name;
  }

}
