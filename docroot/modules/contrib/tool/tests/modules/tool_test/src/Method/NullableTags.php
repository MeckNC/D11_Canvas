<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolProperty;

/**
 * A value object whose documented member type leaves out the native NULL.
 */
final class NullableTags {

  /**
   * The tags, if any were chosen.
   *
   * @var string[]
   */
  #[ToolProperty(omit_when_null: TRUE)]
  public ?array $tags = NULL;

}
