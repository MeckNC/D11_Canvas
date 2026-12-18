<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\Attribute\ToolProperty;

/**
 * Leaves out a nested member at the call site. Not registered as a service.
 */
final class NestedOmitWhenNullFixture {

  /**
   * Shows an album and when its parent album last changed.
   */
  #[ToolMethod(id: 'fixture.album_quiet', permission: 'access content')]
  #[ToolOutput(name: 'album', members: ['title', 'parent' => [new ToolProperty(name: 'updated', omit_when_null: TRUE)]])]
  public function album(): Album {
    return new Album('Summer', 2026);
  }

}
