<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\social_media_links\Plugin\SocialMediaLinks\Platform\Youtube;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Youtube platforms.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class YoutubePlatformTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['social_media_links'];

  /**
   * Tests that handles and channel IDs each have a platform that links them.
   */
  public function testYoutubeUrls(): void {
    $manager = $this->container->get('plugin.manager.social_media_links.platform');

    $platforms = $manager->getPlatformsWithValue([
      'youtube' => ['value' => '@drupal', 'description' => '', 'weight' => 0],
      'youtube_channel' => [
        'value' => 'UC_x5XG1OV2P6uZZ5FSM9Ttw',
        'description' => '',
        'weight' => 1,
      ],
    ]);

    // A channel handle goes into the Youtube platform.
    $this->assertSame('https://www.youtube.com/@drupal', (string) $platforms['youtube']['url']);
    // The Youtube Channel platform keeps linking channel IDs, so that links
    // already stored on existing sites do not change.
    $this->assertSame('https://www.youtube.com/channel/UC_x5XG1OV2P6uZZ5FSM9Ttw', (string) $platforms['youtube_channel']['url']);

    // Both fields say which of the two kinds of value they expect.
    $this->assertStringContainsString('@handle', (string) $platforms['youtube']['instance']->getFieldDescription());
    $this->assertStringContainsString('channel ID', (string) $platforms['youtube_channel']['instance']->getFieldDescription());
  }

  /**
   * Tests that a handle passes the validation of the platform value.
   */
  public function testHandleIsValid(): void {
    $form_state = new FormState();
    $element = [
      '#parents' => ['platforms', 'youtube', 'value'],
      '#value' => '@drupal',
      '#field_prefix' => 'https://www.youtube.com/',
    ];
    Youtube::validateValue($element, $form_state, []);
    $this->assertSame([], $form_state->getErrors());
  }

}
