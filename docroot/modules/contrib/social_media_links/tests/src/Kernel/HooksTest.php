<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the hook implementations of the Social Media Links module.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class HooksTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'help',
    'social_media_links',
    'system',
    'user',
  ];

  /**
   * Tests hook_theme().
   */
  public function testTheme(): void {
    $registry = $this->container->get('theme.registry')->get();
    $this->assertArrayHasKey('social_media_links_platforms', $registry);
    $this->assertSame([], $registry['social_media_links_platforms']['variables']['platforms']);
    $this->assertSame([], $registry['social_media_links_platforms']['variables']['appearance']);
  }

  /**
   * Tests hook_theme_suggestions_HOOK().
   */
  public function testThemeSuggestions(): void {
    $module_handler = $this->container->get('module_handler');
    $hook = 'theme_suggestions_social_media_links_platforms';

    $this->assertSame([], $module_handler->invokeAll($hook, [['appearance' => []]]));
    $this->assertSame(
      ['social_media_links_platforms__footer'],
      $module_handler->invokeAll($hook, [['appearance' => ['suggestion' => 'footer']]])
    );
  }

  /**
   * Tests hook_preprocess_block().
   */
  public function testPreprocessBlock(): void {
    // The class is added once: the hook class and the procedural function for
    // older Drupal versions must not both run.
    $this->assertSame(1, substr_count($this->renderBlock('social_media_links_block'), 'block-social-media-links'));
    $this->assertStringNotContainsString('block-social-media-links', $this->renderBlock('system_powered_by_block'));
  }

  /**
   * Tests hook_help().
   */
  public function testHelp(): void {
    $module_handler = $this->container->get('module_handler');
    $route_match = $this->container->get('current_route_match');

    $help = (string) $module_handler->invoke('social_media_links', 'help', [
      'help.page.social_media_links',
      $route_match,
    ]);
    $this->assertStringContainsString('<h3>About</h3>', $help);
    $this->assertStringContainsString('<h3>Included icon sets</h3>', $help);

    $this->assertNull($module_handler->invoke('social_media_links', 'help', ['help.page.block', $route_match]));
  }

  /**
   * Tests hook_page_attachments().
   */
  public function testPageAttachments(): void {
    $attachments = [];
    $this->container->get('module_handler')->invokeAllWith('page_attachments', function (callable $hook, string $module) use (&$attachments): void {
      if ($module === 'social_media_links') {
        $hook($attachments);
      }
    });
    $this->assertSame(['social_media_links/social_media_links.theme'], $attachments['#attached']['library']);
  }

  /**
   * Tests that every function in the module files is a legacy hook.
   *
   * Drupal 11.5 and later raise a deprecation for a module file that holds
   * anything else.
   */
  public function testModuleFilesOnlyHoldLegacyHooks(): void {
    $this->enableModules(['social_media_links_field']);
    $functions = array_filter(get_defined_functions()['user'], static fn (string $function): bool => str_starts_with($function, 'social_media_links_'));
    $this->assertCount(7, $functions);
    foreach ($functions as $function) {
      $attributes = array_map(static fn (\ReflectionAttribute $attribute): string => $attribute->getName(), (new \ReflectionFunction($function))->getAttributes());
      $this->assertContains('Drupal\\Core\\Hook\\Attribute\\LegacyHook', $attributes, $function);
    }
  }

  /**
   * Renders a block through the block theme hook.
   *
   * @param string $plugin_id
   *   The block plugin ID.
   *
   * @return string
   *   The rendered block.
   */
  private function renderBlock(string $plugin_id): string {
    $build = [
      '#theme' => 'block',
      '#configuration' => [
        'provider' => 'social_media_links',
        'label' => 'Test',
        'label_display' => FALSE,
      ],
      '#plugin_id' => $plugin_id,
      '#base_plugin_id' => $plugin_id,
      '#derivative_plugin_id' => NULL,
      '#id' => 'test',
      'content' => ['#markup' => 'Content'],
    ];
    return (string) $this->container->get('renderer')->renderRoot($build);
  }

}
