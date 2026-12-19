<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\social_media_links\IconsetInterface;
use Drupal\social_media_links\PlatformInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the discovery of platform and iconset plugins.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class PluginDiscoveryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'social_media_links',
  ];

  /**
   * Tests the plugins of this module, which are declared with attributes.
   */
  public function testAttributeDiscovery(): void {
    $platform_manager = $this->container->get('plugin.manager.social_media_links.platform');
    $definitions = $platform_manager->getDefinitions();
    // Every class in the plugin directory is discovered.
    $files = glob($this->getModulePath('social_media_links') . '/src/Plugin/SocialMediaLinks/Platform/*.php');
    $this->assertNotEmpty($files);
    $this->assertCount(count($files), $definitions);

    // The definition has the same keys and values the annotation produced.
    $twitter = $definitions['twitter'];
    $this->assertSame('X', (string) $twitter['name']);
    $this->assertSame('x-twitter', $twitter['iconName']);
    $this->assertSame('https://x.com/', $twitter['urlPrefix']);
    $this->assertNull($twitter['urlSuffix']);
    $this->assertNull($twitter['fieldDescription']);
    $this->assertSame('social_media_links', $twitter['provider']);
    $this->assertStringContainsString('@handle', (string) $definitions['youtube']['fieldDescription']);
    $this->assertSame('', $definitions['tumblr']['urlPrefix']);

    $platform = $platform_manager->createInstance('youtube_channel');
    $this->assertInstanceOf(PlatformInterface::class, $platform);
    $this->assertSame('youtube', $platform->getIconName());
    $this->assertSame('https://www.youtube.com/channel/', $platform->getUrlPrefix());

    $iconset_manager = $this->container->get('plugin.manager.social_media_links.iconset');
    $definitions = $iconset_manager->getDefinitions();
    $this->assertEqualsCanonicalizing(['elegantthemes', 'fontawesome', 'icoMoon', 'nouveller'], array_keys($definitions));

    $iconset = $iconset_manager->createInstance('fontawesome');
    $this->assertInstanceOf(IconsetInterface::class, $iconset);
    $this->assertSame('Font Awesome', $iconset->getName());
    $this->assertSame('Font Awesome', $iconset->getPublisher());
    $this->assertSame('https://fontawesome.com/', $iconset->getPublisherUrl());
    $this->assertSame('https://fontawesome.com/download', $iconset->getDownloadUrl());
  }

  /**
   * Tests that plugins declared with an annotation are still discovered.
   *
   * Other modules declare their platforms and iconsets this way. Drupal 12
   * raises a deprecation for each of them, which is expected here.
   *
   * @group legacy
   */
  #[Group('legacy')]
  #[IgnoreDeprecations]
  public function testAnnotationDiscovery(): void {
    $this->enableModules(['social_media_links_test']);

    $platform_manager = $this->container->get('plugin.manager.social_media_links.platform');
    $definition = $platform_manager->getDefinition('social_media_links_test_annotated');
    $this->assertSame('Annotated platform', (string) $definition['name']);
    $this->assertSame('social_media_links_test', $definition['provider']);
    $platform = $platform_manager->createInstance('social_media_links_test_annotated');
    $this->assertSame('annotated', $platform->getIconName());
    $this->assertSame('https://example.com/', $platform->getUrlPrefix());
    // The plugins of this module are found next to it.
    $this->assertTrue($platform_manager->hasDefinition('twitter'));

    $iconset_manager = $this->container->get('plugin.manager.social_media_links.iconset');
    $iconset = $iconset_manager->createInstance('social_media_links_test_annotated');
    $this->assertSame('Annotated iconset', $iconset->getName());
    $this->assertSame('Example', $iconset->getPublisher());
    $this->assertTrue($iconset_manager->hasDefinition('fontawesome'));
  }

}
