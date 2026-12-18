<?php

declare(strict_types=1);

namespace Drupal\tool\Handle;

/**
 * Thrown when no config entity of the expected type has a machine name.
 *
 * Config entities cross a handle boundary as their machine name, not as a
 * handle, so this is kept apart from HandleNotFoundException: a missing
 * machine name is a wrong value, not a handle that expired or belongs to
 * another account.
 *
 * @api
 */
final class MachineNameNotFoundException extends \RuntimeException implements HandleExceptionInterface {
}
