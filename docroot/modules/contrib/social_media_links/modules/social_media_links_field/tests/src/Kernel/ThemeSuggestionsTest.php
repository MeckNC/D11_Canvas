<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links_field\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the theme suggestions for the platforms list.
 *
 * @group social_media_links_field
 */
#[Group('social_media_links_field')]
#[RunTestsInSeparateProcesses]
final class ThemeSuggestionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'social_media_links',
    'social_media_links_field',
  ];

  /**
   * Tests that the block's custom suggestion is kept.
   */
  public function testBlockSuggestionIsKept(): void {
    $suggestions = $this->getSuggestions([
      'platforms' => [],
      'appearance' => ['suggestion' => 'footer'],
      'entity_type' => NULL,
      'entity_bundle' => NULL,
      'field_name' => NULL,
    ]);

    $this->assertSame(['social_media_links_platforms__footer'], $suggestions);
  }

  /**
   * Tests that the field suggestions are added to the existing ones.
   */
  public function testFieldSuggestionsAreAdded(): void {
    $suggestions = $this->getSuggestions([
      'platforms' => [],
      'appearance' => ['suggestion' => 'footer'],
      'entity_type' => 'node',
      'entity_bundle' => 'page',
      'field_name' => 'field_social',
    ]);

    $this->assertSame([
      'social_media_links_platforms__footer',
      'social_media_links_platforms__field_social',
      'social_media_links_platforms__node__page',
      'social_media_links_platforms__node__field_social',
      'social_media_links_platforms__node__field_social__page',
    ], $suggestions);
  }

  /**
   * Collects the suggestions the same way the theme manager does.
   *
   * @param array $variables
   *   The variables of the social_media_links_platforms theme hook.
   *
   * @return string[]
   *   The theme hook suggestions.
   */
  private function getSuggestions(array $variables): array {
    $hook = 'social_media_links_platforms';
    $module_handler = $this->container->get('module_handler');
    $suggestions = $module_handler->invokeAll('theme_suggestions_' . $hook, [$variables]);
    $module_handler->alter(['theme_suggestions', 'theme_suggestions_' . $hook], $suggestions, $variables, $hook);

    return $suggestions;
  }

}
