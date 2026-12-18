<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Attribute\ToolMethod;

/**
 * Takes an entity by its bundle-style class. Not registered as a service.
 */
final class BundleClassFixture {

  /**
   * Promotes a staff account.
   *
   * @param \Drupal\tool_test\Method\StaffAccount $account
   *   The account to promote.
   */
  #[ToolMethod(id: 'fixture.promote')]
  public function promote(#[ToolEntityInput(op: 'update')] StaffAccount $account): void {
  }

}
