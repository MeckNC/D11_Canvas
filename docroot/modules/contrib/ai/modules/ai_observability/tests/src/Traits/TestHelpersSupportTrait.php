<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_observability\Traits;

use Drupal\Core\Database\Database;
use Drupal\test_helpers\Stub\DatabaseConnectionStub\Connection;

/**
 * Gets Test Helpers ready for the Drupal version the tests run on.
 *
 * Test Helpers 1.7 builds its database stub on the StubPDO test class, which
 * Drupal 11.5 deprecates. It also registers the stub without the 'autoload'
 * connection key that Drupal 11.5 asserts on.
 *
 * @todo Remove once Test Helpers supports Drupal 11.5.
 */
trait TestHelpersSupportTrait {

  /**
   * Gets Test Helpers ready.
   */
  protected function setUpTestHelpers(): void {
    // Load StubPDO before Test Helpers does. Its deprecation would otherwise
    // fire inside a Test Helpers object that PHPUnit takes for the test.
    set_error_handler(static fn (int $level, string $message): bool => str_contains($message, 'StubPDO is deprecated'), E_USER_DEPRECATED);
    try {
      class_exists('Drupal\Tests\Core\Database\Stub\StubPDO');
    }
    finally {
      restore_error_handler();
    }

    // Register the database stub as Test Helpers does, with 'autoload' set.
    if (!Database::getConnectionInfo()) {
      $driver = new \ReflectionClass(Connection::class);
      Database::addConnectionInfo('default', 'default', [
        'driver' => 'test_helpers',
        'namespace' => $driver->getNamespaceName(),
        'autoload' => substr(dirname((string) $driver->getFileName()), strlen($this->root) + 1) . '/',
      ]);
    }
  }

}
