<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\user\UserInterface;

/**
 * Takes an entity without #[ToolEntityInput]. Not registered as a service.
 */
final class EntityWithoutOpFixture {

  /**
   * Looks at an account without saying which access to check.
   */
  #[ToolMethod(id: 'fixture.inspect', permission: 'access content')]
  public function inspect(UserInterface $account): void {
  }

}
