<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Functional;

use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\social_media_links\Plugin\Config\Schema\Platforms;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the config schema related to social_media_links.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
#[CoversClass(Platforms::class)]
class ConfigSchemaTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'social_media_links',
    'config_translation',
    'block',
  ];

  /**
   * Tests that the Configuration Translation for platforms is available.
   *
   * @see hook_config_schema_info_alter
   */
  public function testConfigTranslationForPlatformsIsAvailable(): void {
    $id = $this->randomMachineName();
    $this->drupalPlaceBlock('social_media_links_block', [
      'label' => $this->randomString(),
      'id' => $id,
      'platforms' => [
        'email' => [
          'value' => 'test@example.org',
          'description' => '',
        ],
      ],
    ]);
    ConfigurableLanguage::createFromLangcode('de')->save();
    $this->drupalLogin($this->rootUser);
    $this->drupalGet("/admin/structure/block/manage/$id/translate/de/add");
    $this->assertSession()->responseContains("name=\"translation[config_names][block.block.$id][settings][platforms][email][value]\"");
    $this->assertSession()->fieldExists("translation[config_names][block.block.$id][settings][platforms][email][description]");
    // The platform is labelled with its name.
    $this->assertSession()->pageTextContains('E-Mail');
  }

  /**
   * Tests that the block form saves settings that match the schema.
   */
  public function testBlockFormSubmission(): void {
    $this->drupalLogin($this->rootUser);
    $this->drupalGet('admin/structure/block/add/social_media_links_block/stark');
    $this->submitForm([
      'id' => 'social',
      'region' => 'content',
      'settings[platforms][twitter][value]' => 'drupal',
      'settings[platforms][twitter][description]' => 'Drupal on X',
      'settings[appearance][show_name]' => TRUE,
      'settings[iconset][style]' => 'fontawesome:2x',
    ], 'Save block');

    // Strict schema checking is on, so the block is only saved when all of its
    // settings have a schema.
    $settings = $this->config('block.block.social')->get('settings');
    $this->assertSame('drupal', $settings['platforms']['twitter']['value']);
    $this->assertSame('Drupal on X', $settings['platforms']['twitter']['description']);
    $this->assertIsInt($settings['platforms']['twitter']['weight']);
    $this->assertTrue($settings['appearance']['show_name']);
    // The table of installed iconsets is not a setting.
    $this->assertSame(['style' => 'fontawesome:2x'], $settings['iconset']);

    $this->drupalGet('<front>');
    $this->assertSession()->elementExists('css', 'a.social-media-link-icon--twitter[href="https://x.com/drupal"]');
  }

}
