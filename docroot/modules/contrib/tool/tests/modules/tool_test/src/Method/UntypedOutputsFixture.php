<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;

/**
 * Declares several outputs without types. Not registered as a service.
 */
final class UntypedOutputsFixture {

  /**
   * Splits a name.
   */
  #[ToolMethod(id: 'fixture.split', permission: 'access content')]
  #[ToolOutput(name: 'first', data_type: 'string')]
  #[ToolOutput(name: 'last')]
  public function split(string $name): array {
    return ['first' => $name, 'last' => $name];
  }

}
