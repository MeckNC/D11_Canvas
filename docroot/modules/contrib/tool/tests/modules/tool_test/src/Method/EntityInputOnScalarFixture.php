<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Attribute\ToolMethod;

/**
 * Puts #[ToolEntityInput] on a string. Not registered as a service.
 */
final class EntityInputOnScalarFixture {

  /**
   * Greets a name as if it were an entity.
   */
  #[ToolMethod(id: 'fixture.greet', permission: 'access content')]
  public function greet(#[ToolEntityInput(op: 'view')] string $name): void {
  }

}
