<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\block\Entity\Block;
use Drupal\Core\Config\Schema\Mapping;
use Drupal\KernelTests\KernelTestBase;
use Drupal\social_media_links\Plugin\Config\Schema\Platforms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the configuration schema of the block settings.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
#[CoversClass(Platforms::class)]
final class BlockConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'social_media_links', 'system', 'user'];

  /**
   * Block settings as the block form submits them.
   *
   * @return array
   *   The block settings.
   */
  private function blockSettings(): array {
    return [
      'label' => 'Follow us',
      'platforms' => [
        'twitter' => [
          'value' => 'drupal',
          'description' => 'Drupal on X',
          'weight' => '-9',
        ],
        'email' => [
          'value' => 'test@example.org',
          'description' => '',
          'weight' => '-10',
        ],
      ],
      'appearance' => [
        'orientation' => 'v',
        'show_name' => 1,
        'suggestion' => '',
      ],
      'link_attributes' => [
        'target' => '_blank',
        'rel' => 'nofollow',
      ],
      'iconset' => [
        'style' => 'fontawesome:2x',
      ],
    ];
  }

  /**
   * Tests that a block is saved with strict schema checking and typed values.
   */
  public function testBlockSettingsSchema(): void {
    $settings = $this->blockSettings();
    // A platform that no plugin provides, and the examples that were stored by
    // mistake before the schema was added.
    $settings['platforms']['removed_platform'] = [
      'value' => 'example',
      'description' => '',
      'weight' => '3',
    ];
    $settings['iconset']['installed_iconsets'] = [
      'fontawesome' => ['examples' => ''],
      'nouveller' => ['examples' => ''],
    ];

    // Saving fails with a schema error if any of the settings has no schema.
    Block::create([
      'id' => 'social',
      'theme' => 'stark',
      'region' => 'content',
      'plugin' => 'social_media_links_block',
      'settings' => $settings,
    ])->save();

    $saved = $this->config('block.block.social')->get('settings');
    $this->assertSame(-9, $saved['platforms']['twitter']['weight']);
    $this->assertSame(-10, $saved['platforms']['email']['weight']);
    $this->assertSame(3, $saved['platforms']['removed_platform']['weight']);
    $this->assertTrue($saved['appearance']['show_name']);
    $this->assertSame('v', $saved['appearance']['orientation']);
    $this->assertSame('fontawesome:2x', $saved['iconset']['style']);
  }

  /**
   * Tests that each platform is labelled with its name and is translatable.
   */
  public function testPlatformLabels(): void {
    $settings = $this->blockSettings();
    $settings['platforms']['removed_platform'] = ['value' => 'example'];

    /** @var \Drupal\Core\Config\TypedConfigManagerInterface $typed_config */
    $typed_config = $this->container->get('config.typed');
    $typed_data = $typed_config->createFromNameAndData('block.block.social', [
      'plugin' => 'social_media_links_block',
      'settings' => $settings,
    ]);

    $this->assertInstanceOf(Mapping::class, $typed_data);
    $platforms = $typed_data->get('settings.platforms');
    $this->assertInstanceOf(Platforms::class, $platforms);
    $this->assertSame('Platforms', (string) $platforms->getDataDefinition()->getLabel());
    $this->assertSame('X', (string) $platforms->get('twitter')->getDataDefinition()->getLabel());
    $this->assertSame('E-Mail', (string) $platforms->get('email')->getDataDefinition()->getLabel());
    // An unknown platform keeps the generic label.
    $this->assertSame('Platform settings', (string) $platforms->get('removed_platform')->getDataDefinition()->getLabel());

    foreach (['value', 'description'] as $key) {
      $definition = $platforms->get("twitter.$key")->getDataDefinition();
      $this->assertSame('label', $definition['type']);
      $this->assertTrue($definition['translatable']);
    }
    $this->assertSame('integer', $platforms->get('twitter.weight')->getDataDefinition()['type']);
  }

  /**
   * Tests the validation constraints of the block settings.
   */
  public function testConstraints(): void {
    $this->assertSame([], $this->settingsViolations($this->blockSettings()));

    // The defaults of the block plugin are valid as well.
    $defaults = $this->container->get('plugin.manager.block')
      ->createInstance('social_media_links_block')
      ->getConfiguration();
    $this->assertSame([], $this->settingsViolations($defaults));

    $settings = $this->blockSettings();
    $settings['appearance']['orientation'] = 'diagonal';
    $settings['link_attributes']['target'] = '_nowhere';
    $settings['link_attributes']['rel'] = 'unknown';
    $this->assertSame([
      'settings.appearance.orientation',
      'settings.link_attributes.rel',
      'settings.link_attributes.target',
    ], $this->settingsViolations($settings));
  }

  /**
   * Validates block settings against the schema.
   *
   * @param array $settings
   *   The block settings.
   *
   * @return string[]
   *   The sorted property paths below 'settings' that have a violation.
   */
  private function settingsViolations(array $settings): array {
    /** @var \Drupal\Core\Config\TypedConfigManagerInterface $typed_config */
    $typed_config = $this->container->get('config.typed');
    $typed_data = $typed_config->createFromNameAndData('block.block.social', [
      'plugin' => 'social_media_links_block',
      'settings' => $settings,
    ]);

    $paths = [];
    foreach ($typed_data->validate() as $violation) {
      $path = preg_replace('/^block\.block\.social\./', '', $violation->getPropertyPath());
      if (strpos($path, 'settings.') === 0) {
        $paths[] = $path;
      }
    }
    sort($paths);
    return $paths;
  }

}
