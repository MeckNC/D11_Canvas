<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Takes and returns a list of lists. Not registered as a service.
 */
final class NestedListFixture {

  /**
   * Transposes a grid.
   *
   * @param string[][] $rows
   *   The rows of the grid.
   *
   * @return string[][]
   *   The columns of the grid.
   */
  #[ToolMethod(id: 'fixture.transpose', permission: 'access content')]
  public function transpose(array $rows): array {
    return $rows;
  }

}
