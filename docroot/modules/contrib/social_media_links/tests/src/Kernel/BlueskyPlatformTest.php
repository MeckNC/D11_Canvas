<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Bluesky platform.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class BlueskyPlatformTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['social_media_links'];

  /**
   * Tests the URL and Font Awesome icon of the platform.
   */
  public function testBlueskyPlatform(): void {
    $manager = $this->container->get('plugin.manager.social_media_links.platform');
    $this->assertTrue($manager->hasDefinition('bluesky'));

    $platforms = $manager->getPlatformsWithValue([
      'bluesky' => ['value' => 'drupal.org', 'description' => '', 'weight' => 0],
    ]);
    $this->assertSame(['bluesky'], array_keys($platforms));

    // Bluesky links to a profile by its handle.
    $this->assertSame('Bluesky', (string) $platforms['bluesky']['instance']->getName());
    $this->assertSame('https://bsky.app/profile/drupal.org', (string) $platforms['bluesky']['url']);

    // Bluesky is a brand icon in Font Awesome.
    $icon = $this->container->get('plugin.manager.social_media_links.iconset')
      ->createInstance('fontawesome')
      ->getIconElement($platforms['bluesky']['instance'], '2x');
    $this->assertStringContainsString('fab fa-bluesky', (string) $icon['#markup']);
  }

}
