<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\ToolOperation;

/**
 * Declares a tool method that a subclass inherits.
 */
abstract class ShelfBase {

  /**
   * Counts the albums on the shelf.
   */
  #[ToolMethod(id: 'tool_test.shelf.count', operation: ToolOperation::Read, permission: 'access content')]
  public function countAlbums(): int {
    return 3;
  }

}
