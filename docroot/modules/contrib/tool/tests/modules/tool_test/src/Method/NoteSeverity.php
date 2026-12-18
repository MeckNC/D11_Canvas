<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

/**
 * An integer-backed enum used as a tool method parameter and return.
 */
enum NoteSeverity: int {

  case Info = 1;
  case Warning = 2;
  case Error = 3;

}
