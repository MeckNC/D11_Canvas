<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\ToolOperation;

/**
 * A service that another service decorates.
 */
class Greeter implements GreeterInterface {

  /**
   * {@inheritdoc}
   */
  #[ToolMethod(id: 'tool_test.greeter.greet', operation: ToolOperation::Read, permission: 'access content')]
  public function greet(string $name): string {
    return "Hello, $name!";
  }

}
