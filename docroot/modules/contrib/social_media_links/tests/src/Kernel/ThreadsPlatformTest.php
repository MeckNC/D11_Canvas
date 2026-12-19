<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Threads platform.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class ThreadsPlatformTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['social_media_links'];

  /**
   * Tests the URL and Font Awesome icon of the platform.
   */
  public function testThreadsPlatform(): void {
    $manager = $this->container->get('plugin.manager.social_media_links.platform');
    $this->assertTrue($manager->hasDefinition('threads'));

    $platforms = $manager->getPlatformsWithValue([
      'threads' => ['value' => 'drupal', 'description' => '', 'weight' => 0],
    ]);
    $this->assertSame(['threads'], array_keys($platforms));

    // Threads profiles live on threads.com; threads.net only redirects there.
    $this->assertSame('Threads', (string) $platforms['threads']['instance']->getName());
    $this->assertSame('https://www.threads.com/@drupal', (string) $platforms['threads']['url']);

    // Threads is a brand icon in Font Awesome.
    $icon = $this->container->get('plugin.manager.social_media_links.iconset')
      ->createInstance('fontawesome')
      ->getIconElement($platforms['threads']['instance'], '2x');
    $this->assertStringContainsString('fab fa-threads', (string) $icon['#markup']);
  }

}
