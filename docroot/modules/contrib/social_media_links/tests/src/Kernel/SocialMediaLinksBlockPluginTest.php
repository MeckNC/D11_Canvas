<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\social_media_links\Plugin\Block\SocialMediaLinksBlock;
use Drupal\social_media_links\Plugin\SocialMediaLinks\Platform\Email;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the block plugin.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
#[CoversClass(SocialMediaLinksBlock::class)]
class SocialMediaLinksBlockPluginTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['social_media_links'];

  /**
   * Tests that the build works with the provided configuration.
   *
   * When we do not provide the default configuration, which is used
   * in the build process, we get an error like:
   *
   * @code
   * TypeError: Drupal\social_media_links\SocialMediaLinksPlatformManager::getPlatformsWithValue(): Argument #1 ($platforms) must be of type array, null given.
   * @endcode
   */
  public function testBuildWithProvidedConfiguration(): void {
    /** @var \Drupal\Core\Block\BlockManagerInterface $blockManager */
    $blockManager = $this->container->get('plugin.manager.block');
    $this->withDefaultConfiguration($blockManager);
    $this->withEmailAsPlattform($blockManager);
  }

  /**
   * When no configuration is provided, there is nothing to render.
   */
  private function withDefaultConfiguration(BlockManagerInterface $blockManager): void {
    $instance_configuration = [];
    /** @var \Drupal\social_media_links\Plugin\Block\SocialMediaLinksBlock $block */
    $block = $blockManager->createInstance('social_media_links_block', $instance_configuration);
    $configuration = $block->getConfiguration();

    $this->assertArrayHasKey('platforms', $configuration);
    $this->assertSame([], $configuration['platforms']);

    $this->assertArrayHasKey('appearance', $configuration);
    $this->assertSame([
      'orientation' => 'h',
      'show_name' => FALSE,
      'suggestion' => '',
    ], $configuration['appearance']);

    $this->assertArrayHasKey('iconset', $configuration);
    $this->assertSame([
      'style' => 'fontawesome:2x',
    ], $configuration['iconset']);

    $this->assertArrayHasKey('link_attributes', $configuration);
    $this->assertSame([
      'target' => '<none>',
      'rel' => '<none>',
    ], $configuration['link_attributes']);

  }

  /**
   * Uses only the email platform.
   */
  private function withEmailAsPlattform(BlockManagerInterface $blockManager): void {
    $configuration = [
      'platforms' => [
        'email' => [
          'value' => 'test@example.org',
        ],
      ],
    ];
    /** @var \Drupal\social_media_links\Plugin\Block\SocialMediaLinksBlock $block */
    $block = $blockManager->createInstance('social_media_links_block', $configuration);
    $build = $block->build();
    $this->assertInstanceOf(Email::class, $build[0]['#platforms']['email']['instance']);
  }

}
