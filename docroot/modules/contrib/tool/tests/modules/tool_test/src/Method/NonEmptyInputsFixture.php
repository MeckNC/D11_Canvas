<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolInput;
use Drupal\tool\Attribute\ToolMethod;

/**
 * Declares NotBlank on a list and a map input. Not registered as a service.
 */
final class NonEmptyInputsFixture {

  /**
   * Weighs notes by priority.
   *
   * @param list<\Drupal\tool_test\Method\NotePriority> $priorities
   *   The priorities to weigh.
   * @param array<string, int> $weights
   *   The weight of each priority, keyed by name.
   */
  #[ToolMethod(id: 'fixture.weigh', permission: 'access content')]
  public function weigh(
    #[ToolInput(constraints: ['NotBlank' => []])] array $priorities,
    #[ToolInput(constraints: ['NotBlank' => []])] array $weights,
  ): int {
    return count($priorities) + array_sum($weights);
  }

}
