<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\user\UserInterface;

/**
 * One readable tool next to two broken ones. Not registered as a service.
 */
final class UnreadableAttributesFixture {

  /**
   * Says hello.
   */
  #[ToolMethod(id: 'fixture.readable', permission: 'access content')]
  public function readable(): string {
    return 'Hello';
  }

  /**
   * Has an ID that is not a valid tool ID.
   */
  #[ToolMethod(id: 'Not a tool ID!', permission: 'access content')]
  public function badId(): void {
  }

  /**
   * Takes an entity without naming the operation to check.
   *
   * @param \Drupal\user\UserInterface $account
   *   The account.
   */
  #[ToolMethod(id: 'fixture.empty_op', permission: 'access content')]
  public function emptyOp(#[ToolEntityInput(op: '')] UserInterface $account): void {
  }

}
