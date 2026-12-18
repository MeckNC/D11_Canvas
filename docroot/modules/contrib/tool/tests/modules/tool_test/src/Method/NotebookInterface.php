<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\user\UserInterface;

/**
 * A service contract whose docblocks describe the tools built from it.
 */
interface NotebookInterface {

  /**
   * Writes a salutation for someone.
   *
   * @param string $name
   *   The name of the person to greet.
   * @param string $salutation
   *   The salutation to open with.
   *
   * @return string
   *   The full salutation.
   */
  public function greet(string $name, string $salutation = 'Hello'): string;

  /**
   * Counts how many notes an account has.
   *
   * @param \Drupal\user\UserInterface $account
   *   The account that owns the notes.
   *
   * @return int
   *   The number of notes.
   */
  public function countNotes(UserInterface $account): int;

}
