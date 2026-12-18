<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;

/**
 * Names an output the return shape does not have. Not registered as a service.
 */
final class UnknownShapeKeyFixture {

  /**
   * Counts images.
   *
   * @return array{total: int, results: string[]}
   *   The count and the matches.
   */
  #[ToolMethod(id: 'fixture.count', permission: 'access content')]
  #[ToolOutput(name: 'count', description: 'How many.')]
  public function count(): array {
    return ['total' => 0, 'results' => []];
  }

}
