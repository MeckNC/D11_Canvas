<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\tool\Attribute\ToolMethod;

/**
 * Names an access method the tool cannot call. Not registered as a service.
 */
final class HiddenAccessFixture {

  /**
   * Archives everything.
   */
  #[ToolMethod(id: 'fixture.hidden_access', access: 'mayArchive')]
  public function archive(): void {
  }

  /**
   * Decides who may archive, out of the tool's reach.
   */
  protected function mayArchive(): AccessResultInterface {
    return AccessResult::allowed();
  }

}
