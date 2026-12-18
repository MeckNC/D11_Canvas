<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolInput;
use Drupal\tool\Attribute\ToolMethod;

/**
 * Makes a string parameter a list. Not registered as a service.
 */
final class MultipleOnScalarFixture {

  /**
   * Tags an album.
   */
  #[ToolMethod(id: 'fixture.tag_one', permission: 'access content')]
  public function tag(#[ToolInput(multiple: TRUE)] string $tag): void {
  }

}
