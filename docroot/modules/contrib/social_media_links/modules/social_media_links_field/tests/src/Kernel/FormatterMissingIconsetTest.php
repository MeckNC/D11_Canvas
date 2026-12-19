<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links_field\Kernel;

use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the field formatter when the field's iconset cannot be loaded.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class FormatterMissingIconsetTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'entity_test',
    'field',
    'social_media_links',
    'social_media_links_field',
    'system',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('user');

    FieldStorageConfig::create([
      'field_name' => 'field_social',
      'entity_type' => 'entity_test',
      'type' => 'social_media_links_field',
    ])->save();
    // The field is saved without an iconset, which is the field type default.
    FieldConfig::create([
      'field_name' => 'field_social',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ])->save();
  }

  /**
   * Tests that a field without a usable iconset renders nothing.
   */
  public function testMissingIconset(): void {
    // No iconset was ever selected.
    $this->assertSame('', $this->renderField(''));
    // The selected iconset plugin no longer exists.
    $this->assertSame('', $this->renderField('does_not_exist:2x'));
    // A valid iconset still renders the links.
    $this->assertStringContainsString('social-media-link-icon--twitter', $this->renderField('fontawesome:2x'));
  }

  /**
   * Renders the field with the given iconset field setting.
   *
   * @param string $iconset
   *   The iconset and style, as stored in the field settings.
   *
   * @return string
   *   The rendered HTML.
   */
  private function renderField(string $iconset): string {
    FieldConfig::loadByName('entity_test', 'entity_test', 'field_social')
      ->set('settings', ['iconset' => $iconset, 'platforms' => []])
      ->save();

    $entity = EntityTest::create([
      'field_social' => [
        ['platform' => 'twitter', 'value' => 'drupal', 'platform_values' => []],
      ],
    ]);
    $build = $entity->get('field_social')->view([
      'type' => 'social_media_links_field_default',
      'settings' => [
        'appearance' => ['orientation' => 'h', 'show_name' => FALSE],
        'link_attributes' => ['target' => '<none>', 'rel' => '<none>'],
      ],
    ]);
    return trim((string) $this->container->get('renderer')->renderRoot($build));
  }

}
