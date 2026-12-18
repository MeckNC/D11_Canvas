<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\ToolOperation;

/**
 * Fluent methods that return the object they were called on.
 *
 * Not registered as a service.
 */
class FluentFixture {

  /**
   * Sets a flag and returns the late-bound object.
   */
  #[ToolMethod(id: 'fixture.fluent_static', operation: ToolOperation::Write, permission: 'access content')]
  public function setFlag(): static {
    return $this;
  }

  /**
   * Sets a flag and returns self.
   */
  #[ToolMethod(id: 'fixture.fluent_self', operation: ToolOperation::Write, permission: 'access content')]
  public function setOther(): self {
    return $this;
  }

  /**
   * Sets a flag and returns the declaring class by name.
   */
  #[ToolMethod(id: 'fixture.fluent_named', operation: ToolOperation::Write, permission: 'access content')]
  public function setNamed(): FluentFixture {
    return $this;
  }

}
