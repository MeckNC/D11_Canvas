<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Returns a shape holding an integer-keyed array. Not registered as a service.
 */
final class IntegerKeyedShapeFixture {

  /**
   * Searches images.
   *
   * @return array{total: int, results: array<int, array{title: string, url: string}>}
   *   The count and the matches.
   */
  #[ToolMethod(id: 'fixture.search', permission: 'access content')]
  public function search(): array {
    return ['total' => 0, 'results' => []];
  }

}
