<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Refines plain tags with PHPStan types discovery cannot read. Not a service.
 *
 * A positive-int and an int<1, 100> have no tool data type, so discovery
 * must fall back to the plain @param types (#3583100).
 */
final class RefinedDocTypeFixture {

  /**
   * Counts the albums with the given ids.
   *
   * @param int[] $ids
   *   The album ids.
   * @param int $limit
   *   How many to count.
   *
   * @return int
   *   How many.
   *
   * @phpstan-param list<positive-int> $ids
   * @phpstan-param int<1, 100> $limit
   */
  #[ToolMethod(id: 'fixture.count', permission: 'access content')]
  public function count(array $ids, int $limit = 10): int {
    return min(count($ids), $limit);
  }

}
