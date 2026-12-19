<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Url;
use Drupal\KernelTests\KernelTestBase;
use Drupal\social_media_links\PlatformInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Font Awesome iconset.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class FontAwesomeIconsetTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['social_media_links'];

  /**
   * Tests that icons get the Font Awesome style they are part of.
   *
   * Only the brand icons are in the brands font; printing any other icon with
   * the "fab" class shows a broken icon.
   */
  public function testIconStyleClass(): void {
    $iconset = $this->container->get('plugin.manager.social_media_links.iconset')->createInstance('fontawesome');

    $expected = [
      // Icon name of the platform => expected classes.
      'email' => 'fa fa-envelope fa-2x',
      'website' => 'fa fa-home fa-2x',
      'rss' => 'fa fa-rss fa-2x',
      // Not used by a platform of this module, but by custom platforms.
      'feed' => 'fa fa-feed fa-2x',
      'drupal' => 'fab fa-drupal fa-2x',
    ];
    foreach ($expected as $icon_name => $classes) {
      $platform = $this->createStub(PlatformInterface::class);
      $platform->method('getIconName')->willReturn($icon_name);
      $icon = $iconset->getIconElement($platform, '2x');
      $this->assertSame("<span class='$classes'></span>", (string) $icon['#markup'], $icon_name);
    }
  }

  /**
   * Tests the publisher and download URLs of Font Awesome and other iconsets.
   */
  public function testIconsetUrls(): void {
    $definitions = $this->container->get('plugin.manager.social_media_links.iconset')->getDefinitions();
    $this->assertNotEmpty($definitions);

    foreach ($definitions as $id => $definition) {
      foreach (['publisherUrl', 'downloadUrl'] as $key) {
        $this->assertNotEmpty($definition[$key], "$id has a $key.");
        $this->assertTrue(UrlHelper::isValid($definition[$key], TRUE), "$id $key is a valid absolute URL.");
        // The block form builds its links with Url::fromUri().
        $this->assertSame($definition[$key], Url::fromUri($definition[$key])->toString());
      }
    }

    // The publisher no longer hosts the Nouveller archive, and the Font
    // Awesome project moved away from its GitHub pages.
    $this->assertSame('https://web.archive.org/web/20130901082632/http://nouveller.com/downloads/SocialMediaBookmarkIcon.zip', $definitions['nouveller']['downloadUrl']);
    $this->assertSame('https://fontawesome.com/', $definitions['fontawesome']['publisherUrl']);
    $this->assertSame('https://fontawesome.com/download', $definitions['fontawesome']['downloadUrl']);
  }

}
