<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the safe_link Twig filter.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class SafeLinkFilterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'social_media_links', 'system', 'user'];

  /**
   * Tests that URLs are rebuilt without losing or inventing any part.
   *
   * @param string $url
   *   The URL passed to the filter.
   * @param string $expected
   *   The URL the filter is expected to return.
   *
   * @dataProvider providerSafeLink
   */
  #[DataProvider('providerSafeLink')]
  public function testSafeLink(string $url, string $expected): void {
    $filter = $this->container->get('twig')->getFilter('safe_link');
    $this->assertNotNull($filter);
    $this->assertSame($expected, call_user_func($filter->getCallable(), $url));
  }

  /**
   * Provides URLs for testSafeLink().
   *
   * @return array<string, array{string, string}>
   *   The URL to filter and the expected result, keyed by test case.
   */
  public static function providerSafeLink(): array {
    return [
      'no query' => [
        'https://example.com/user',
        'https://example.com/user',
      ],
      'full URL' => [
        'https://example.com/user?a=1&amp;b=2',
        'https://example.com/user?a=1&b=2',
      ],
      'encoded query and fragment' => [
        'https://example.com/user?name=a%20b#top',
        'https://example.com/user?name=a+b#top',
      ],
      'no path' => [
        'https://example.com?a=1',
        'https://example.com?a=1',
      ],
      'no host' => [
        'mailto:user@example.com?subject=Hi',
        'mailto:user@example.com?subject=Hi',
      ],
      'no scheme and no host' => [
        '/contact?a=1&amp;b=2',
        '/contact?a=1&b=2',
      ],
      'no scheme' => [
        '//example.com/user?a=1',
        '//example.com/user?a=1',
      ],
      'port and user information' => [
        'https://user:pass@example.com:8443/user?a=1',
        'https://user:pass@example.com:8443/user?a=1',
      ],
    ];
  }

  /**
   * Tests that the block renders a link that has a query but no path.
   */
  public function testBlockLinkWithoutPath(): void {
    $block = $this->container->get('plugin.manager.block')->createInstance('social_media_links_block', [
      'platforms' => [
        'website' => [
          'value' => 'https://example.com?a=1&b=2',
          'description' => '',
          'weight' => 0,
        ],
      ],
      'iconset' => ['style' => 'fontawesome:2x'],
      'appearance' => ['orientation' => 'h', 'show_name' => FALSE],
      'link_attributes' => ['target' => '<none>', 'rel' => '<none>'],
    ]);
    $build = $block->build();
    $this->setRawContent((string) $this->container->get('renderer')->renderRoot($build));

    $links = $this->cssSelect('a.social-media-link-icon--website');
    $this->assertCount(1, $links);
    $this->assertSame('https://example.com?a=1&b=2', (string) $links[0]['href']);
  }

}
