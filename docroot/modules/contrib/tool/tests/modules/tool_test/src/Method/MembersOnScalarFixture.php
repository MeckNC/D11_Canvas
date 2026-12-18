<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;

/**
 * Lists members on a list of strings. Not registered as a service.
 */
final class MembersOnScalarFixture {

  /**
   * Lists titles.
   *
   * @return string[]
   *   The titles.
   */
  #[ToolMethod(id: 'fixture.titles', permission: 'access content')]
  #[ToolOutput(name: 'titles', members: ['title'])]
  public function titles(): array {
    return [];
  }

}
