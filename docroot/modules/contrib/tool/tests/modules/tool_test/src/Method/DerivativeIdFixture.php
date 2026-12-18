<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Takes the ID of a plugin derivative. Not registered as a service.
 */
final class DerivativeIdFixture {

  /**
   * Claims an ID that a plugin deriver already uses.
   */
  #[ToolMethod(id: 'derived_permission_tool:single', permission: 'access content')]
  public function claim(): string {
    return 'claimed';
  }

}
