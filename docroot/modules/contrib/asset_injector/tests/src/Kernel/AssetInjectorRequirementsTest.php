<?php

namespace Drupal\Tests\asset_injector\Kernel;

use Drupal\asset_injector\AssetFileStorage;
use Drupal\asset_injector\Install\Requirements\AssetInjectorRequirements;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the asset directory requirement.
 */
#[Group('asset_injector')]
#[RunTestsInSeparateProcesses]
class AssetInjectorRequirementsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['asset_injector', 'system', 'user'];

  /**
   * Tests the requirement without writing anything.
   */
  public function testRequirements(): void {
    $directory = AssetFileStorage::getDirectoryUri();
    $parent = $this->container->get('file_system')->dirname($directory);
    $this->assertDirectoryDoesNotExist($directory);

    // The directory doesn't exist yet and can be created.
    $requirements = AssetInjectorRequirements::getRequirements();
    $this->assertSame(RequirementSeverity::OK, $requirements['asset_injector']['severity']);
    $this->assertDirectoryDoesNotExist($directory);

    // The directory can't be created.
    chmod($parent, 0555);
    try {
      $requirements = AssetInjectorRequirements::getRequirements();
    }
    finally {
      chmod($parent, 0775);
    }
    $this->assertSame(RequirementSeverity::Error, $requirements['asset_injector']['severity']);
    $this->assertDirectoryDoesNotExist($directory);

    // The directory exists but is not writable.
    mkdir($directory, 0555);
    try {
      $requirements = AssetInjectorRequirements::getRequirements();
    }
    finally {
      chmod($directory, 0775);
    }
    $this->assertSame(RequirementSeverity::Error, $requirements['asset_injector']['severity']);

    chmod($directory, 0775);
    $requirements = AssetInjectorRequirements::getRequirements();
    $this->assertSame(RequirementSeverity::OK, $requirements['asset_injector']['severity']);
  }

}
