<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Documents a parameter with a PHPStan refinement. Not a service.
 *
 * A positive-int cannot be a class, so discovery must say the spelling is
 * not supported rather than that the class does not load (#3583100).
 */
final class UnsupportedDocTypeFixture {

  /**
   * Counts the albums with the given ids.
   *
   * @param positive-int[] $ids
   *   The album ids.
   *
   * @return int
   *   How many.
   */
  #[ToolMethod(id: 'fixture.count', permission: 'access content')]
  public function count(array $ids): int {
    return count($ids);
  }

}
