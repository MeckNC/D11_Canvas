<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * A method with a parameter type that cannot be inferred. Not a service.
 */
final class UnknownTypeFixture {

  /**
   * Takes a list of things.
   *
   * @param array $things
   *   The things.
   */
  #[ToolMethod(id: 'fixture.take', permission: 'access content')]
  public function take(array $things): void {
  }

}
