<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi_extras\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the JSON:API Extras service provider.
 *
 * @group jsonapi_extras
 */
#[RunTestsInSeparateProcesses]
#[Group('jsonapi_extras')]
class JsonapiExtrasServiceProviderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'file',
    'jsonapi',
    'jsonapi_extras',
    'serialization',
    'system',
    'user',
  ];

  /**
   * Tests the impostor normalizer namespace registration.
   */
  public function testImpostorNormalizerNamespaceRegistration(): void {
    $container_namespaces = $this->container->getParameter('container.namespaces');
    $namespace = 'Drupal\jsonapi\Normalizer\ImpostorFrom\jsonapi_extras';

    $this->assertArrayHasKey($namespace, $container_namespaces);
    $this->assertIsString($container_namespaces[$namespace]);
    $this->assertStringEndsWith('jsonapi_extras/src-impostor-normalizers', $container_namespaces[$namespace]);
  }

}
