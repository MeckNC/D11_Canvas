<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

/**
 * A class with public state and no #[ToolProperty] on any of it.
 */
final class UnmarkedSession {

  public function __construct(
    public readonly string $token,
  ) {}

}
