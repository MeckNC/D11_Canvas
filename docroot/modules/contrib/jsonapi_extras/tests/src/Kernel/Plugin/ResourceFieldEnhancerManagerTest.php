<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi_extras\Kernel\Plugin;

use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that enhancers are filtered by their required modules.
 *
 * @group jsonapi_extras
 *
 * @coversDefaultClass \Drupal\jsonapi_extras\Plugin\ResourceFieldEnhancerManager
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
final class ResourceFieldEnhancerManagerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'file',
    'jsonapi_extras',
    'jsonapi',
    'serialization',
    'system',
    'user',
  ];

  /**
   * The resource field enhancer plugin manager.
   */
  protected PluginManagerInterface $manager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->manager = $this->container->get('plugin.manager.resource_field_enhancer');
  }

  /**
   * Enhancers with a missing required module are removed without a TypeError.
   *
   * This is the regression from issue #3584099: on Drupal 11.3+ core's
   * attribute discovery repurposes the reserved "dependencies" definition key,
   * so the previous implementation passed a nested array to
   * ModuleHandler::moduleExists() and crashed while merely building the list of
   * definitions.
   *
   * @covers ::alterDefinitions
   * @covers ::getRequiredModules
   */
  public function testEnhancerFilteredWhenRequiredModuleMissing(): void {
    // The datetime module is not installed, so its enhancers must be absent.
    $definitions = $this->manager->getDefinitions();

    $this->assertArrayNotHasKey('date_time', $definitions);
    $this->assertArrayNotHasKey('date_time_from_string', $definitions);
    // Enhancers without required modules stay available.
    $this->assertArrayHasKey('uuid_link', $definitions);
  }

  /**
   * Enhancers are available once their required module is installed.
   *
   * @covers ::alterDefinitions
   * @covers ::getRequiredModules
   */
  public function testEnhancerAvailableWhenRequiredModulePresent(): void {
    $this->container->get('module_installer')->install(['datetime']);
    // Rebuild against the container that now knows about datetime.
    $this->manager = $this->container->get('plugin.manager.resource_field_enhancer');
    $this->manager->clearCachedDefinitions();

    $definitions = $this->manager->getDefinitions();

    $this->assertArrayHasKey('date_time', $definitions);
    $this->assertArrayHasKey('date_time_from_string', $definitions);
  }

}
