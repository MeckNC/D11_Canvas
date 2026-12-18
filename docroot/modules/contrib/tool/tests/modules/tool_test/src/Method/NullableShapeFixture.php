<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Documents a return shape that may be NULL. Not registered as a service.
 */
final class NullableShapeFixture {

  /**
   * Finds an album.
   *
   * @return array{title: string}|null
   *   The album, or NULL when there is none.
   */
  #[ToolMethod(id: 'fixture.find_album', permission: 'access content')]
  public function find(): ?array {
    return NULL;
  }

}
