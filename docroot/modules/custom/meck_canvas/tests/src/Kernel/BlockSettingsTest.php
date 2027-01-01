<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Kernel;

use Drupal\canvas\ComponentDoesNotMeetRequirementsException;
use Drupal\canvas\Entity\Component;
use Drupal\canvas\Plugin\Canvas\ComponentSource\BlockComponentDiscovery;
use Drupal\filter\Entity\FilterFormat;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\Tests\canvas\Traits\GenerateComponentConfigTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Meck blocks in Drupal Canvas: offered, and nothing lost when edited.
 *
 * Covers patches/canvas-block-settings.patch,
 * patches/canvas-untouched-choices.patch and
 * patches/canvas-empty-block-note.patch.
 */
#[Group('meck_canvas')]
#[RunTestsInSeparateProcesses]
class BlockSettingsTest extends CanvasKernelTestBase {

  use GenerateComponentConfigTrait;
  use UserCreationTrait;

  /**
   * Modules whose blocks editors place on pages.
   */
  private const MODULES = [
    'board_vacancies', 'budget_at_a_glance', 'contact_router',
    'data_stat_cards', 'document_list', 'due_date_reminder', 'faq_list',
    'fee_schedule', 'holiday_schedule', 'image_long_description',
    'interactive_timeline', 'job_listings', 'language_access_notice',
    'league_schedule', 'location_map_card', 'meck_accordion',
    'meck_air_quality', 'meck_aq_data_widgets', 'meck_banner_cta',
    'meck_budget_book', 'meck_commissioner_cards', 'meck_department_listing',
    'meck_director_card', 'meck_events_listing', 'meck_facility_cards',
    'meck_hero_search', 'meck_historic_property_cards', 'meck_icon_cta',
    'meck_listing_filter', 'meck_news_listing', 'meck_not_found_feedback',
    'meck_ordinance', 'meck_ordinance_listing', 'meck_page_alert',
    'meck_page_feedback', 'meck_park', 'meck_services_cards',
    'meck_services_hero', 'meck_tabs', 'meck_waste_search',
    'office_hours_card', 'pdf_alternative', 'plain_language',
    'preparedness_checklist', 'project_status_tracker', 'property_map',
    'rammer_jammer_panorammer', 'ravnur_live_stream',
    'responsive_google_map', 'responsive_photo_gallery',
    'responsive_table_builder', 'responsive_youtube',
    'responsive_youtube_gallery', 'road_closures', 'staff_directory',
    'step_by_step_guide', 'tournament_bracket', 'volunteer_opportunities',
  ];

  /**
   * {@inheritdoc}
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'field', 'taxonomy'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'taxonomy_term', 'path_alias', 'media', 'file'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['node', 'filter']);
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();
  }

  /**
   * Every Meck block that can stand alone is offered in Canvas.
   */
  public function testOffered(): void {
    \Drupal::service('module_installer')->install(self::MODULES);
    $discovery = BlockComponentDiscovery::create(\Drupal::getContainer());
    $problems = [];
    foreach (\Drupal::service('plugin.manager.block')->getDefinitions() as $id => $definition) {
      if (!in_array($definition['provider'], self::MODULES, TRUE)) {
        continue;
      }
      try {
        $discovery->checkRequirements($id);
      }
      catch (ComponentDoesNotMeetRequirementsException $e) {
        $problems[$id] = $e->getMessages();
      }
    }
    $this->assertSame([], $problems);
  }

  /**
   * Sends a block's settings to the editor and back.
   *
   * @param string $id
   *   The block.
   * @param array $settings
   *   The saved settings that differ from the defaults.
   * @param callable|null $edit
   *   Changes the form values, as an editor does.
   *
   * @return array
   *   The settings that were saved, and those that come back.
   */
  private function edit(string $id, array $settings, ?callable $edit = NULL): array {
    $component = Component::load("block.$id");
    $this->assertNotNull($component, $id);
    $saved = $settings + ['label' => 'Test', 'label_display' => '0'] + $component->get('settings')['default_settings'];
    unset($saved['id'], $saved['provider']);
    $model = $component->getComponentSource()->inputToClientModel($saved);
    // The browser gets JSON and sends JSON.
    $model = json_decode((string) json_encode($model), TRUE);
    if ($edit) {
      $edit($model['resolved']);
    }
    \Drupal::entityTypeManager()->getStorage('component')->resetCache();
    $component = Component::load("block.$id");
    $source = $component->getComponentSource();
    $uuid = \Drupal::service('uuid')->generate();
    $back = $source->clientModelToInput($uuid, $component, $model, NULL);
    $this->assertSame('', (string) $source->validateComponentInput($back, $uuid, NULL), $id);
    return [$saved, $back];
  }

  /**
   * The editor sends "undefined" for a choice that nobody touched.
   */
  public function testUntouchedChoice(): void {
    \Drupal::service('module_installer')->install(['meck_canvas', 'image_long_description']);
    $this->generateComponentConfig();
    $this->setUpCurrentUser([], [], TRUE);
    $component = Component::load('block.image_long_description');
    $source = $component->getComponentSource();
    $settings = array_diff_key($component->get('settings')['default_settings'], ['id' => 1, 'provider' => 1]);
    $messages = [];
    foreach (['undefined', 'custom', 'nonsense'] as $choice) {
      $model = json_decode((string) json_encode($source->inputToClientModel($settings)), TRUE);
      $model['resolved']['data']['picture']['alt_mode'] = $choice;
      $model['resolved']['data']['intro']['heading'] = 'Map';
      $uuid = \Drupal::service('uuid')->generate();
      $back = $source->clientModelToInput($uuid, $component, $model, NULL);
      $messages[$choice] = str_contains((string) $source->validateComponentInput($back, $uuid, NULL), 'is not allowed');
      $this->assertSame('Map', $back['data']['heading']);
    }
    $this->assertSame(['undefined' => FALSE, 'custom' => FALSE, 'nonsense' => TRUE], $messages);
  }

  /**
   * An empty list shows a note to editors, and nothing to visitors.
   */
  public function testEmptyBlockNote(): void {
    \Drupal::service('module_installer')->install(['meck_canvas', 'meck_events_listing', 'meck_news_listing']);
    $this->generateComponentConfig();
    $this->setUpCurrentUser([], [], TRUE);
    foreach (['meck_events_listing', 'meck_news_listing'] as $id) {
      // The events listing says so to everyone (1.9.0).
      $own = $id === 'meck_events_listing';
      $component = Component::load("block.$id");
      $inputs = ['settings' => ['label' => 'Test', 'label_display' => '0'] + $component->get('settings')['default_settings']];
      foreach ([TRUE, FALSE] as $preview) {
        $build = $component->getComponentSource()->renderComponent($inputs, [], \Drupal::service('uuid')->generate(), $preview);
        $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
        $this->assertSame($own ? FALSE : $preview, str_contains($html, 'has nothing to show right now'), $id);
        $this->assertSame($own, str_contains($html, 'No Events Currently Scheduled'), $id);
      }
    }
  }

  /**
   * Opening, changing, adding and removing in the Canvas editor.
   */
  public function testEditing(): void {
    \Drupal::service('module_installer')->install([
      'meck_canvas', 'fee_schedule', 'meck_facility_cards', 'meck_news_listing',
      'meck_page_alert', 'responsive_youtube_gallery',
    ]);
    $this->generateComponentConfig();
    $this->setUpCurrentUser([], [], TRUE);
    $video = static fn(string $id, string $title): array => [
      'url' => "https://www.youtube.com/watch?v=$id",
      'title' => $title,
      'description' => '',
      'captions_verified' => FALSE,
      'transcript_url' => '',
      'poster_uuid' => '',
      'cc' => 'auto',
    ];
    $gallery = [
      'gallery_key' => 'abcd1234',
      'heading' => 'County videos',
      'videos' => [$video('BRLwEuMaHv0', 'One'), $video('u1rCC57Er6E', 'Two')],
    ];

    // Nothing changed: exactly what was saved, settings without a field too.
    foreach ([
      'responsive_youtube_gallery' => $gallery,
      'meck_page_alert' => ['heading' => 'Closed', 'width' => '75', 'place' => 'left'],
      'meck_news_listing' => ['departments' => ['a070d004-bc91-42da-bcc4-353413dafb24']],
    ] as $id => $settings) {
      [$saved, $back] = $this->edit($id, $settings);
      $this->assertEquals($saved, $back, $id);
    }

    // One change keeps the rest, in a form with a single "Add" button too.
    [, $back] = $this->edit('responsive_youtube_gallery', ['videos' => [$video('BRLwEuMaHv0', 'One')]] + $gallery, static function (array &$form): void {
      $form['heading_settings']['heading'] = 'New heading';
    });
    $this->assertSame('New heading', $back['heading']);
    $this->assertSame(['One'], array_column($back['videos'], 'title'));
    $this->assertSame('abcd1234', $back['gallery_key']);

    // Rows added or removed since the last save.
    [, $back] = $this->edit('responsive_youtube_gallery', $gallery, static function (array &$form) use ($video): void {
      $form['videos'][] = ['captions_verified' => 'false', 'weight' => 2] + $video('eQC_BYXoUKA', 'Three');
    });
    $this->assertSame(['One', 'Two', 'Three'], array_column($back['videos'], 'title'));
    $this->assertFalse($back['videos'][2]['captions_verified']);
    [, $back] = $this->edit('responsive_youtube_gallery', $gallery, static function (array &$form): void {
      unset($form['videos'][1]);
    });
    $this->assertSame(['One'], array_column($back['videos'], 'title'));

    // Checkboxes, on and off.
    foreach (['false' => FALSE, 'true' => TRUE] as $sent => $expected) {
      [, $back] = $this->edit('meck_news_listing', ['show_link' => !$expected], static function (array &$form) use ($sent): void {
        $form['link']['show_link'] = $sent;
      });
      $this->assertSame($expected, $back['show_link']);
    }
    [, $back] = $this->edit('meck_page_alert', ['heading' => 'Closed', 'width' => '75', 'place' => 'left'], static function (array &$form): void {
      $form['heading'] = 'Open';
    });
    $this->assertSame(['Open', '75', 'left'], [$back['heading'], $back['width'], $back['place']]);

    // A field group named like a field inside it.
    $data = Component::load('block.fee_schedule')->get('settings')['default_settings']['data'];
    $data = [
      'heading' => 'Fees',
      'intro' => 'Shelter fees.',
      'effective' => '2026-07-01',
      'reviewed' => '2026-07-01',
      'fees' => [['category' => 'Shelters', 'service' => 'Small shelter', 'fee' => '$50'] + ($data['fees'][0] ?? [])],
    ] + $data;
    [, $back] = $this->edit('fee_schedule', ['data' => $data], static function (array &$form): void {
      $form['data']['intro']['heading'] = 'Park fees';
      $form['data']['tools']['sortable'] = 'false';
    });
    $this->assertFalse($back['data']['sortable']);
    $this->assertSame(['Park fees', 'Shelter fees.'], [$back['data']['heading'], $back['data']['intro']]);

    // Settings changed on the way are not trusted.
    [, $back] = $this->edit('meck_page_alert', ['heading' => 'Closed'], static function (array &$form): void {
      $form['_saved'] = str_replace('Closed', 'Changed', $form['_saved']);
    });
    $this->assertSame('Closed', $back['heading']);
  }

}
