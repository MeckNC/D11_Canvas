<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\Tool\ToolOperation;

/**
 * Return types that name no single class. Not registered as a service.
 */
final class AmbiguousReturnFixture {

  /**
   * Returns any object.
   */
  #[ToolMethod(id: 'fixture.object_return', operation: ToolOperation::Read, permission: 'access content')]
  public function anyObject(): object {
    return new \stdClass();
  }

  /**
   * Returns one of two classes.
   */
  #[ToolMethod(id: 'fixture.union_return', operation: ToolOperation::Read, permission: 'access content')]
  public function either(): \ArrayObject|\SplObjectStorage {
    return new \ArrayObject();
  }

  /**
   * Declares an output on a fluent return.
   */
  #[ToolMethod(id: 'fixture.fluent_output', operation: ToolOperation::Write, permission: 'access content')]
  #[ToolOutput(name: 'self')]
  public function chain(): static {
    return $this;
  }

  /**
   * Returns one of two classes, typed by the attribute.
   */
  #[ToolMethod(id: 'fixture.typed_union_return', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(data_type: 'string')]
  public function typed(): \ArrayObject|\SplObjectStorage {
    return new \ArrayObject();
  }

}
