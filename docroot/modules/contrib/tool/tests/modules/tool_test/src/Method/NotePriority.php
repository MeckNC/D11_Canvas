<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

/**
 * A backed enum used as a tool method parameter.
 */
enum NotePriority: string {

  case Low = 'low';
  case High = 'high';

}
