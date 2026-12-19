<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links_field\Kernel;

use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\views\Entity\View;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the default formatter in views that display fields.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class FormatterViewsTest extends KernelTestBase {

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
    'views',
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
      'cardinality' => FieldStorageConfig::CARDINALITY_UNLIMITED,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_social',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
      'label' => 'Follow us',
      'settings' => [
        'iconset' => 'fontawesome:2x',
        'platforms' => [
          'facebook' => ['enabled' => TRUE, 'description' => '', 'weight' => -10],
          'youtube' => ['enabled' => TRUE, 'description' => '', 'weight' => -9],
        ],
      ],
    ])->save();
  }

  /**
   * Tests that the links are rendered by a view that displays fields.
   *
   * @param bool $field_template
   *   The "Use field template" style setting of the views field.
   * @param array $values
   *   The field values of the entity.
   *
   * @dataProvider providerViewsField
   */
  #[DataProvider('providerViewsField')]
  public function testViewsField(bool $field_template, array $values): void {
    EntityTest::create(['field_social' => $values])->save();
    $this->createView($field_template);

    $view = Views::getView('social_media_links_field_test');
    $view->preview();
    $this->assertCount(1, $view->result);

    $this->setRawContent((string) $view->style_plugin->getField(0, 'field_social'));
    $this->assertPlatformList();
  }

  /**
   * Data provider for testViewsField().
   */
  public static function providerViewsField(): array {
    $list_widget = [
      [
        'platform_values' => [
          'facebook' => ['value' => 'example'],
          'youtube' => ['value' => 'example'],
        ],
      ],
    ];
    $select_widget = [
      ['platform' => 'facebook', 'value' => 'example'],
      ['platform' => 'youtube', 'value' => 'example'],
    ];

    return [
      'list widget values' => [FALSE, $list_widget],
      'list widget values, field template' => [TRUE, $list_widget],
      'select widget values' => [FALSE, $select_widget],
      'select widget values, field template' => [TRUE, $select_widget],
    ];
  }

  /**
   * Tests that a view outputs nothing for an entity without links.
   */
  public function testViewsFieldWithoutValues(): void {
    EntityTest::create()->save();
    $this->createView(FALSE);

    $view = Views::getView('social_media_links_field_test');
    $view->preview();
    $this->assertCount(1, $view->result);
    $this->assertSame('', trim((string) $view->style_plugin->getField(0, 'field_social')));
  }

  /**
   * Tests that the markup on an entity display has not changed.
   *
   * The formatter has never used the field template, so there is neither a
   * field wrapper nor a field label around the list.
   */
  public function testEntityDisplayMarkup(): void {
    $entity = EntityTest::create([
      'field_social' => [
        [
          'platform_values' => [
            'facebook' => ['value' => 'example'],
            'youtube' => ['value' => 'example'],
          ],
        ],
      ],
    ]);
    $entity->save();

    $build = $entity->get('field_social')->view([
      'type' => 'social_media_links_field_default',
      'label' => 'above',
    ]);
    $this->assertArrayNotHasKey('#theme', $build);
    $this->assertSame('social_media_links_platforms', $build[0]['#theme']);

    $output = trim((string) $this->container->get('renderer')->renderRoot($build));
    $this->setRawContent($output);
    $this->assertPlatformList();
    $this->assertStringStartsWith('<ul', $output);
    $this->assertStringEndsWith('</ul>', $output);
    $this->assertStringNotContainsString('Follow us', $output);
    $this->assertContains('social_media_links/social_media_links.theme', $build['#attached']['library']);
  }

  /**
   * Asserts that the content holds exactly one list with both platform links.
   */
  private function assertPlatformList(): void {
    $this->assertCount(1, $this->cssSelect('ul.social-media-links--platforms'));
    $this->assertCount(2, $this->cssSelect('ul.social-media-links--platforms > li'));

    $facebook = $this->cssSelect('a.social-media-link-icon--facebook');
    $this->assertCount(1, $facebook);
    $this->assertSame('https://www.facebook.com/example', (string) $facebook[0]['href']);

    $youtube = $this->cssSelect('a.social-media-link-icon--youtube');
    $this->assertCount(1, $youtube);
    $this->assertSame('https://www.youtube.com/example', (string) $youtube[0]['href']);
  }

  /**
   * Creates a view of test entities that displays the social media field.
   *
   * @param bool $field_template
   *   The "Use field template" style setting of the views field.
   */
  private function createView(bool $field_template): void {
    View::create([
      'id' => 'social_media_links_field_test',
      'label' => 'Social Media Links field test',
      'base_table' => 'entity_test',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_title' => 'Default',
          'display_plugin' => 'default',
          'position' => 0,
          'display_options' => [
            'row' => ['type' => 'fields'],
            'fields' => [
              'field_social' => [
                'id' => 'field_social',
                'table' => 'entity_test__field_social',
                'field' => 'field_social',
                'plugin_id' => 'field',
                'type' => 'social_media_links_field_default',
                'settings' => [
                  'appearance' => ['orientation' => 'h', 'show_name' => FALSE],
                  'link_attributes' => ['target' => '<none>', 'rel' => '<none>'],
                ],
                'field_api_classes' => $field_template,
              ],
            ],
          ],
        ],
      ],
    ])->save();
  }

}
