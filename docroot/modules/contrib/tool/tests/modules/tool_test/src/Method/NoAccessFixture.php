<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * A method that forgot to declare access. Not registered as a service.
 */
final class NoAccessFixture {

  /**
   * Does something without saying who may do it.
   */
  #[ToolMethod(id: 'fixture.unguarded')]
  public function unguarded(): void {
  }

}
