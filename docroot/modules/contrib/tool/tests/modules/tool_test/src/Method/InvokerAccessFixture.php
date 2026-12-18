<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\Invoker;

/**
 * A method tool whose access depends on the invoker.
 */
final class InvokerAccessFixture {

  /**
   * The invoker received by the most recent access check.
   */
  public ?Invoker $lastAccessInvoker;

  /**
   * Runs only for the local test invoker.
   */
  #[ToolMethod(id: 'fixture.invoker_access', access: 'checkAccess')]
  public function run(): void {
  }

  /**
   * Allows the local test invoker to run the tool.
   *
   * @param array<string, mixed> $values
   *   The resolved tool input values.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The calling account.
   * @param \Drupal\tool\Tool\Invoker|null $invoker
   *   The invoker, or NULL when none was set on the tool.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Whether the invoker may run the tool.
   */
  public function checkAccess(array $values, AccountInterface $account, ?Invoker $invoker): AccessResultInterface {
    $this->lastAccessInvoker = $invoker;
    return AccessResult::allowedIf($invoker?->id === 'test_local')
      ->setCacheMaxAge(0);
  }

}
