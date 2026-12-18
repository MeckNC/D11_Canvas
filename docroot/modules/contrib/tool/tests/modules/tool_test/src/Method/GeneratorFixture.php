<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Returns a generator documented as a list. Not registered as a service.
 */
final class GeneratorFixture {

  /**
   * Lists the tag names.
   *
   * @return \Generator<string>
   *   The tag names.
   */
  #[ToolMethod(id: 'fixture.tag_names', permission: 'access content')]
  public function names(): \Generator {
    yield 'alpha';
    yield 'beta';
  }

}
