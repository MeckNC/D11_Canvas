<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Social Media Links block when it has no configuration.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class BlockWithoutConfigurationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'social_media_links', 'system', 'user'];

  /**
   * Tests that a block created without any settings builds to nothing.
   *
   * Other modules, such as Experience Builder and Canvas, instantiate every
   * block plugin with an empty configuration and build it.
   */
  public function testBuildWithoutConfiguration(): void {
    /** @var \Drupal\social_media_links\Plugin\Block\SocialMediaLinksBlock $block */
    $block = $this->container->get('plugin.manager.block')->createInstance('social_media_links_block');

    $this->assertEmpty($block->getConfiguration()['platforms'] ?? []);
    $this->assertSame([], $block->build());
  }

}
