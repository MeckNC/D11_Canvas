<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

/**
 * Decorates the greeter to shout every greeting.
 */
final class ShoutingGreeter implements GreeterInterface {

  public function __construct(
    private readonly GreeterInterface $inner,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function greet(string $name): string {
    return strtoupper($this->inner->greet($name));
  }

}
