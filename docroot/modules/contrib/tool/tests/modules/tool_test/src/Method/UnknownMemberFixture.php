<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;

/**
 * Allowlists a member the class does not have. Not registered as a service.
 */
final class UnknownMemberFixture {

  /**
   * Lists images.
   *
   * @return \Drupal\tool_test\Method\Image[]
   *   The images.
   */
  #[ToolMethod(id: 'fixture.list', permission: 'access content')]
  #[ToolOutput(name: 'images', members: ['title', 'nope'])]
  public function list(): array {
    return [];
  }

}
