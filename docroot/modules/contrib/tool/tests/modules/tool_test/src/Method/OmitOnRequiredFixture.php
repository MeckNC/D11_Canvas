<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;

/**
 * Returns a value object with a bad omit_when_null. Not a service.
 */
final class OmitOnRequiredFixture {

  /**
   * Gets the badge.
   */
  #[ToolMethod(id: 'fixture.badge', permission: 'access content')]
  #[ToolOutput(name: 'badge')]
  public function badge(): Badge {
    return new Badge('Gold');
  }

}
