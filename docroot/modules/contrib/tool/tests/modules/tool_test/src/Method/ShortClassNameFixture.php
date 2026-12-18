<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Names a class by its short name. Not registered as a service.
 *
 * Album is in this namespace, but docblock names are not resolved against
 * the namespace or the use statements, so the name cannot be loaded.
 */
final class ShortClassNameFixture {

  /**
   * Lists the featured albums.
   *
   * @return Album[]
   *   The albums.
   */
  #[ToolMethod(id: 'fixture.featured', permission: 'access content')]
  public function featured(): array {
    return [];
  }

}
