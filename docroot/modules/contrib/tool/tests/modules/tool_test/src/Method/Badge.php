<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolProperty;

/**
 * Marks a member omit_when_null although it can never be NULL.
 */
final class Badge {

  public function __construct(
    #[ToolProperty(omit_when_null: TRUE)]
    public readonly string $name,
  ) {}

}
