<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;

/**
 * Selects nested members of a string member. Not registered as a service.
 */
final class NestedMembersOnScalarFixture {

  /**
   * Exports translations.
   */
  #[ToolMethod(id: 'fixture.export', permission: 'access content')]
  #[ToolOutput(name: 'run', members: ['langcode' => ['length']])]
  public function export(): ExportRun {
    return new ExportRun('nl', [], '/tmp');
  }

}
