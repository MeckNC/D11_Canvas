<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Kernel;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\block\Entity\Block;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\filter\Entity\FilterFormat;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\media\Entity\Media;
use Drupal\meck_canvas\PageComparer;
use Drupal\meck_canvas\Picker;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\Tests\canvas\Traits\GenerateComponentConfigTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Moving pages from Layout Builder to Drupal Canvas, with the real Canvas.
 */
#[Group('meck_canvas')]
#[RunTestsInSeparateProcesses]
class ConversionTest extends CanvasKernelTestBase {

  use GenerateComponentConfigTrait;
  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'field', 'taxonomy', 'layout_discovery', 'layout_builder', 'meck_lb_hide'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'taxonomy_term', 'media', 'file', 'path_alias'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['node', 'filter', 'media', 'user']);
    $this->config('system.date')->set('timezone.default', 'America/New_York')->save();
    date_default_timezone_set('America/New_York');
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();
    Role::load(RoleInterface::ANONYMOUS_ID)->grantPermission('access content')->grantPermission('view media')->save();
    $this->createMediaType('image', ['id' => 'image']);
    foreach (['meck_news', 'meck_page'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
    }
    $this->addField('meck_news', 'field_details', 'text_with_summary');
    $this->addField('meck_news', 'field_published_date', 'datetime', ['datetime_type' => 'datetime']);
    $this->addField('meck_news', 'field_image', 'entity_reference', ['target_type' => 'media'], [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ]);
    \Drupal::service('module_installer')->install(['meck_canvas', 'meck_layouts', 'meck_news_listing', 'meck_accordion']);
    $display = \Drupal::service('entity_display.repository')->getViewDisplay('node', 'meck_page');
    assert($display instanceof EntityViewDisplayInterface);
    $display->enableLayoutBuilder()->setOverridable()->save();
    $this->generateComponentConfig();
  }

  /**
   * Adds a field to a content type.
   */
  private function addField(string $bundle, string $name, string $type, array $storage = [], array $settings = []): void {
    FieldStorageConfig::loadByName('node', $name) ?? FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'type' => $type,
      'settings' => $storage,
    ])->save();
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'bundle' => $bundle,
      'label' => $name,
      'settings' => $settings,
    ])->save();
  }

  /**
   * A photo.
   */
  private function photo(): Media {
    copy($this->root . '/core/tests/fixtures/files/image-test.png', 'public://photo.png');
    $file = File::create(['uri' => 'public://photo.png', 'status' => 1]);
    $file->save();
    $media = Media::create([
      'bundle' => 'image',
      'name' => 'Photo',
      'status' => 1,
      'field_media_image' => ['target_id' => $file->id(), 'alt' => 'A library'],
    ]);
    $media->save();
    return $media;
  }

  /**
   * A block in a section.
   */
  private function placed(string $id, array $configuration, int $weight = 0, array $additional = []): SectionComponent {
    $component = new SectionComponent(\Drupal::service('uuid')->generate(), 'column_one', [
      'id' => $id,
      'label' => $id,
      'label_display' => '0',
    ] + $configuration, $additional);
    return $component->setWeight($weight);
  }

  /**
   * Renders a page as a visitor sees it.
   */
  private function page(NodeInterface $node): string {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache();
    $node = $storage->load($node->id());
    $request = Request::create('/node/' . $node->id());
    $request->setSession(new Session(new MockArraySessionStorage()));
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, 'entity.node.canonical');
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, \Drupal::service('router.route_provider')->getRouteByName('entity.node.canonical'));
    $request->attributes->set('node', $node);
    $request->attributes->set('_raw_variables', new InputBag(['node' => $node->id()]));
    \Drupal::requestStack()->push($request);
    $build = \Drupal::entityTypeManager()->getViewBuilder('node')->view($node, 'full');
    return (string) \Drupal::service('renderer')->renderInIsolation($build);
  }

  /**
   * A news story shows from its fields, and Layout Builder can come back.
   */
  public function testNewsTemplate(): void {
    $builder = \Drupal::service('meck_canvas.template_builder');
    $template = $builder->build('meck_news');
    $this->assertFalse($template->status(), 'New templates are off.');
    $this->assertEntityIsValid($template);
    $node = Node::create([
      'type' => 'meck_news',
      'title' => 'Library & more',
      'field_published_date' => '2025-04-02T14:44:35',
      'field_details' => ['value' => '<h2>Hours</h2><table><tr><td>9</td></tr></table><iframe src="https://example.org/v"></iframe>', 'format' => 'full_html'],
      'field_image' => $this->photo()->id(),
      'field_news_buttons' => [['uri' => 'https://example.org/one', 'title' => 'One'], ['uri' => 'https://example.org/two', 'title' => 'Two']],
      'field_image_caption' => 'Opening day',
    ]);
    $node->save();
    $bare = Node::create(['type' => 'meck_news', 'title' => 'Only a title']);
    $bare->save();
    $this->assertStringNotContainsString('meck-news-header', $this->page($node));

    $template->setStatus(TRUE)->save();
    $html = $this->page($node);
    $this->assertStringContainsString('Library &amp; more</h1>', $html);
    $this->assertStringContainsString('Wednesday, April 2, 2025', $html);
    $this->assertStringContainsString('<h2>Hours</h2>', $html);
    $this->assertStringContainsString('<table>', $html);
    $this->assertStringContainsString('href="https://example.org/one"', $html);
    $this->assertStringContainsString('href="https://example.org/two"', $html);
    $this->assertStringContainsString('title="Video: Library &amp; more"', $html);
    $this->assertStringContainsString('photo.png', $html);
    $this->assertStringContainsString('alt="A library"', $html);
    $this->assertStringContainsString('Opening day', $html);
    // A story with only a title still shows.
    $html = $this->page($bare);
    $this->assertStringContainsString('Only a title</h1>', $html);
    $this->assertStringNotContainsString('<img', $html);

    $template->setStatus(FALSE)->save();
    $this->assertStringNotContainsString('meck-news-header', $this->page($node));
  }

  /**
   * A page's sections and blocks carry over with their content.
   */
  public function testPageConversion(): void {
    $photo = $this->photo();
    $node = Node::create(['type' => 'meck_page', 'title' => 'Records']);
    $node->set('layout_builder__layout', [
      new Section('meck_full_width', ['bg_color' => 'county_2020/purple', 'spacing_outer' => 'remove', 'spacing_inner' => 'md'], [
        $this->placed('meck_layouts_page_title', ['context_mapping' => ['entity' => 'layout_builder.entity']]),
      ]),
      new Section('meck_one_column', [], [
        $this->placed('meck_heading', ['heading' => 'Second', 'heading_level' => '3', 'accent' => ''], 5),
        $this->placed('meck_text', [
          'data' => [
            'text' => ['value' => '<h2>First</h2><table><tr><td>Fee</td></tr></table>', 'format' => 'full_html'],
            'width' => '75',
          ],
        ], 1),
        $this->placed('meck_gradient_hero', [
          'title' => 'For seniors',
          'summary' => 'Help at home.',
          'media_uuid' => $photo->uuid(),
          'gradient' => 'dark_teal',
          'gradient_side' => 'right',
          'button_label' => 'Find help',
          'button_uri' => 'https://example.org/help',
        ], 2),
        $this->placed('meck_embed_code', [
          'code' => '<div class="meck-embed"><script type="text/javascript" src="https://go.mecknc.gov/form/generate.js?id=3"></script></div>',
        ], 2),
        $this->placed('meck_icon_card', [
          'data' => [
            'heading' => 'Popular',
            'all_text' => 'All of them',
            'all_link' => 'https://example.org/all',
            'cards' => [
              ['title' => 'Taxes', 'icon' => 'house', 'link' => '/tax', 'description' => 'Pay', 'color' => 'county_2027/navy'],
              ['title' => 'Parks', 'icon' => 'tree', 'link' => 'https://example.org/parks'],
            ],
            'also_links' => [['text' => 'Library', 'link' => 'https://example.org/library']],
          ],
        ], 3),
        $this->placed('meck_cta', [
          'data' => [
            'columns' => '3',
            'cards' => [
              [
                'heading' => 'Hiring',
                'text' => 'Join us',
                'button_text' => 'See jobs',
                'link' => 'https://example.org/jobs',
                'bg_color' => 'county_2027/navy',
              ],
            ],
          ],
        ], 3),
        $this->placed('meck_button_block', [
          'buttons' => [['text' => 'Apply', 'link' => 'https://example.org/apply', 'style' => 'white', 'tone' => 'green']],
          'align' => 'center',
        ], 3),
        $this->placed('meck_text', ['data' => ['text' => ['value' => 'Secret', 'format' => 'full_html']]], 6, [
          'third_party_settings' => ['meck_lb_hide' => ['hidden' => 1]],
        ]),
        $this->placed('meck_quick_links', [
          'data' => [
            'heading' => 'Links',
            'tiles' => [
              ['label' => 'Call', 'link' => 'tel:311'],
              ['label' => 'Site', 'link' => 'https://example.org/site'],
            ],
            'browse_enabled' => FALSE,
          ],
        ], 7),
        $this->placed('meck_image_text', [
          'data' => [
            'items' => [
              [
                'media_uuid' => $photo->uuid(),
                'side' => 'right',
                'title' => 'Visit us',
                'text' => "One.\n\nTwo.",
                'link' => 'https://example.org/visit',
                'action_text' => 'Go',
                'action_style' => 'white:teal',
              ],
            ],
          ],
        ], 8),
        $this->placed('meck_image_text_card', [
          'data' => [
            'columns' => '4',
            'cards' => [
              [
                'title' => 'Card one',
                'media_uuid' => $photo->uuid(),
                'link' => 'https://example.org/card',
                'action_text' => 'Read',
                // Saved before the cards shared one style: shows as a link.
                'action_style' => 'solid:orange',
              ],
            ],
          ],
        ], 9),
      ]),
    ]);
    $node->save();
    $converter = \Drupal::service('meck_canvas.layout_converter');
    $result = $converter->convert($node);
    $this->assertSame([], $result['problems']);
    $this->assertSame(['a hidden meck_text block was left out'], $result['notes']);

    $template = \Drupal::service('meck_canvas.template_builder')->build('meck_page');
    $this->assertEntityIsValid($template);
    $node = Node::load($node->id());
    $node->set(TemplateBuilder::FIELD, $result['tree']);
    $this->assertCount(0, $node->get(TemplateBuilder::FIELD)->validate());
    $node->save();
    // The finished pages have the same words, links, photos and headings.
    $comparer = \Drupal::service('meck_canvas.page_comparer');
    $this->assertSame([], $comparer->missing($node, $template));
    $short = clone $node;
    $short->set(TemplateBuilder::FIELD, array_values(array_filter($result['tree'], static fn(array $item): bool => $item['component_id'] !== 'sdc.meck_canvas.text')));
    $this->assertStringContainsString('words missing: first, fee', implode($comparer->missing($short, $template)));
    // Each kind of loss is reported.
    $lost = PageComparer::difference(
      PageComparer::read('<h2>A</h2><a class="big" href="/x">A</a><img alt="B"><iframe src="/v"></iframe>'),
      PageComparer::read('<p>A A</p>'),
    );
    $this->assertSame([
      '1 links missing: /x',
      '1 link styles missing: big',
      '1 photos missing: alt "B"',
      '1 headings missing: h2 A',
      '1 embeds missing: iframe /v',
    ], $lost);
    // The story photo reads its alt text, once.
    $dam = 'ℹ︎␜entity:node:meck_news␝field_image␞␟entity␜␜entity:media:acquia_dam_image␝acquia_dam_image_item␞␟{src↠src_with_alternate_widths}';
    $this->assertStringEndsWith('{src↠src_with_alternate_widths,alt↠alt}', TemplateBuilder::withAlt(['expression' => $dam])['expression']);
    $this->assertStringEndsWith('{src↠src_with_alternate_widths,alt↠alt}', TemplateBuilder::withAlt(TemplateBuilder::withAlt(['expression' => $dam]))['expression']);
    // A DAM photo is the same photo whatever its alt text and query, but one
    // that loses its alt text is reported.
    $dam = static fn(string $query, string $alt): array => PageComparer::read('<img src="https://mecknc.widen.net/content/abc/web/West%20Rec.jpg?' . $query . '" alt="' . $alt . '">');
    $this->assertSame([], PageComparer::difference($dam('v=1', '2017:07:06'), $dam('v=1&alternateWidths=x', 'Summer art camp')));
    $this->assertSame([], PageComparer::difference($dam('v=1', ''), $dam('v=1', 'Pool')));
    $this->assertSame(['1 photos without alt text'], PageComparer::difference($dam('v=1', '2017:07:06'), $dam('v=1', '')));
    $this->assertSame(['1 photos missing: DAM photo /content/abc/web/West Rec.jpg'], PageComparer::difference($dam('v=1', 'A'), PageComparer::read('<p>A</p>')));
    // A title that ends in a space does not change a share link.
    $this->assertSame(PageComparer::spaces('https://x.com/intent/post?url=a&text=Top%20Stories'), PageComparer::spaces('https://x.com/intent/post?url=a&text=Top%20Stories%20'));
    $this->assertSame(PageComparer::spaces('mailto:?subject=A&body=b'), PageComparer::spaces('mailto:?subject=A%20&body=b'));
    $this->assertSame('/x', PageComparer::spaces('/x'));
    $skip = static fn(string $id, string $end): array => PageComparer::read("<a href=\"#$id\">Skip</a><p id=\"$end\"></p>");
    $this->assertSame([], PageComparer::difference($skip('a', 'a'), $skip('b', 'b')));
    $this->assertSame(['1 links missing: a link within the page'], PageComparer::difference($skip('a', 'a'), $skip('b', 'c')));
    $template->setStatus(TRUE)->save();

    $html = $this->page($node);
    $this->assertStringContainsString('meck-section--full-width', $html);
    $this->assertStringContainsString('Records</h1>', $html);
    $this->assertStringContainsString('<table>', $html);
    $this->assertStringContainsString('meck-text--w-75', $html);
    $this->assertLessThan(strpos($html, 'Second</h3>'), strpos($html, '<h2>First</h2>'), 'Blocks keep their order.');
    $this->assertStringNotContainsString('Secret', $html);
    $this->assertStringContainsString('href="tel:3-1-1"', $html);
    $this->assertSame(2, substr_count($html, 'meck-quick-links__item'));
    $this->assertStringContainsString('For seniors</h2>', $html);
    $this->assertStringContainsString('href="https://example.org/help"', $html);
    $this->assertStringContainsString('meck-button-block--center', $html);
    $this->assertSame(2, substr_count($html, 'class="mic__card"'));
    $this->assertStringContainsString('src="https://go.mecknc.gov/form/generate.js?id=3"', $html);
    $this->assertStringContainsString('--mic-c: var(--meck-county-2027-navy', $html);
    $this->assertStringContainsString('mic__also-link', $html);
    $this->assertStringContainsString('All of them', $html);
    $this->assertStringContainsString('--mcta-bg: var(--meck-county-2027-navy', $html);
    $this->assertStringContainsString('meck-button--green', $html);
    $this->assertStringContainsString('mit__item--image-right', $html);
    $this->assertStringContainsString('photo.png', $html);
    $this->assertStringContainsString('mitc--cols-4', $html);
    $this->assertStringContainsString('class="mitc__more" href="https://example.org/card"', $html);
    // The old layout is untouched.
    $this->assertCount(2, Node::load($node->id())->get('layout_builder__layout')->getSections());

  }

  /**
   * Turns on Layout Builder for a content type with a standard layout.
   */
  private function standard(string $bundle, array $sections): void {
    $display = \Drupal::service('entity_display.repository')->getViewDisplay('node', $bundle);
    assert($display instanceof LayoutBuilderEntityViewDisplay);
    $display->enableLayoutBuilder()->setOverridable()->save();
    $display->removeAllSections();
    foreach ($sections as $section) {
      $display->appendSection($section);
    }
    $display->save();
    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
  }

  /**
   * A field placed as in the standard layouts.
   */
  private function placedField(string $bundle, string $field, string $formatter, int $weight): SectionComponent {
    return $this->placed("field_block:node:$bundle:$field", [
      'formatter' => ['type' => $formatter, 'label' => 'hidden', 'settings' => [], 'third_party_settings' => []],
      'context_mapping' => ['entity' => 'layout_builder.entity'],
    ], $weight);
  }

  /**
   * Events and parks: the site's standard layout, then a page's own sections.
   */
  public function testStandardLayout(): void {
    NodeType::create(['type' => 'meck_event', 'name' => 'Event'])->save();
    $this->addField('meck_event', 'field_details', 'text_with_summary');
    $this->addField('meck_event', 'field_event_datetime', 'string');
    \Drupal::service('module_installer')->install(['meck_event_page']);
    $map = ['context_mapping' => ['entity' => 'layout_builder.entity']];
    $sections = [
      new Section('meck_full_width', [], [$this->placed('meck_event_banner', $map)]),
      new Section('meck_one_column', [], [
        $this->placed('meck_event_info', $map),
        $this->placedField('meck_event', 'field_details', 'text_default', 1),
        $this->placed('meck_event_contacts', $map, 2),
      ]),
    ];
    $this->standard('meck_event', $sections);
    $own = new Section('meck_one_column', [], [
      $this->placed('meck_text', ['data' => ['text' => ['value' => '<p>Bring water.</p>', 'format' => 'full_html']]]),
    ]);
    $event = [
      'type' => 'meck_event',
      'field_details' => ['value' => '<p>Walk the greenway.</p>', 'format' => 'full_html'],
      'field_event_dates' => [['start' => 2100000000, 'end' => 2100003600, 'place' => 'Library Room']],
      'field_event_contacts' => [['name' => 'Pat Lee', 'email' => 'parks@example.org']],
    ];
    $node = Node::create(['title' => 'Nature walk'] + $event);
    $node->save();
    $more = Node::create(['title' => 'Night walk'] + $event);
    $more->set('layout_builder__layout', [...$sections, $own])->save();
    $changed = Node::create(['title' => 'Odd walk'] + $event);
    $changed->set('layout_builder__layout', [$own])->save();

    $template = \Drupal::service('meck_canvas.template_builder')->build('meck_event');
    $this->assertEntityIsValid($template);
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache();
    $converter = \Drupal::service('meck_canvas.layout_converter');
    $this->assertSame([], $converter->convert($storage->load($node->id()))['tree']);
    $this->assertSame(['it changes the standard meck_event layout'], $converter->convert($storage->load($changed->id()))['problems']);
    $more = $storage->load($more->id());
    $result = $converter->convert($more);
    $this->assertSame([], $result['problems']);
    $this->assertCount(2, $result['tree']);
    $more->set(TemplateBuilder::FIELD, $result['tree'])->save();
    $comparer = \Drupal::service('meck_canvas.page_comparer');
    $this->assertSame([], $comparer->missing($more, $template));
    $this->assertSame([], $comparer->missing($storage->load($node->id()), $template));

    $template->setStatus(TRUE)->save();
    $html = $this->page($more);
    $this->assertStringNotContainsString('data-layout-builder', $html);
    foreach (['Night walk', 'Walk the greenway.', 'Library Room', 'Pat Lee', 'Bring water.'] as $text) {
      $this->assertStringContainsString($text, $html);
    }
    $this->assertStringNotContainsString('Bring water.', $this->page($node));
  }

  /**
   * Facilities: pages of sections that start with the standard ones.
   */
  public function testStartingSections(): void {
    NodeType::create(['type' => 'meck_facility', 'name' => 'Facility'])->save();
    $this->addField('meck_facility', 'field_details', 'text_with_summary');
    $this->addField('meck_facility', 'field_location', 'string');
    $this->standard('meck_facility', [
      new Section('meck_full_width', [], [$this->placed('meck_layouts_page_title', ['context_mapping' => ['entity' => 'layout_builder.entity']])]),
      new Section('meck_one_column', [], [
        $this->placedField('meck_facility', 'field_details', 'text_default', 1),
        $this->placedField('meck_facility', 'field_location', 'string', 2),
      ]),
    ]);
    $facility = [
      'type' => 'meck_facility',
      'field_details' => ['value' => '<p>Open daily.</p>', 'format' => 'full_html'],
      'field_location' => 'Second floor',
    ];
    $old = Node::create(['title' => 'Old center'] + $facility);
    $old->save();
    $template = \Drupal::service('meck_canvas.template_builder')->build('meck_facility');
    $this->assertEntityIsValid($template);
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache();
    $result = \Drupal::service('meck_canvas.layout_converter')->convert($storage->load($old->id()));
    $this->assertSame([], $result['problems']);
    $this->assertSame(['about', 'location'], array_values(array_filter(array_map(static fn(array $item): ?string => $item['inputs']['part'] ?? NULL, $result['tree']))));

    $template->setStatus(TRUE)->save();
    $new = Node::create(['title' => 'New center'] + $facility);
    $new->save();
    $this->assertCount(3, $new->get(TemplateBuilder::FIELD));
    $this->assertCount(0, $new->get(TemplateBuilder::FIELD)->validate());
    $html = $this->page($new);
    $this->assertStringContainsString('Open daily.', $html);
    $this->assertStringContainsString('Second floor', $html);
  }

  /**
   * Canvas pages keep the theme's title band, with one main heading.
   */
  public function testTitleBand(): void {
    $this->addField('meck_page', 'field_summary', 'string_long');
    \Drupal::service('module_installer')->install(['components', 'config_split', 'meck_typography']);
    \Drupal::service('theme_installer')->install(['meck_uswds']);
    \Drupal::theme()->setActiveTheme(\Drupal::service('theme.initialization')->initTheme('meck_uswds'));
    $node = Node::create(['type' => 'meck_page', 'title' => 'Records & more', 'field_summary' => 'Ask for a record.']);
    $title = $this->placed('meck_layouts_page_title', ['context_mapping' => ['entity' => 'layout_builder.entity']]);
    $text = $this->placed('meck_text', ['data' => ['text' => ['value' => '<p>Fees</p>', 'format' => 'full_html']]], 1);
    $node->set('layout_builder__layout', [new Section('meck_one_column', [], [$title, $text])]);
    $node->save();
    $bare = Node::create(['type' => 'meck_page', 'title' => 'New page']);
    $bare->save();
    $band = static function (string $html): string {
      preg_match('~<header class="meck-node-title.*?</header>~s', $html, $match);
      return preg_replace('/\s+/', ' ', $match[0] ?? '');
    };
    $before = $this->page($node);
    $this->assertStringContainsString('Ask for a record.', $band($before));

    $template = \Drupal::service('meck_canvas.template_builder')->build('meck_page');
    \Drupal::entityTypeManager()->getStorage('node')->resetCache();
    $node = Node::load($node->id());
    $node->set(TemplateBuilder::FIELD, \Drupal::service('meck_canvas.layout_converter')->convert($node)['tree'])->save();
    $template->setStatus(TRUE)->save();
    $after = $this->page($node);
    $this->assertStringNotContainsString('data-layout-builder', $after);
    $this->assertStringContainsString('Fees', $after);
    $this->assertSame($band($before), $band($after));
    $this->assertSame(1, substr_count($after, '<h1'));
    // A page without sections of its own still has its title.
    $html = $this->page($bare);
    $this->assertStringContainsString('New page</h1>', $band($html));
    $this->assertSame(1, substr_count($html, '<h1'));
  }

  /**
   * Canvas offers the blocks whose settings are fully described.
   */
  public function testOfferedBlocks(): void {
    $blocks = ['meck_tabs', 'responsive_youtube_gallery', 'ravnur_live_stream'];
    \Drupal::service('module_installer')->install($blocks);
    foreach ($blocks as $block) {
      $this->assertNotNull(\Drupal::entityTypeManager()->getStorage('component')->load("block.$block"), $block);
    }
    // Other scripts are never carried over.
    foreach (['https://evil.example/form/generate.js?id=3', 'https://go.mecknc.gov/form/generate.js?id=3"></script><script src="https://evil.example/x.js'] as $src) {
      $result = \Drupal::service('meck_canvas.layout_converter')->convertSections([
        new Section('meck_one_column', [], [$this->placed('meck_embed_code', ['code' => "<script src=\"$src\"></script>"])]),
      ]);
      $this->assertSame(['its embed code is not a go.mecknc.gov form'], $result['problems']);
    }
    // A frame of an approved service is a Web frame; others are not.
    $frame = fn(string $src): array => \Drupal::service('meck_canvas.layout_converter')->convertSections([
      new Section('meck_one_column', [], [$this->placed('meck_embed_code', ['code' => '<iframe class="border-0" src="' . $src . '" title="Boards &amp; more" width="100%" height="900" loading="lazy"></iframe>'])]),
    ]);
    $result = $frame('https://mecklenburg.granicus.com/boards/w/ba25/boards');
    $this->assertSame([], $result['problems']);
    $this->assertSame(['Boards & more', 900], [$result['tree'][1]['inputs']['title'], $result['tree'][1]['inputs']['height']]);
    $build = ['#type' => 'component', '#component' => 'meck_canvas:web_frame', '#props' => ['url' => 'https://mecklenburg.granicus.com/boards/w/ba25/boards', 'title' => 'Boards & more', 'height' => 900]];
    $this->assertStringContainsString('<iframe class="border-0" src="https://mecklenburg.granicus.com/boards/w/ba25/boards" title="Boards &amp; more" width="100%" height="900" loading="lazy">', (string) \Drupal::service('renderer')->renderInIsolation($build));
    $result = $frame('https://meck-sus-aqls-web-tst.azurewebsites.net');
    $this->assertSame([], $result['problems']);
    $this->assertSame('https://meck-sus-aqls-web-tst.azurewebsites.net/', $result['tree'][1]['inputs']['url']['uri'] ?? $result['tree'][1]['inputs']['url']);
    foreach (['https://meck-sus-aqls-web-tst.azurewebsites.net.evil.example/', 'https://granicus.com.evil.example/x', 'http://mecklenburg.granicus.com/x', 'https://evil.example/granicus.com/'] as $src) {
      $this->assertCount(1, $frame($src)['problems'], $src);
    }
    // Older saved settings are completed, with what was saved kept.
    $result = \Drupal::service('meck_canvas.layout_converter')->convertSections([
      new Section('meck_one_column', [], [
        $this->placed('meck_tabs', ['data' => ['heading' => 'What is new', 'tabs' => [['label' => 'News'], ['label' => 'Events', 'items' => ['views:gone:block_1']]]]]),
        $this->placed('responsive_youtube_gallery', ['videos' => [['url' => 'https://youtu.be/abcdefghijk', 'title' => 'One']]], 2),
        $this->placed('ravnur_live_stream', ['heading' => 'Live'], 3),
      ]),
    ]);
    $this->assertSame([], $result['problems']);
    $this->assertSame('Events', $result['tree'][1]['inputs']['data']['tabs'][1]['label']);
    $this->assertSame(['tabs stay the older Tabs: a tab shows views:gone:block_1'], $result['notes']);
    \Drupal::service('meck_canvas.template_builder')->build('meck_page');
    $node = Node::create(['type' => 'meck_page', 'title' => 'Home', TemplateBuilder::FIELD => $result['tree']]);
    $messages = array_map(static fn($v): string => $v->getPropertyPath() . ' ' . $v->getMessage(), iterator_to_array($node->get(TemplateBuilder::FIELD)->validate()));
    $this->assertSame([], $messages);
  }

  /**
   * Each tab becomes a component with its content inside.
   */
  public function testTabs(): void {
    \Drupal::service('module_installer')->install(['meck_tabs', 'block', 'block_content']);
    $this->generateComponentConfig();
    Block::create([
      'id' => 'hours',
      'theme' => 'stark',
      'plugin' => 'meck_text',
      'settings' => ['id' => 'meck_text', 'label' => 'Hours', 'label_display' => 'visible', 'data' => ['text' => ['value' => '<p>Open 9 a.m.</p>', 'format' => 'full_html']]],
    ])->save();
    // The Add window offers what goes inside, and only components that exist.
    foreach (Picker::INSIDE as $outer => $inner) {
      $this->assertNotNull(\Drupal::entityTypeManager()->getStorage('component')->load($outer), $outer);
      $this->assertNotNull(\Drupal::entityTypeManager()->getStorage('component')->load($inner), $inner);
    }
    $shared = '0c9f6f4e-8f4a-4a51-9f0e-6f3e0d8a7b11';
    $result = \Drupal::service('meck_canvas.layout_converter')->convertSections([
      new Section('meck_one_column', [], [
        $this->placed('meck_tabs', [
          'data' => [
            'heading' => 'What is new',
            'heading_level' => '3',
            'default_tab' => 'visit-us',
            'phone_mode' => 'stack',
            'accent_color' => 'county_2027/navy',
            'tabs' => [
              ['label' => 'News', 'icon' => 'newspaper', 'icon_style' => 'solid', 'view_all_text' => 'All news', 'view_all_link' => 'https://example.org/news', 'listing' => ['type' => 'news', 'count' => 6]],
              ['label' => 'Visit', 'slug' => 'visit-us', 'items' => ['block:hours', "block_content:$shared"]],
            ],
          ],
        ]),
      ]),
    ]);
    $this->assertSame([], $result['problems']);
    $this->assertSame(['a tab has its own copy of the block hours'], $result['notes']);
    $tree = $result['tree'];
    $this->assertSame([
      'sdc.meck_layouts.meck_one_column',
      'sdc.meck_canvas.tabs',
      'sdc.meck_canvas.tab',
      'block.meck_news_listing',
      'sdc.meck_canvas.tab',
      'sdc.meck_canvas.text',
      'block.meck_shared_block',
    ], array_column($tree, 'component_id'));
    $this->assertSame([$tree[1]['uuid'], $tree[2]['uuid'], $tree[1]['uuid'], $tree[4]['uuid'], $tree[4]['uuid']], array_column(array_slice($tree, 2), 'parent_uuid'));
    $this->assertSame(['tabs', 'content', 'tabs', 'content', 'content'], array_column(array_slice($tree, 2), 'slot'));
    $this->assertSame('county_2027/navy', $tree[1]['inputs']['accent_color']);
    $this->assertSame('visit-us', $tree[4]['inputs']['link_name']);
    $this->assertTrue($tree[4]['inputs']['open']);
    $this->assertSame($shared, $tree[6]['inputs']['item']);
    \Drupal::service('meck_canvas.template_builder')->build('meck_page')->setStatus(TRUE)->save();
    $node = Node::create(['type' => 'meck_page', 'title' => 'Home', TemplateBuilder::FIELD => $tree]);
    $this->assertSame([], array_map(static fn($v): string => $v->getPropertyPath() . ' ' . $v->getMessage(), iterator_to_array($node->get(TemplateBuilder::FIELD)->validate())));
    $node->save();
    $html = $this->page($node);
    $this->assertMatchesRegularExpression('/aria-selected="true"[^>]*data-slug="visit-us"/', $html);
    $this->assertSame(2, substr_count($html, 'role="tabpanel"'));
    $this->assertStringContainsString('Open 9 a.m.', $html);
    $this->assertStringNotContainsString('data-meck-tab=', $html);
  }

  /**
   * Blocks stay blocks where Canvas offers them; the rest stop the page.
   */
  public function testBlocksAndProblems(): void {
    $converter = \Drupal::service('meck_canvas.layout_converter');
    $result = $converter->convertSections([
      new Section('meck_one_column', [], [
        $this->placed('meck_news_listing', ['title' => 'News', 'layout' => 'block_3']),
      ]),
    ]);
    $this->assertSame([], $result['problems']);
    $this->assertSame('block.meck_news_listing', $result['tree'][1]['component_id']);
    $this->assertSame('block_3', $result['tree'][1]['inputs']['layout']);
    \Drupal::service('meck_canvas.template_builder')->build('meck_page');
    $node = Node::create(['type' => 'meck_page', 'title' => 'News', TemplateBuilder::FIELD => $result['tree']]);
    $this->assertCount(0, $node->get(TemplateBuilder::FIELD)->validate());
    $node->save();

    $result = $converter->convertSections([
      new Section('layout_onecol', [], []),
      new Section('meck_one_column', [], [
        $this->placed('system_powered_by_block', []),
        $this->placed('meck_heading', ['heading' => 'Odd', 'accent' => 'county_2020/gold']),
      ]),
    ]);
    $this->assertContains('section layout_onecol has no Canvas match yet', $result['problems']);
    $this->assertStringContainsString('does not offer "county_2020/gold"', implode($result['problems']));

    // An optional email left empty is an empty text; Canvas refuses NULL.
    $described = new \ReflectionMethod($converter, 'described');
    $this->assertSame('', $described->invoke($converter, NULL, ['type' => 'email']));
  }

}
