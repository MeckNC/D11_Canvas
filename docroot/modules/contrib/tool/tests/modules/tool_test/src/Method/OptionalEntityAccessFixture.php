<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\user\UserInterface;

/**
 * Entity checks that a caller can avoid. Not registered as a service.
 */
final class OptionalEntityAccessFixture {

  /**
   * Blocks an account, or nobody when the account is left out.
   *
   * @param \Drupal\user\UserInterface|null $account
   *   The account to block.
   */
  #[ToolMethod(id: 'fixture.optional_entity')]
  public function blockOne(#[ToolEntityInput(op: 'update')] ?UserInterface $account = NULL): void {
  }

  /**
   * Blocks every account given, which may be none.
   *
   * @param \Drupal\user\UserInterface[] $accounts
   *   The accounts to block.
   */
  #[ToolMethod(id: 'fixture.entity_list')]
  public function blockMany(#[ToolEntityInput(op: 'update')] array $accounts): void {
  }

}
