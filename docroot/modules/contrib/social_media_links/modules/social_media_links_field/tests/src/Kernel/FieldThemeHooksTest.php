<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links_field\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the theme registry changes of the Social Media Links Field module.
 *
 * The theme suggestions are covered by ThemeSuggestionsTest.
 *
 * @group social_media_links_field
 */
#[Group('social_media_links_field')]
#[RunTestsInSeparateProcesses]
final class FieldThemeHooksTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'social_media_links',
    'social_media_links_field',
    'system',
  ];

  /**
   * Tests hook_theme_registry_alter().
   */
  public function testThemeRegistryAlter(): void {
    $variables = $this->container->get('theme.registry')->get()['social_media_links_platforms']['variables'];
    foreach (['entity_type', 'entity_bundle', 'field_name'] as $name) {
      $this->assertArrayHasKey($name, $variables);
      $this->assertNull($variables[$name]);
    }
    // The variables of the base module are kept.
    $this->assertArrayHasKey('platforms', $variables);
    $this->assertArrayHasKey('appearance', $variables);
  }

}
