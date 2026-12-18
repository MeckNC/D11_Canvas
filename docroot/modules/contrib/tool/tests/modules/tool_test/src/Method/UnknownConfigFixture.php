<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;

/**
 * Names a config object with no schema. Not registered as a service.
 */
final class UnknownConfigFixture {

  /**
   * Reads config nobody defined.
   */
  #[ToolMethod(id: 'fixture.read', permission: 'access content')]
  #[ToolOutput(name: 'values', config: 'tool_test.no_such_config')]
  public function read(): array {
    return [];
  }

}
