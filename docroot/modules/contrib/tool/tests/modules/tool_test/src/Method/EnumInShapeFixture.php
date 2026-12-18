<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Documents an enum inside an array shape. Not registered as a service.
 */
final class EnumInShapeFixture {

  /**
   * Files a note with options.
   *
   * @param array{priority: \Drupal\tool_test\Method\NotePriority} $options
   *   The options.
   */
  #[ToolMethod(id: 'fixture.enum_in_shape', permission: 'access content')]
  public function file(array $options): void {
  }

}
