<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

/**
 * Greets people.
 */
interface GreeterInterface {

  /**
   * Greets someone by name.
   *
   * @param string $name
   *   The name to greet.
   *
   * @return string
   *   The greeting.
   */
  public function greet(string $name): string;

}
