<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links_field\Kernel;

use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that field values are validated without going through a widget.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class RelativeUrlConstraintTest extends KernelTestBase {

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
      'field_name' => 'social',
      'entity_type' => 'entity_test',
      'type' => 'social_media_links_field',
    ])->save();
    FieldConfig::create([
      'field_name' => 'social',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
      'settings' => ['iconset' => 'fontawesome:2x', 'platforms' => []],
    ])->save();
  }

  /**
   * Tests the constraint against both ways a field item stores its values.
   *
   * @param array $item
   *   The field item value.
   * @param string[] $expected
   *   The property path of each expected violation.
   *
   * @dataProvider providerValues
   */
  #[DataProvider('providerValues')]
  public function testConstraint(array $item, array $expected): void {
    $entity = EntityTest::create(['social' => [$item]]);
    // Only this field: entity_test also reports its missing owner.
    $violations = $entity->validate()->getByField('social');

    $paths = [];
    foreach ($violations as $violation) {
      $paths[] = $violation->getPropertyPath();
      $this->assertStringContainsString('You should enter only the relative part', (string) $violation->getMessage());
    }
    $this->assertSame($expected, $paths);
  }

  /**
   * Data provider for testConstraint().
   */
  public static function providerValues(): array {
    return [
      'list: relative values' => [
        ['platform_values' => ['twitter' => ['value' => 'drupal'], 'facebook' => ['value' => '']]],
        [],
      ],
      'list: absolute URL for a platform with a URL prefix' => [
        ['platform_values' => ['twitter' => ['value' => 'https://twitter.com/drupal']]],
        ['social.0.platform_values'],
      ],
      'list: one violation per offending platform' => [
        [
          'platform_values' => [
            'twitter' => ['value' => 'https://twitter.com/drupal'],
            'github' => ['value' => 'drupal'],
            'facebook' => ['value' => '//facebook.com/drupal'],
          ],
        ],
        ['social.0.platform_values', 'social.0.platform_values'],
      ],
      'list: platforms without a URL prefix take a full URL' => [
        [
          'platform_values' => [
            'website' => ['value' => 'https://www.drupal.org'],
            'tumblr' => ['value' => 'https://drupal.tumblr.com'],
            'email' => ['value' => 'webmaster@example.com'],
          ],
        ],
        [],
      ],
      'list: platform with a generated URL prefix' => [
        [
          'platform_values' => [
            'contact' => ['value' => 'https://example.com/contact'],
            'rss' => ['value' => 'rss.xml'],
          ],
        ],
        ['social.0.platform_values'],
      ],
      'list: unknown platform and malformed entries are ignored' => [
        [
          'platform_values' => [
            'does_not_exist' => ['value' => 'https://example.com'],
            'twitter' => 'https://twitter.com/drupal',
            'github' => ['value' => ['nested']],
          ],
        ],
        [],
      ],
      'single: relative value' => [
        ['platform' => 'twitter', 'value' => 'drupal'],
        [],
      ],
      'single: absolute URL for a platform with a URL prefix' => [
        ['platform' => 'twitter', 'value' => 'https://twitter.com/drupal'],
        ['social.0.value'],
      ],
      'single: platform without a URL prefix takes a full URL' => [
        ['platform' => 'website', 'value' => 'https://www.drupal.org'],
        [],
      ],
      'single: unknown platform is ignored' => [
        ['platform' => 'does_not_exist', 'value' => 'https://example.com'],
        [],
      ],
    ];
  }

}
