<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the URLs that are generated from the platform values.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class PlatformUrlTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'social_media_links'];

  /**
   * Tests that special characters in a value are kept in the URL.
   */
  public function testSpecialCharactersInValue(): void {
    $values = [
      'linkedin' => "school/st.-john's-university",
      'email' => "o'brien@example.com",
      'contact' => "contact/o'brien",
      'youtube' => 'watch?v=abc&list=def',
    ];

    $settings = [];
    foreach ($values as $platform_id => $value) {
      $settings[$platform_id] = ['value' => $value, 'weight' => 0];
    }
    $platforms = $this->container->get('plugin.manager.social_media_links.platform')->getPlatformsWithValue($settings);

    $this->assertSame("https://www.linkedin.com/school/st.-john's-university", $platforms['linkedin']['url']);
    $this->assertSame("mailto:o'brien@example.com", $platforms['email']['url']);
    // Internal paths are percent-encoded by the URL generator.
    $this->assertStringEndsWith('/contact/o%27brien', $platforms['contact']['url']);
    $this->assertSame('https://www.youtube.com/watch?v=abc&list=def', $platforms['youtube']['url']);

    // getValue() still returns the escaped value.
    $this->assertSame('school/st.-john&#039;s-university', $platforms['linkedin']['instance']->getValue());

    // The template escapes the URL exactly once.
    $build = [
      '#theme' => 'social_media_links_platforms',
      '#platforms' => $platforms,
      '#appearance' => ['orientation' => 'h', 'show_name' => FALSE],
    ];
    $output = (string) $this->container->get('renderer')->renderRoot($build);

    $this->assertStringContainsString('href="https://www.linkedin.com/school/st.-john&#039;s-university"', $output);
    $this->assertStringContainsString('href="mailto:o&#039;brien@example.com"', $output);
    $this->assertStringContainsString('href="https://www.youtube.com/watch?v=abc&amp;list=def"', $output);
    $this->assertStringNotContainsString('&amp;#039;', $output);
  }

}
