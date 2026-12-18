<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Takes an entity inside an array shape. Not registered as a service.
 */
final class EntityInShapeFixture {

  /**
   * Reads the name of each account in a list of targets.
   *
   * @param list<array{account: \Drupal\user\UserInterface}> $targets
   *   The targets.
   */
  #[ToolMethod(id: 'fixture.entity_in_shape', permission: 'access content')]
  public function names(array $targets): void {
  }

}
