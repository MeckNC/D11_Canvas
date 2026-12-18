<?php

declare(strict_types=1);

namespace Drupal\tool\Drush;

use Drupal\tool\Tool\Invoker;
use Drupal\tool\Tool\InvokerCapability;

/**
 * Identifies the Drush commands as a tool invoker.
 *
 * Content entities cross the Drush boundary as handles, as they do for the
 * AI and MCP connectors: an entity output prints as a handle string, and an
 * entity input takes one. Handles live in the private tempstore of the
 * account that created them, so separate drush processes run with the same
 * authenticated --uid can pass handles to each other. An anonymous run gets
 * a new tempstore owner per process, so its handles reach no later call.
 * Config entities need no handle: they cross as their machine name
 * (#3583059).
 *
 * @internal
 */
final class DrushInvoker {

  public const ID = 'drush';

  /**
   * Builds the invoker the Drush commands pass to createInstance().
   */
  public static function create(): Invoker {
    return new Invoker(self::ID, InvokerCapability::EntitiesAsHandles);
  }

}
