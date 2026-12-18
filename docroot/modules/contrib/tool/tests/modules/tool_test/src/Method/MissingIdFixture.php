<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Declares a tool without an ID. Not registered as a service.
 */
final class MissingIdFixture {

  /**
   * Echoes a word.
   */
  #[ToolMethod(permission: 'access content')]
  public function echoWord(string $word): string {
    return $word;
  }

}
