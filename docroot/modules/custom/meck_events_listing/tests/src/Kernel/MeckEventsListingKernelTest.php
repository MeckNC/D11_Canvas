<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_events_listing\Kernel;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_events_listing\EventSource;
use Drupal\meck_events_listing\Plugin\Block\MeckEventsListingBlock;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use PHPUnit\Framework\Attributes\Group;

/**
 * Meck Events Listing: Datum settings, live vocabularies, card data, ids.
 *
 * 1.0.1: cards use only existing Event fields; nothing new is installed.
 *
 * @group meck_events_listing
 */
#[Group('meck_events_listing')]
class MeckEventsListingKernelTest extends KernelTestBase {

  use MediaTypeCreationTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'taxonomy', 'text', 'field', 'filter', 'views',
    'file', 'image', 'media',
  ];

  /**
   * Config names, entity types and node field storages before the install.
   */
  protected array $before = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'node', 'filter', 'taxonomy', 'image', 'media']);
    // Install the dependencies first so the snapshot only differs by what
    // meck_events_listing itself adds.
    \Drupal::service('module_installer')->install([
      'meck_component_base', 'meck_colors', 'meck_fontawesome', 'meck_buttons',
    ]);
    $this->before = $this->snapshot();
    \Drupal::service('module_installer')->install(['meck_events_listing']);
    $this->container = \Drupal::getContainer();
    $this->config('system.date')->set('timezone.default', 'America/New_York')->save();
    date_default_timezone_set('America/New_York');
    Html::resetSeenIds();
  }

  /**
   * Config names, entity type ids and node field storage names.
   */
  protected function snapshot(): array {
    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
    \Drupal::entityTypeManager()->clearCachedDefinitions();
    return [
      'config' => \Drupal::service('config.storage')->listAll(),
      'entity_types' => array_keys(\Drupal::entityTypeManager()->getDefinitions()),
      'node_fields' => array_keys(\Drupal::service('entity_field.manager')->getFieldStorageDefinitions('node')),
    ];
  }

  /**
   * A block instance.
   */
  protected function block(array $config = []): MeckEventsListingBlock {
    return \Drupal::service('plugin.manager.block')->createInstance('meck_events_listing', $config);
  }

  /**
   * Defaults are the Datum defaults; settings are the Datum settings.
   */
  public function testDatumDefaults(): void {
    $c = $this->block()->getConfiguration();
    $this->assertTrue($c['display_title']);
    $this->assertSame(4, $c['num_display'], 'Datum "Number to display" default is 4.');
    $this->assertTrue($c['display_images']);
    $this->assertTrue($c['display_address']);
    $this->assertSame('none', $c['pagination']);
    $this->assertSame('0', $c['label_display']);
    $keys = ['event_categories', 'facilities', 'age_groups', 'program_types', 'title', 'link_title', 'link_url'];
    foreach ($keys as $key) {
      $this->assertArrayHasKey($key, $c);
    }
    $this->assertSame(['all', 'all', 'all', 'all'], MeckEventsListingBlock::viewArguments(MeckEventsListingBlock::normalize([])));
    $u1 = '11111111-1111-4111-8111-111111111111';
    $u2 = '22222222-2222-4222-8222-222222222222';
    $args = MeckEventsListingBlock::viewArguments(MeckEventsListingBlock::normalize([
      'event_categories' => [$u1, $u2],
      'program_types' => [$u2, 'not-a-uuid'],
    ]));
    $this->assertSame([$u1 . '+' . $u2, 'all', 'all', $u2], $args, 'Same argument order and "+" separator as EventsViewsBlock.');
    $this->assertSame(1, MeckEventsListingBlock::normalize(['num_display' => 0])['num_display']);
    $this->assertSame('pager', MeckEventsListingBlock::normalize(['pagination' => 'pager'])['pagination']);
  }

  /**
   * Card-grid columns: 2, 3 or 4, default 3.
   */
  public function testColumns(): void {
    $this->assertSame(3, $this->block()->getConfiguration()['columns']);
    $this->assertSame(4, MeckEventsListingBlock::normalize(['columns' => '4'])['columns']);
    $this->assertSame(2, MeckEventsListingBlock::normalize(['columns' => 2])['columns']);
    $this->assertSame(3, MeckEventsListingBlock::normalize(['columns' => 5])['columns']);
    $this->assertSame(3, MeckEventsListingBlock::normalize(['columns' => 1])['columns']);
    $form = $this->block(['columns' => 4])->blockForm([], new FormState());
    $this->assertSame([2, 3, 4], array_keys($form['columns']['#options']));
    $this->assertSame(4, $form['columns']['#default_value']);
  }

  /**
   * The module adds no config, no fields and no entity types (Mike, Nov 21).
   */
  public function testNoNewConfigOrFields(): void {
    $after = $this->snapshot();
    $this->assertSame([], array_values(array_diff($after['config'], $this->before['config'])), 'No config objects installed.');
    $this->assertSame([], array_values(array_diff($after['entity_types'], $this->before['entity_types'])), 'No entity types.');
    $this->assertSame([], array_values(array_diff($after['node_fields'], $this->before['node_fields'])), 'No node fields.');
    $this->assertNotContains('field_event_location_type', $after['node_fields']);
    $dir = \Drupal::service('extension.list.module')->getPath('meck_events_listing');
    $this->assertDirectoryDoesNotExist($dir . '/config/install');
    $this->assertDirectoryDoesNotExist($dir . '/config/optional');
    $this->assertFileDoesNotExist($dir . '/meck_events_listing.install');
    // No code reads the dropped field idea.
    $code = '';
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
      if (preg_match('/\.(php|module|twig|js|yml)$/', $file->getFilename()) && !str_contains($file->getPathname(), '/tests/')) {
        $code .= file_get_contents($file->getPathname());
      }
    }
    $this->assertStringNotContainsString('field_event_location_type', $code);
    // Attendance comes only from the site's Attendance field, never inferred.
    $this->assertStringContainsString('field_event_attendance', $code);
  }

  /**
   * Filter options come from the real vocabularies at form time.
   */
  public function testVocabulariesAreReadLive(): void {
    Vocabulary::create(['vid' => 'events_category', 'name' => 'Event Category'])->save();
    Vocabulary::create(['vid' => 'age_group', 'name' => 'Age Group'])->save();
    $board = Term::create(['vid' => 'events_category', 'name' => 'Board of Elections', 'weight' => 1]);
    $board->save();
    $form = $this->block()->blockForm([], new FormState());
    $this->assertSame([$board->uuid() => 'Board of Elections'], $form['event_categories']['#options']);
    $this->assertTrue($form['event_categories']['#access']);
    $this->assertFalse($form['program_types']['#access'], 'A vocabulary the site does not have is hidden.');

    // A term added later shows up with no code change.
    $bocc = Term::create(['vid' => 'events_category', 'name' => 'BOCC', 'weight' => 0]);
    $bocc->save();
    $form = $this->block(['event_categories' => [$board->uuid()]])->blockForm([], new FormState());
    $this->assertSame([$bocc->uuid(), $board->uuid()], array_keys($form['event_categories']['#options']));
    $this->assertSame([$board->uuid()], $form['event_categories']['#default_value']);
    $keys = [
      'display_title', 'title', 'num_display', 'pagination', 'facilities',
      'age_groups', 'display_images', 'display_address', 'link',
    ];
    foreach ($keys as $key) {
      $this->assertArrayHasKey($key, $form);
    }
    $this->assertSame(['facility'], $form['facilities']['#selection_settings']['target_bundles']);
  }

  /**
   * Card data: AP dates and location fields.
   */
  public function testCardData(): void {
    /** @var \Drupal\meck_events_listing\EventSource $source */
    $source = \Drupal::service('meck_events_listing.source');
    $start = (new \DateTimeImmutable('2026-11-24 18:00', new \DateTimeZone('America/New_York')))->getTimestamp();
    $card = $source->card([
      'title' => 'Board meeting',
      'url' => '/event/board',
      'start' => (string) $start,
      'address' => '600 E 4th St',
    ]);
    $this->assertSame('2026-11-24', $card['date']);
    $year = $this->container->get('meck_listings_date.formatter')->currentYear();
    $this->assertSame('Tuesday, Nov. 24' . ($year === '2026' ? '' : ', 2026'), $card['date_text']);
    $this->assertSame('6 p.m.', $card['time_text']);
    $this->assertSame('600 E 4th St', $card['address']);
    $this->assertSame([], $card['facilities']);
    $this->assertNull($card['image'], 'No image field value: no image area.');

    $no_location = $source->card(['title' => 'Board meeting', 'url' => '/e', 'start' => '2026-12-10T16:00:00Z']);
    $this->assertSame('', $no_location['address']);
    $this->assertSame([], $no_location['facilities']);
    $this->assertSame('2026-12-10', $no_location['date']);

    $facilities = [
      ['title' => 'Main Library', 'url' => '/node/8'],
      ['title' => 'County Office', 'url' => '/node/9'],
    ];
    $both = $source->card([
      'title' => 'Open house',
      'url' => '/event/open-house',
      'address' => '600 E 4th St',
      'facilities' => $facilities,
    ]);
    $this->assertSame($facilities, $both['facilities']);
    $this->assertSame('600 E 4th St', $both['address']);

    // The Address field's default value (Charlotte, NC, US) is no venue.
    $default = ['country_code' => 'US', 'locality' => 'Charlotte', 'administrative_area' => 'NC'];
    $this->assertSame('', EventSource::addressText($default));
    $this->assertSame('County Office, 600 E 4th St, Suite 200, North Entrance, Charlotte, NC 28202', EventSource::addressText([
      'organization' => 'County Office',
      'address_line1' => '600 E 4th St',
      'address_line2' => 'Suite 200',
      'address_line3' => 'North Entrance',
      'locality' => 'Charlotte',
      'administrative_area' => 'NC',
      'postal_code' => '28202',
    ]));
    $this->assertNull($source->card(['title' => '', 'url' => '/x']));

    $pic = $source->card([
      'title' => 'With image',
      'url' => '/i',
      'image' => [
        'src' => '/sites/default/files/a.png',
        'alt' => '',
        'width' => 10,
        'height' => 5,
        'tags' => ['media:7'],
      ],
    ]);
    $this->assertSame(['src' => '/sites/default/files/a.png', 'alt' => '', 'width' => 10, 'height' => 5], $pic['image'], 'Empty alt stays empty (decorative).');
    $this->assertSame(['media:7'], $pic['cache_tags']);
  }

  /**
   * 1.6.4: meetings that will not be held; never "cancelled" on a card.
   */
  public function testMeetingStatus(): void {
    $cases = [
      'Will not be held: Mecklenburg Board of County Commissioners Regular Meeting' => ['not_held', 'Mecklenburg Board of County Commissioners Regular Meeting'],
      'Cancelled: Board meeting' => ['not_held', 'Board meeting'],
      'CANCELED - Board meeting' => ['not_held', 'Board meeting'],
      'Board meeting (Cancelled)' => ['not_held', 'Board meeting'],
      "Board meeting \u{2013} Canceled" => ['not_held', 'Board meeting'],
      'Postponed: Budget public hearing' => ['postponed', 'Budget public hearing'],
      'Board meeting' => ['', 'Board meeting'],
      'Cancelled check clinic' => ['', 'Cancelled check clinic'],
      'Will not be held' => ['', 'Will not be held'],
    ];
    foreach ($cases as $title => $expected) {
      $this->assertSame($expected, EventSource::status($title), $title);
    }

    /** @var \Drupal\meck_events_listing\EventSource $source */
    $source = \Drupal::service('meck_events_listing.source');
    $card = $source->card(['title' => 'Cancelled: Board meeting', 'url' => '/e', 'attendance' => 'hybrid']);
    $this->assertSame('Board meeting', $card['title']);
    $this->assertSame('not_held', $card['status']);
    $this->assertSame('Will not be held', $card['status_text']);
    $build = [
      '#type' => 'component',
      '#component' => 'meck_events_listing:meck_event_card',
      '#props' => ['card' => $card, 'level' => 3, 'icons' => []],
    ];
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('Will not be held', $html);
    $this->assertStringContainsString('event-card--status', $html);
    $this->assertStringNotContainsString('event-card--hybrid', $html, 'The status band takes the place of the attendance band.');
    $this->assertDoesNotMatchRegularExpression('/cancel/i', $html, 'A card never says cancelled.');

    $plain = $source->card(['title' => 'Board meeting', 'url' => '/e', 'attendance' => 'online']);
    $this->assertSame('', $plain['status']);
    $this->assertSame('', $plain['status_text']);
  }

  /**
   * The card image: the media's own alt, '' when it has none, no file = none.
   */
  public function testImageAltFromMedia(): void {
    $this->setUpCurrentUser([], ['view media']);
    $type = $this->createMediaType('image', ['id' => 'photo']);
    $field = $type->getSource()->getSourceFieldDefinition($type)->getName();
    file_put_contents('public://bus.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    $file = File::create(['uri' => 'public://bus.png']);
    $file->save();
    /** @var \Drupal\meck_events_listing\CardImage $images */
    $images = \Drupal::service('meck_events_listing.card_image');

    $media = Media::create([
      'bundle' => 'photo',
      'name' => 'bus-fleet.png',
      $field => ['target_id' => $file->id(), 'alt' => 'Three county buses'],
    ]);
    $media->save();
    $image = $images->forMedia($media);
    $this->assertStringContainsString('bus.png', $image['src']);
    $this->assertSame('Three county buses', $image['alt']);
    $this->assertContains('media:' . $media->id(), $image['tags']);

    $media->set($field, ['target_id' => $file->id(), 'alt' => '']);
    $media->save();
    $this->assertSame('', $images->forMedia($media)['alt'], 'No alt text: decorative, never the file name.');

    unlink('public://bus.png');
    $media = Media::load($media->id());
    $this->assertNull($images->forMedia($media), 'File gone: no image area.');
    $this->assertNull($images->forNode(NULL));
  }

  /**
   * Without results the published page shows nothing (Datum behavior).
   */
  public function testEmptyAndUniqueIds(): void {
    $build = $this->block()->build();
    $this->assertSame('No Events Currently Scheduled', $build['#empty']);
    $this->assertEmpty($build['#grid'] ?? FALSE);
    $this->assertArrayHasKey('#cache', $build);
    $this->assertSame('No Meetings Currently Scheduled', $this->block(['empty_text' => 'No Meetings Currently Scheduled'])->build()['#empty']);

    $a = $this->block();
    $a->setInstanceId('aaaa-component');
    $b = $this->block();
    $b->setInstanceId('bbbb-component');
    $this->assertNotSame($a->htmlId(), $b->htmlId(), 'Two placements with the same settings get different ids.');
    $this->assertSame($a->htmlId(), $a->htmlId(), 'A placement keeps its id.');
    $this->assertMatchesRegularExpression('/^meck-el-[0-9a-f]{10}$/', $a->htmlId());
  }

  /**
   * Icons are Font Awesome webfont glyphs from meck_fontawesome.
   */
  public function testIcons(): void {
    $icons = MeckEventsListingBlock::icons();
    foreach (['calendar', 'clock', 'location', 'prev', 'next', 'arrow'] as $key) {
      $this->assertStringContainsString('class="meck-fa', (string) $icons[$key], $key);
      $this->assertStringContainsString('aria-hidden="true"', (string) $icons[$key], $key);
    }
  }


  /**
   * Attendance fills the Schema.org eventAttendanceMode unless one is typed.
   */
  public function testAttendanceSchema(): void {
    \Drupal::service('module_installer')->install(['options', 'meck_events_listing']);
    \Drupal\node\Entity\NodeType::create(['type' => 'event', 'name' => 'Event'])->save();
    \Drupal\field\Entity\FieldStorageConfig::create([
      'field_name' => 'field_event_attendance',
      'entity_type' => 'node',
      'type' => 'list_string',
      'settings' => ['allowed_values' => ['in_person' => 'In person', 'online' => 'Online', 'hybrid' => 'In person and online']],
    ])->save();
    \Drupal\field\Entity\FieldConfig::create([
      'field_name' => 'field_event_attendance',
      'entity_type' => 'node',
      'bundle' => 'event',
      'label' => 'Attendance',
    ])->save();
    \Drupal::moduleHandler()->loadInclude('meck_events_listing', 'module');
    $node = \Drupal\node\Entity\Node::create(['type' => 'event', 'title' => 'Meeting', 'field_event_attendance' => 'online']);

    $tags = [];
    $context = ['entity' => $node];
    meck_events_listing_metatags_alter($tags, $context);
    $this->assertSame('https://schema.org/OnlineEventAttendanceMode', $tags['schema_event_event_attendance_mode']);

    $tags = ['schema_event_event_attendance_mode' => 'https://schema.org/MixedEventAttendanceMode'];
    meck_events_listing_metatags_alter($tags, $context);
    $this->assertSame('https://schema.org/MixedEventAttendanceMode', $tags['schema_event_event_attendance_mode']);

    $node->set('field_event_attendance', NULL);
    $tags = [];
    meck_events_listing_metatags_alter($tags, $context);
    $this->assertArrayNotHasKey('schema_event_event_attendance_mode', $tags);

    // 1.6.3 (#992): the default title pattern gets no date without one, and
    // a title typed for the event is left alone.
    $tags = ['title' => '[node:title] | [site:name]'];
    meck_events_listing_metatags_alter($tags, $context);
    $this->assertSame('[node:title] | [site:name]', $tags['title']);
    $tags = ['title' => 'Special meeting'];
    meck_events_listing_metatags_alter($tags, $context);
    $this->assertSame('Special meeting', $tags['title']);
  }

  /**
   * One heading sequence with no skips, also inside Meck Tabbed (1.0.10).
   */
  public function testHeadingLevels(): void {
    $this->assertSame(['title' => 2, 'label' => 3, 'card' => 3], MeckEventsListingBlock::levels(TRUE));
    $this->assertSame(['title' => 2, 'label' => 2, 'card' => 2], MeckEventsListingBlock::levels(FALSE));
    $this->assertSame(['title' => 3, 'label' => 4, 'card' => 4], MeckEventsListingBlock::levels(TRUE, 3));
    $this->assertSame(['title' => 3, 'label' => 3, 'card' => 3], MeckEventsListingBlock::levels(FALSE, 3));
    $this->assertSame(['title' => 6, 'label' => 6, 'card' => 6], MeckEventsListingBlock::levels(TRUE, 6));
    // Under an H2 tabs heading with the title hidden: labels and list cards
    // are H3, grid cards H4 (before 1.0.10: H2 labels, H2 cards, H4 grid).
    $card = \Drupal::service('meck_events_listing.source')->card(['title' => 'Board meeting', 'url' => '/e', 'start' => '2026-12-10T16:00:00Z']);
    $source = $this->createMock(EventSource::class);
    $source->method('page')->willReturn(['items' => [$card], 'total' => 1, 'pager' => FALSE]);
    $source->method('upcoming')->willReturn([]);
    $this->container->set('meck_events_listing.source', $source);
    $build = $this->block(['display_title' => FALSE, 'meck_heading_base' => 3])->build();
    $this->assertSame(3, $build['#label_level']);
    $this->assertSame(3, $build['#card_level']);
    $settings = reset($build['#attached']['drupalSettings']['meckEventsListing']);
    $this->assertSame(4, $settings['cardLevel']);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('<h3 class="month-label"', $html);
    $this->assertStringContainsString('<h3 class="week-label"', $html);
    $this->assertStringContainsString('<h3 class="event-card__title"', $html);
    $this->assertStringNotContainsString('<h2', $html);

    // 1.5.0: a picked level wins over the automatic one; '' keeps it.
    $this->assertSame(['title' => 4, 'label' => 5, 'card' => 5], MeckEventsListingBlock::levels(TRUE, 3, '4'));
    $this->assertSame(['title' => 3, 'label' => 4, 'card' => 4], MeckEventsListingBlock::levels(TRUE, 3, ''));
    $build = $this->block([
      'title' => 'Events',
      'heading_level' => '4',
      'heading_display' => '2',
      'meck_heading_base' => 3,
    ])->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertMatchesRegularExpression('#<h4 class="meck-events-listing__title meckco-heading-2" id="[^"]+">Events</h4>#', $html);
    $this->assertStringContainsString('<h5 class="event-card__title"', $html);
    $build = $this->block(['title' => 'Events'])->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertMatchesRegularExpression('#<h2 class="meck-events-listing__title" id="[^"]+">Events</h2>#', $html);
    $build = $this->block(['title' => 'Events', 'heading_display' => 'hidden'])->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('class="meck-events-listing__title visually-hidden"', $html);
    $this->assertSame('', MeckEventsListingBlock::normalize(['heading_level' => '9'])['heading_level']);
  }

  /**
   * 1.4.0: the search row (Figma Events) and the Hybrid band.
   */
  public function testSearchRow(): void {
    $this->assertFalse($this->block()->getConfiguration()['show_search'], 'Off by default.');
    $this->assertSame('Hybrid', EventSource::ATTENDANCE['hybrid']);
    $request = \Symfony\Component\HttpFoundation\Request::create('/events', 'GET', ['event_search' => 'board', 'event_sort' => 'latest']);
    $request->setSession(new \Symfony\Component\HttpFoundation\Session\Session(new \Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
    \Drupal::requestStack()->push($request);
    $card = \Drupal::service('meck_events_listing.source')->card(['title' => 'Board meeting', 'url' => '/e', 'start' => '2026-12-10T16:00:00Z', 'attendance' => 'hybrid']);
    $source = $this->createMock(EventSource::class);
    $source->expects($this->once())->method('page')
      ->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), 'board', 'latest')
      ->willReturn(['items' => [$card], 'total' => 25, 'pager' => TRUE, 'range' => ['start' => 1, 'end' => 1, 'total' => 25]]);
    $source->expects($this->once())->method('upcoming')
      ->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), 'board')
      ->willReturn([]);
    $this->container->set('meck_events_listing.source', $source);
    $build = $this->block(['show_search' => TRUE, 'pagination' => 'pager'])->build();
    $this->assertContains('url.query_args:event_search', $build['#cache']['contexts']);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('role="search"', $html);
    $this->assertStringContainsString('name="event_search" value="board"', $html);
    $this->assertMatchesRegularExpression('/<option value="latest" selected>Latest first<\/option>/', $html);
    $this->assertStringContainsString('1 - 1 of 25 Results', $html);
    $this->assertStringContainsString('event-card--hybrid', $html);
    $this->assertMatchesRegularExpression('/event-card__band"><span class="visually-hidden">Attendance: <\/span>Hybrid</', $html);
    // No Attendance: no empty band (1.4.2).
    $plain = \Drupal::service('meck_events_listing.source')->card(['title' => 'Open house', 'url' => '/o', 'start' => '2026-12-11T16:00:00Z']);
    $card_build = ['#theme' => 'meck_event_card', '#card' => $plain, '#level' => 3, '#icons' => []];
    $card_html = (string) $this->container->get('renderer')->renderInIsolation($card_build);
    $this->assertStringNotContainsString('event-card__band', $card_html);
    $this->assertMatchesRegularExpression('/meck-listing-search__row">.*meck-listing-search__input.*meck-listing-search__submit.*meck-listing-search__sort.*<\/form>/s', $html);
    \Drupal::requestStack()->pop();
  }

  /**
   * 1.7.0: "Displaying 1 - 6 of 54" above the List view, no pager.
   */
  public function testCountLine(): void {
    $card = \Drupal::service('meck_events_listing.source')->card(['title' => 'Board meeting', 'url' => '/e', 'start' => '2026-12-10T16:00:00Z']);
    $source = $this->createMock(EventSource::class);
    $source->method('page')
      ->with($this->anything(), 6, FALSE)
      ->willReturn(['items' => [$card], 'total' => 54, 'pager' => FALSE, 'range' => ['start' => 1, 'end' => 6, 'total' => 54]]);
    $source->method('upcoming')->willReturn([]);
    $this->container->set('meck_events_listing.source', $source);
    $this->assertFalse($this->block()->getConfiguration()['show_count'], 'Off by default.');
    $build = $this->block(['show_count' => TRUE, 'num_display' => 6])->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('<p class="meck-listing-count">Displaying 1 - 6 of 54</p>', $html);
    $this->assertStringNotContainsString('pager', $html);
    $this->assertStringContainsString('data-mel-view="grid"', $html, 'The List / Grid toggle.');
    $html = (string) $this->container->get('renderer')->renderInIsolation($this->block(['num_display' => 6])->build());
    $this->assertStringNotContainsString('meck-listing-count', $html);
  }

}
