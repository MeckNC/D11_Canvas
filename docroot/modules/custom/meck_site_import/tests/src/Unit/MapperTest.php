<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_site_import\Unit;

use Drupal\Core\Site\Settings;
use Drupal\meck_site_import\Checker;
use Drupal\meck_site_import\Cleaner;
use Drupal\meck_site_import\LivePage;
use Drupal\meck_site_import\Mapper;
use Drupal\meck_site_import\Source;
use Drupal\Tests\UnitTestCase;

/**
 * Old pages become Meck components, with no old styles.
 *
 * @group meck_site_import
 */
final class MapperTest extends UnitTestCase {

  private string $folder;

  protected function setUp(): void {
    parent::setUp();
    $this->folder = sys_get_temp_dir() . '/msi' . uniqid();
    mkdir("$this->folder/bocc", 0700, TRUE);
    $lines = [
      ['kind' => 'site', 'front' => '/node/1'],
      ['kind' => 'node', 'nid' => 1, 'type' => 'page', 'title' => 'Jane', 'alias' => '/Jane-Sample', 'layout' => [], 'fields' => [], 'x' => '/who#spot'],
      ['kind' => 'node', 'nid' => 256, 'type' => 'page', 'title' => 'Elaine Powell', 'alias' => '/Elaine-Powell', 'layout' => [], 'fields' => []],
      ['kind' => 'end'],
    ];
    file_put_contents("$this->folder/bocc/export.txt", implode("\n", array_map(static fn(array $l): string => 'EX ' . base64_encode(gzdeflate(json_encode($l))), $lines)) . "\n");
    file_put_contents("$this->folder/bocc/host.txt", "bocc.mecknc.gov\n");
    mkdir("$this->folder/bocc/html");
    file_put_contents("$this->folder/bocc/html/1.html", '<html><body><a href="mailto:site@a.org">x</a><main><article><a href="mailto:Jane@MeckNC.gov">e</a><a href="tel:980-314-2871">p</a><a href="http://www.twitter.com/jane">x</a><a href="https://www.youtube.com/watch?v=1">v</a></article></main></body></html>' . str_repeat(' ', 500));
    new Settings(['meck_site_import_folder' => $this->folder]);
  }

  protected function tearDown(): void {
    array_map('unlink', glob("$this->folder/bocc/html/*"));
    rmdir("$this->folder/bocc/html");
    array_map('unlink', glob("$this->folder/bocc/*"));
    rmdir("$this->folder/bocc");
    rmdir($this->folder);
    parent::tearDown();
  }

  public function testLinks(): void {
    $s = Source::load('bocc');
    self::assertSame('/bocc/Jane-Sample#a', $s->link('https://bocc.mecknc.gov/jane-sample/#a')[0]);
    self::assertSame('/bocc/Jane-Sample', $s->link('internal:/node/1')[0]);
    self::assertSame('https://tax.mecknc.gov/x', $s->link('http://tax.mecknc.gov/x')[0]);
    self::assertSame('mailto:a@b.org', $s->link('a@b.org')[0]);
    [$url, $note] = $s->link('/gone');
    self::assertSame('https://bocc.mecknc.gov/gone', $url);
    self::assertNotSame('', $note);
  }

  public function testCleaner(): void {
    $c = new Cleaner(Source::load('bocc'));
    $parts = $c->parts('<style>.a{}</style><div class="box" style="color:red"><p class="x">One <b>two</b> <span style="font-size:9px">three</span></p></div>'
      . '<p style="color:#fff" id="spot">.</p><p>After<br></p><p>&nbsp;</p><div>Before <iframe src="https://www.youtube.com/embed/abc"></iframe> behind</div>'
      . '<table class="covid"><tr><th>A</th></tr><tr><td>1</td></tr></table><script src="//go.mecknc.gov/form/generate.js?id=3"></script><a class="usa-button" href="/jane-sample">Go</a>');
    self::assertSame(['html', 'video', 'html', 'table', 'form', 'html'], array_column($parts, 'type'));
    self::assertSame('<p>One <strong>two</strong> three</p><p id="spot">After</p><p>Before </p>', $parts[0]['html']);
    self::assertStringContainsString('behind', $parts[2]['html']);
    self::assertSame(3, $parts[4]['id']);
    self::assertSame('<p><a href="/bocc/Jane-Sample" class="meck-button meck-button--solid meck-button--orange">Go</a></p>', $parts[5]['html']);
  }

  public function testListLabels(): void {
    $parts = (new Cleaner(Source::load('bocc')))->parts('<ol style="list-style-type:upper-alpha;"><li>One</li></ol><ol style="list-style-type:lower-roman;"><li>Two</li></ol><ol><li>Three</li></ol>');
    $this->assertSame('<ol type="A"><li>One</li></ol><ol type="i"><li>Two</li></ol><ol><li>Three</li></ol>', $parts[0]['html']);
  }

  public function testBold(): void {
    $parts = (new Cleaner(Source::load('bocc')))->parts('<p><strong>11.</strong> &nbsp;<strong>Procedures</strong></p>');
    $this->assertSame("<p><strong>11. \u{00A0}Procedures</strong></p>", html_entity_decode($parts[0]['html']));
  }

  public function testPolicy(): void {
    $text = '<p>Purpose: Open government.</p><p><strong>1. Terms</strong></p><ol type="A"><li>One</li></ol><p><strong>2.</strong> \u{00A0}The Board may deviate.</p><p><strong>3. Procedures</strong></p><p>By January 31st.</p>';
    $section = new \Drupal\layout_builder\Section('meck_one_column', [], [
      new \Drupal\layout_builder\SectionComponent('a', 'column_one', ['id' => 'meck_heading', 'heading' => 'Board Policy']),
      (new \Drupal\layout_builder\SectionComponent('b', 'column_one', ['id' => 'meck_text', 'data' => ['text' => ['value' => str_replace('\u{00A0}', '&nbsp;', $text)]]]))->setWeight(1),
    ]);
    $made = \Drupal\meck_site_import\Policy::fields([$section], ['title' => 'Appointment Policy', 'fields' => ['field_summary' => [['value' => '<p>Appointments.</p><p>Mecklenburg County, NC Ordinance Book 52</p><p>Document&nbsp;#86</p>']]]], 'policy');
    self::assertSame([], $made['problems']);
    self::assertSame('Appointments.', $made['fields']['field_ord_summary']);
    self::assertSame('Ordinance Book 52, Document 86', $made['fields']['field_ord_number']);
    $items = $made['fields']['field_ord_sections'];
    self::assertSame(['', '1.', '2.', '3.'], array_column($items, 'number'));
    self::assertSame(['Board Policy', 'Terms', '', 'Procedures'], array_column($items, 'heading'));
    self::assertSame('<ol type="A"><li>One</li></ol>', $items[1]['body']);
    self::assertSame('<p>The Board may deviate.</p>', $items[2]['body']);
    self::assertSame('<p>By January 31st.</p>', $items[3]['body']);
  }

  public function testCommissioner(): void {
    $uuid = $this->createMock(\Drupal\Component\Uuid\UuidInterface::class);
    $uuid->method('generate')->willReturn('new');
    $container = new \Drupal\Core\DependencyInjection\ContainerBuilder();
    $container->set('uuid', $uuid);
    \Drupal::setContainer($container);
    $c = static fn(string $id, int $w, string $region, array $v) => (new \Drupal\layout_builder\SectionComponent($id, $region, $v))->setWeight($w);
    $front = [new \Drupal\layout_builder\Section('x', [], [$c('a', 0, 'column_one', ['id' => 'meck_commissioner_cards', 'data' => ['cards' => [['name' => 'Ann', 'district' => 'At Large', 'link' => '/bocc/ann']]]])])];
    $card = \Drupal\meck_site_import\Commissioner::card($front, '/bocc/Ann');
    self::assertSame('Commissioner At Large', \Drupal\meck_site_import\Commissioner::office($card));
    self::assertSame('Commissioner, District 2', \Drupal\meck_site_import\Commissioner::office(['district' => 'District 2']));
    self::assertNull(\Drupal\meck_site_import\Commissioner::card($front, '/bocc/bo'));
    $page = \Drupal\meck_site_import\Commissioner::page([new \Drupal\layout_builder\Section('meck_two_column', [], [
      $c('h', 0, 'column_one', ['id' => 'meck_heading', 'heading' => 'Ann Sample, At Large']),
      $c('t', 1, 'column_one', ['id' => 'meck_text']),
      $c('p', 0, 'column_two', ['id' => 'meck_text']),
    ])], $card);
    self::assertSame(['t', 'new'], array_keys($page[0]->getComponents()));
    self::assertSame('', $page[0]->getComponent('new')->get('configuration')['data']['cards'][0]['link']);
    $page = \Drupal\meck_site_import\Commissioner::page([new \Drupal\layout_builder\Section('meck_two_column', [], [
      $c('m', 0, 'column_one', ['id' => 'responsive_google_map', 'map' => ['title' => 'Map: Bo']]),
      $c('p', 0, 'column_two', ['id' => 'meck_text']),
    ])], ['district' => 'District 1'] + $card);
    self::assertSame('Map of District 1', $page[0]->getComponent('m')->get('configuration')['map']['title']);
  }

  public function testPolicyOpening(): void {
    $section = new \Drupal\layout_builder\Section('x', [], [new \Drupal\layout_builder\SectionComponent('a', 'column_one', ['id' => 'meck_text', 'data' => ['text' => ['value' => '<p>WHEREAS, one.</p><h2>Rules</h2><p>Two.</p>']]])]);
    $page = ['title' => 'Code of Ethics', 'fields' => [], 'layout' => [['components' => [['configuration' => ['id' => 'datum_block:page-title', 'values' => '{"title":"Resolution Adopting a Code"}']]]]]];
    self::assertSame(['Resolution Adopting a Code', 'Rules'], array_column(\Drupal\meck_site_import\Policy::fields([$section], $page, 'policy')['fields']['field_ord_sections'], 'heading'));
    // A formal name with no opening text stands above the first section.
    $section = new \Drupal\layout_builder\Section('x', [], [new \Drupal\layout_builder\SectionComponent('a', 'column_one', ['id' => 'meck_text', 'data' => ['text' => ['value' => '<h2>Purpose</h2><p>One.</p>']]])]);
    self::assertSame(['Resolution Adopting a Code', 'Purpose'], array_column(\Drupal\meck_site_import\Policy::fields([$section], $page, 'policy')['fields']['field_ord_sections'], 'heading'));
  }

  public function testPolicyPanels(): void {
    $c = static fn(string $id, int $w, array $v) => (new \Drupal\layout_builder\SectionComponent($id, 'column_one', $v))->setWeight($w);
    $h = static fn(string $id, int $w, string $t) => $c($id, $w, ['id' => 'meck_heading', 'heading' => $t, 'heading_level' => '2']);
    $section = new \Drupal\layout_builder\Section('meck_one_column', [], [
      $h('a', 0, 'Events'), $h('b', 1, 'A: Intake'), $h('c', 2, 'Tactics'),
      $c('d', 3, ['id' => 'meck_accordion', 'data' => ['heading_level' => '3', 'panels' => [['title' => 'Office', 'body' => ['value' => '<p>Sets the date.</p>']]]]]),
      $h('e', 4, 'B: Practices'), $h('f', 5, 'Projects'),
    ]);
    $items = \Drupal\meck_site_import\Policy::fields([$section], ['title' => 'P', 'fields' => []], 'policy')['fields']['field_ord_sections'];
    self::assertSame(['article', 'section', 'section', 'subsection', 'section', 'article'], array_column($items, 'level'));
    self::assertSame('<p>Sets the date.</p>', $items[3]['body']);
    $this->expectException(\RuntimeException::class);
    \Drupal\meck_site_import\Policy::fields([new \Drupal\layout_builder\Section('x', [], [$c('a', 0, ['id' => 'meck_icon_card'])])], ['title' => 'P', 'fields' => []], 'policy');
  }

  public function testOfficial(): void {
    foreach (['Community Meeting Policy' => TRUE, 'Code of Ethics' => TRUE, 'Policy Team' => FALSE, 'Contact' => FALSE] as $name => $official) {
      $page = $this->createMock(\Drupal\Core\Entity\EntityInterface::class);
      $page->method('bundle')->willReturn('meck_page');
      $page->method('label')->willReturn($name);
      $this->assertSame($official, \Drupal\meck_ai_core\Style::isOfficial($page), $name);
    }
  }

  public function testLists(): void {
    $cleaner = new \Drupal\meck_site_import\Cleaner(Source::load('bocc'));
    $html = static fn(string $h): string => $cleaner->parts($h)[0]['html'];
    self::assertSame('<ul><li>One</li><li>Two<ul><li>In</li></ul></li><li>Three</li></ul>', $html('<ul><li><p>One</p></li></ul> <p>&nbsp;</p><ul><li><p>Two</p><ul><li>In</li></ul></li></ul><ul><li>Three</li></ul>'));
    self::assertSame('<ol><li>One</li><li>Two</li></ol><ol><li>Again</li></ol>', $html('<ol><li>One</li></ol><ol start="2"><li>Two</li></ol><ol><li>Again</li></ol>'));
    self::assertSame('<ul><li><p>One</p><p>More</p></li></ul>', $html('<ul><li><p>One</p><p>More</p></li></ul>'));
    self::assertSame('<ul><li>One</li></ul><p>Words</p><ul><li>Two</li></ul>', $html('<ul><li>One</li></ul><p>Words</p><ul><li>Two</li></ul>'));
  }

  public function testDirector(): void {
    $uuid = $this->createMock(\Drupal\Component\Uuid\UuidInterface::class);
    $uuid->method('generate')->willReturn('new');
    $container = new \Drupal\Core\DependencyInjection\ContainerBuilder();
    $container->set('uuid', $uuid);
    \Drupal::setContainer($container);
    $make = static fn(string $heading): array => [new \Drupal\layout_builder\Section('meck_two_column', [], array_map(static fn(array $c): \Drupal\layout_builder\SectionComponent => (new \Drupal\layout_builder\SectionComponent($c[0], $c[1], $c[2]))->setWeight($c[3]), [
      ['h', 'column_one', ['id' => 'meck_heading', 'heading' => $heading], 0],
      ['t', 'column_one', ['id' => 'meck_text', 'data' => ['text' => ['value' => '<p>Bio</p>']]], 1],
      ['p', 'column_two', ['id' => 'meck_text', 'data' => ['text' => ['value' => '<drupal-media alt="Ann &amp; Bo" data-entity-type="media" data-entity-uuid="u1"></drupal-media>']]], 0],
      ['e', 'column_two', ['id' => 'meck_text', 'data' => ['text' => ['value' => '<p><a href="mailto:A@b.org">A@b.org</a></p>']]], 1],
      ['q', 'column_two', ['id' => 'meck_quick_links', 'data' => ['tiles' => [['link' => 'https://a.org', 'label' => 'Data']]]], 2],
    ]))];
    $page = $make('Ann P. Lee, Parks and Trails Director');
    self::assertSame('Director, Parks and Trails', \Drupal\meck_site_import\Director::page($page));
    self::assertSame(['t', 'new'], array_keys($page[0]->getComponents()));
    $card = $page[0]->getComponent('new')->get('configuration')['data'];
    self::assertSame(['Ann P. Lee', 'u1', 'Ann & Bo', 'A@b.org', 'https://a.org', 'Data'], [$card['name'], $card['photo'], $card['photo_alt_text'], $card['email'], $card['workplan'], $card['workplan_text']]);
    $page = $make('Our work');
    self::assertSame('', \Drupal\meck_site_import\Director::page($page));
    self::assertCount(5, $page[0]->getComponents());
  }

  public function testOwnSite(): void {
    $nid = array_key_first(Source::load('bocc')->nodes());
    $path = Source::load('bocc')->newPath($nid);
    self::assertStringStartsWith('/bocc/', $path);
    new Settings(['meck_site_import_folder' => $this->folder, 'meck_site_import_own_site' => 'bocc']);
    self::assertSame(substr($path, 5), Source::load('bocc')->newPath($nid));
    self::assertSame('Subscribe to Mecklenburg County', \Drupal\meck_site_import\Answers::title('health', 5, 'Subscribe to Receive Email'));
  }

  public function testMetatags(): void {
    $json = '{"robots":"index, follow","canonical_url":"https://bocc.mecknc.gov/x","og_url":"https://bocc.mecknc.gov/x","description":"Words"}';
    self::assertSame(['description' => 'Words'], \Drupal\meck_site_import\Importer::metatags($json));
    self::assertSame(['robots' => 'noindex'], \Drupal\meck_site_import\Importer::metatags('{"robots":"noindex"}'));
    self::assertSame([], \Drupal\meck_site_import\Importer::metatags(''));
  }

  public function testLabels(): void {
    $cleaner = new \Drupal\meck_site_import\Cleaner(Source::load('bocc'));
    $old = '<p>It meets.<br><br><strong>Members</strong>:</p><ul><li>Ann</li></ul><p><b>Committee Staff:</b></p><ul><li>Bo</li></ul><p><b>Note</b> this:</p><ul><li>Cy</li></ul>';
    self::assertStringNotContainsString('<h2>', $cleaner->parts($old)[0]['html']);
    $cleaner->labels = TRUE;
    self::assertSame('<p>It meets.</p><h2>Members</h2><ul><li>Ann</li></ul><h2>Committee Staff</h2><ul><li>Bo</li></ul><p><strong>Note</strong> this:</p><ul><li>Cy</li></ul>', $cleaner->parts($old)[0]['html']);
  }

  public function testAnswers(): void {
    $s = Source::load('bocc');
    self::assertSame(['', ''], $s->link('/Elaine-Powell'));
    self::assertSame('a former commissioner', \Drupal\meck_site_import\Answers::leave('bocc', 256));
    self::assertSame('https://bocc.mecknc.gov/arthur-griffin', $s->link('/node/271')[0]);
    self::assertSame('https://bocc.mecknc.gov/Community-Meeting-Policy', $s->link('/Town-Hall-Policy')[0]);
    $block = static fn(string $kind, array $v): array => ['region' => 'column_one', 'weight' => 0, 'configuration' => ['id' => "datum_block:$kind", 'values' => json_encode($v)]];
    $mapper = new Mapper($s, static fn(): ?string => NULL, static fn(): ?string => NULL);
    $out = $mapper->map(['title' => 'Boards', 'fields' => [], 'layout' => [[
      'layoutId' => 'datum_section:one_column',
      'layoutSettings' => ['values' => []],
      'components' => [
        $block('text', ['text' => ['value' => '<p><a href="/node/271">Ann</a> leads</p><p><iframe style="min-height:900px" src="https://mecklenburg.granicus.com/boards" title="Boards"></iframe></p><p><iframe src="https://a.org/x"></iframe></p>']]),
        $block('js-widget', ['js_code' => 'x(".fm-banner-root")']),
      ],
    ]]]);
    $made = array_values(array_map(static fn($c) => $c->get('configuration'), $out['sections'][0]->getComponents()));
    self::assertSame(['meck_text', 'meck_embed_code'], array_column($made, 'id'));
    self::assertStringContainsString('/arthur-griffin">Ann</a> leads</p>', stripslashes(json_encode($made[0], JSON_UNESCAPED_SLASHES)));
    self::assertSame('<iframe class="border-0" src="https://mecklenburg.granicus.com/boards" title="Boards" width="100%" height="900" loading="lazy"></iframe>', $made[1]['code']);
    // Headings never skip a level, and keep their look.
    $out3 = $mapper->map(['title' => 'Home', 'fields' => [], 'layout' => [[
      'layoutId' => 'datum_section:one_column',
      'layoutSettings' => ['values' => []],
      'components' => [
        $block('subheading', ['heading' => '3', 'text' => 'Meet us']),
        $block('text', ['text' => ['value' => '<h4>Deep</h4><p>x</p><h3>Side</h3><p>y</p>']]),
      ],
    ]]]);
    $c = array_values(array_map(static fn($c) => $c->get('configuration'), $out3['sections'][0]->getComponents()));
    self::assertSame(['2', '3'], [$c[0]['heading_level'], $c[0]['heading_display']]);
    self::assertStringContainsString('<h3>Deep</h3><p>x</p><h2>Side</h2>', json_encode($c[1], JSON_UNESCAPED_SLASHES));
    // The frame nobody has decided on, and the page this sample site lacks.
    self::assertCount(2, $out['notes']);
  }

  /**
   * The components of Air Quality.
   */
  public function testAirQuality(): void {
    mkdir("$this->folder/aq");
    $c = static fn(string $id, array $v, string $region = 'column_one', int $w = 0): array => ['region' => $region, 'weight' => $w, 'configuration' => ['id' => "datum_block:$id", 'values' => json_encode($v)]];
    $link = static fn(string $url, string $title): array => ['link' => ['url' => $url, 'title' => $title]];
    $page = ['nid' => 606, 'type' => 'page', 'title' => 'Air Quality', 'alias' => '/Home', 'fields' => [], 'layout' => [
      ['layoutId' => 'datum_section:one_column', 'layoutSettings' => [], 'components' => [
        $c('subheading', ['text' => 'Air Quality Data', 'heading' => '3']),
        $c('text', ['text' => ['value' => '<script src="https://blog.mecknc.gov/aqi-widget.js"></script><div class="aqiwidget">&nbsp;</div>']], w: 1),
        $c('cta-banner', ['title' => 'Schedule a Meeting', 'heading' => '4', 'button' => $link('https://mail.google.com/mail/u/0/?fs=1&to=webaq%40mecklenburgcountync.gov', 'Email Us')], w: 2),
        $c('two-column-cards', ['left' => ['title' => 'One', 'details' => ['value' => '<p>a</p>'], 'button' => $link('https://a.org/1', 'Report')], 'right' => ['title' => 'Two', 'details' => ['value' => '<p>b</p>'], 'button' => $link('https://a.org/2', 'Respond')]], w: 3),
        $c('card-title-with-text', ['title' => 'Boiler', 'link' => ['url' => 'https://mecknc.widen.net/s/x/boiler'], 'details' => ['value' => '']], w: 4),
        $c('card-image-information', ['details' => ['value' => '<p>Never <a href="https://a.org/b">burn trash</a>.</p>']], w: 5),
        $c('text', ['text' => ['value' => '<p>o&nbsp;<a href="https://a.org">A</a></p><p>o <a href="https://b.org">B</a></p><p>of c</p>']], w: 6),
      ]],
      ['layoutId' => 'datum_section:one_column', 'layoutSettings' => [], 'components' => [
        $c('text', ['text' => ['value' => '<table><tr><th colspan="3">Monitoring</th></tr><tr><th>Name</th><th>Title</th><th>Phone Number</th></tr><tr><td><a href="mailto:a.b@mecknc.gov">Ann  De Bee</a></td><td>AQ Specialist</td><td><a href="tel:980">980-314-0000</a></td></tr></table>']]),
      ]],
      ['layoutId' => 'datum_section:one_column', 'layoutSettings' => [], 'components' => [
        $c('text', ['text' => ['value' => '<table><tr><th colspan="3">Admin</th></tr><tr><th>Name</th><th>Title</th><th>Phone Number</th></tr><tr><td>Cy Dee</td><td>Clerk</td><td>980-314-0001</td></tr></table>']]),
      ]],
      ['layoutId' => 'datum_section:one_column', 'layoutSettings' => [], 'components' => [
        $c('text', ['text' => ['value' => '<p><strong>Dates</strong></p><p>On January 9, 2008, see it <a href="https://arcg.is/zXnrq3">here.</a></p><table><tr><td colspan="2">2026 Schedule</td></tr><tr><td>February 23, 2026</td><td>July 27, 2026</td></tr><tr><td>March 23, 2026</td><td></td></tr></table>']]),
      ]],
      ['layoutId' => 'datum_section:grid', 'layoutSettings' => [], 'components' => [
        $c('text', ['text' => ['value' => '<p>right</p>']], 'grid_2_2'),
        $c('text', ['text' => ['value' => '<p>left</p>']], 'grid_2_1'),
        $c('text', ['text' => ['value' => '<p>top</p>']], 'grid_1_1'),
      ]],
    ]];
    file_put_contents("$this->folder/aq/export.txt", implode("\n", array_map(static fn(array $l): string => 'EX ' . base64_encode(gzdeflate(json_encode($l))), [['kind' => 'site', 'front' => '/home'], ['kind' => 'node'] + $page, ['kind' => 'end']])) . "\n");
    file_put_contents("$this->folder/aq/host.txt", "airquality.mecknc.gov\n");
    $mapper = new Mapper(Source::load('aq'), static fn(): ?string => NULL, static fn(): ?string => NULL);
    $result = $mapper->map($page);
    array_map('unlink', glob("$this->folder/aq/*"));
    rmdir("$this->folder/aq");
    $seen = [];
    foreach ($result['sections'] as $section) {
      $row = [];
      foreach ($section->getComponents() as $part) {
        $row[] = $part->getRegion() . ' ' . $part->getPluginId();
        $conf[$part->getPluginId()][] = $part->get('configuration');
      }
      $seen[] = $row;
    }
    self::assertSame([['column_one meck_air_quality'], ['column_one meck_banner_cta']], array_slice($seen, 0, 2));
    array_shift($seen);
    self::assertSame(['column_one meck_heading', 'column_one meck_text', 'column_two meck_heading', 'column_two meck_text'], $seen[1]);
    self::assertSame(['column_one meck_quick_links', 'column_one meck_image_text_card', 'column_one meck_text'], $seen[2]);
    self::assertSame([['column_one meck_text'], ['column_one meck_text', 'column_two meck_text']], array_slice($seen, -2));
    self::assertSame(['column_one staff_directory'], $seen[3]);
    self::assertSame([['Ann', 'De Bee', 'Monitoring', 'A.B@MeckNC.gov'], ['Cy', 'Dee', 'Admin', '']], array_map(static fn(array $p): array => [$p['first'], $p['last'], $p['division'], $p['email']], $conf['staff_directory'][0]['data']['people']));
    self::assertSame('<h3>Dates</h3><p>On Jan. 9, 2008, see it <a href="https://arcg.is/zXnrq3">on the historical stations map</a>.</p>', $conf['meck_text'][3]['data']['text']['value']);
    self::assertSame('<ul><li>Feb. 23, 2026</li><li>March 23, 2026</li><li>July 27, 2026</li></ul>', $conf['meck_text'][4]['data']['text']['value']);
    self::assertSame('mailto:webaq@MeckNC.gov', $conf['meck_banner_cta'][0]['data']['link']);
    self::assertSame(['label' => 'Boiler', 'link' => 'https://mecknc.widen.net/s/x/boiler', 'icon' => 'file-lines', 'icon_style' => 'solid'], $conf['meck_quick_links'][0]['data']['tiles'][0]);
    self::assertSame(['Never Burn Trash', 'Burn trash'], [$conf['meck_image_text_card'][0]['data']['cards'][0]['title'], $conf['meck_image_text_card'][0]['data']['cards'][0]['action_text']]);
    self::assertStringContainsString('aria-label="Report: One"', $conf['meck_text'][0]['data']['text']['value']);
    self::assertSame('<ul><li><a href="https://a.org">A</a></li><li><a href="https://b.org">B</a></li></ul><p>of c</p>', $conf['meck_text'][2]['data']['text']['value']);
  }

  /**
   * Merged cells get cells of their own, and typed bullets become a list.
   */
  public function testMergedCells(): void {
    $c = new Cleaner(Source::load('bocc'));
    $table = $c->parts('<table><thead><tr><th colspan="3">Fees</th></tr><tr><th rowspan="2">Kind</th><th colspan="2">Annual</th></tr><tr><th>Facility</th><th>Other</th></tr></thead><tbody><tr><td rowspan="2">A</td><td>1</td><td>2</td></tr><tr><td>3</td><td>4</td></tr><tr><td>B</td><td colspan="2">Half</td></tr></tbody></table>')[0];
    self::assertSame('Fees', $table['title']);
    self::assertSame([['Kind', 'Annual: Facility', 'Annual: Other'], ['A', '1', '2'], ['A', '3', '4'], ['B', 'Half', '']], array_map(static fn(array $r): array => array_column($r, 'text'), $table['data']['rows']));
    self::assertSame([], $c->notes);
    self::assertSame('<p>You can:</p><ul><li>Pay;</li><li>And more.</li></ul>', $c->parts('<p>You can:<br>•&nbsp; Pay;<br>•&nbsp;And more.</p>')[0]['html']);
  }

  public function testTitleRow(): void {
    $c = new Cleaner(Source::load('bocc'));
    $parts = $c->parts('<table><thead><tr><th colspan="2">Board Support</th></tr><tr><th>Name</th><th>Phone</th></tr></thead><tbody><tr><td>A</td><td>1</td></tr></tbody></table>');
    self::assertSame('Board Support', $parts[0]['title']);
    self::assertCount(2, $parts[0]['data']['rows']);
    self::assertTrue($parts[0]['data']['header_row']);
    self::assertSame([], $c->notes);
    $parts = $c->parts('<p><a href="https://www.facebook.com/x"><svg></svg></a><a href="https://x.com/y"><i class="fa"></i></a></p>');
    self::assertSame('<p><a href="https://www.facebook.com/x">Facebook</a> <a href="https://x.com/y">X</a></p>', $parts[0]['html']);
  }

  public function testMapper(): void {
    $block = static fn(string $kind, array $v, string $region = 'column_one'): array => ['region' => $region, 'weight' => 0, 'configuration' => ['id' => "datum_block:$kind", 'values' => json_encode($v)]];
    $section = static fn(array $components, string $bg = ''): array => ['layoutId' => 'datum_section:one_column', 'layoutSettings' => ['values' => ['bgColor' => $bg]], 'components' => $components];
    $mapper = new Mapper(Source::load('bocc'), static fn(): ?string => NULL, static fn(): ?string => NULL);
    $out = $mapper->map(['title' => 'Jane', 'fields' => [], 'layout' => [
      $section([$block('page-title', ['title' => 'County Commissioners'])]),
      $section([$block('subheading', ['heading' => '2', 'displayHeading' => '5', 'text' => 'Board'])]),
      $section([
        $block('card-image-text', ['cardName' => 'Ann, Chair and District 4', 'link' => ['link' => ['url' => '/jane-sample']]]),
        $block('card-image-text', ['cardName' => 'Cy, Chair and District 2', 'details' => ['value' => '<p>First elected in 2018.</p>']]),
        $block('card-image-text', ['cardName' => 'Bo', 'details' => ['value' => '<p>At Large</p>']]),
      ]),
      $section([$block('js-widget', ['js_code' => 'x()'])]),
      $section([$block('something-new', [])]),
    ]]);
    self::assertCount(1, $out['sections']);
    $made = array_values(array_map(static fn($c) => $c->get('configuration'), $out['sections'][0]->getComponents()));
    self::assertSame(['meck_heading', 'meck_commissioner_cards'], array_column($made, 'id'));
    self::assertSame('5', $made[0]['heading_display']);
    $cards = $made[1]['data']['cards'];
    self::assertSame(['Ann', 'Chair', 'District 4', TRUE, '/bocc/Jane-Sample'], [$cards[0]['name'], $cards[0]['role'], $cards[0]['district'], $cards[0]['chair'], $cards[0]['link']]);
    self::assertSame('Chair', $cards[1]['role']);
    self::assertSame('At Large', $cards[2]['district']);
    self::assertSame(['Jane@MeckNC.gov', '980-314-2871', [['network' => 'x', 'url' => 'https://www.twitter.com/jane']]], [$cards[0]['email'], $cards[0]['phone'], $cards[0]['social']]);
    self::assertArrayNotHasKey('email', $cards[1]);
    // Every old component has a line, those left out too.
    self::assertCount(7, $out['map']);
    self::assertSame('', $out['map'][6]['new']);
    self::assertCount(2, $out['notes']);
  }

  public function testVideosAndTitle(): void {
    $block = static fn(string $kind, array $v): array => ['region' => 'column_one', 'weight' => 0, 'configuration' => ['id' => "datum_block:$kind", 'values' => json_encode($v)]];
    $section = static fn(array $c): array => ['layoutId' => 'datum_section:one_column', 'layoutSettings' => ['values' => []], 'components' => [$c]];
    $video = '<iframe src="https://www.youtube.com/embed/N4EPMwXj8dI"></iframe>';
    $mapper = new Mapper(Source::load('bocc'), static fn(): ?string => NULL, static fn(): ?string => NULL, static fn(): string => 'From YouTube');
    $out = $mapper->map(['title' => 'Jane', 'fields' => [], 'layout' => [
      $section($block('subheading', ['heading' => '2', 'text' => 'JANE'])),
      $section($block('meck-accordion', ['subitems' => [['title' => 'How to apply', 'text' => ['value' => "<p>Words</p>$video"]]]])),
    ]]);
    $made = [];
    foreach ($out['sections'] as $s) {
      foreach ($s->getComponents() as $c) {
        $made[] = $c->get('configuration');
      }
    }
    self::assertSame(['meck_accordion', 'responsive_youtube'], array_column($made, 'id'));
    self::assertSame('How to apply', $made[1]['video']['title']);
    self::assertStringNotContainsString('<a ', $made[0]['data']['panels'][0]['body']['value']);
    $out = $mapper->map(['title' => 'Jane', 'fields' => [], 'layout' => [$section($block('text', ['text' => ['value' => $video]]))]]);
    self::assertSame('From YouTube', array_values($out['sections'][0]->getComponents())[0]->get('configuration')['video']['title']);
  }

  public function testTexts(): void {
    $text = static fn(string $html, int $w): array => ['region' => 'column_one', 'weight' => $w, 'configuration' => ['id' => 'datum_block:text', 'values' => json_encode(['text' => ['value' => $html]])]];
    $mapper = new Mapper(Source::load('bocc'), static fn(): ?string => NULL, static fn(): ?string => NULL);
    $out = $mapper->map(['title' => 'Jane', 'fields' => [], 'layout' => [['layoutId' => 'datum_section:one_column', 'layoutSettings' => ['values' => []], 'components' => [$text('<p>One</p>', 0), $text('<p>Two</p>', 1)]]]]);
    $made = array_values($out['sections'][0]->getComponents());
    self::assertCount(1, $made);
    self::assertSame("<p>One</p>\n<p>Two</p>", $made[0]->get('configuration')['data']['text']['value']);
  }

  public function testAlertBoldAndTable(): void {
    $block = static fn(string $kind, array $v, int $w = 0): array => ['region' => 'column_one', 'weight' => $w, 'configuration' => ['id' => "datum_block:$kind", 'values' => json_encode($v)]];
    $section = static fn(array $c): array => ['layoutId' => 'datum_section:one_column', 'layoutSettings' => ['values' => []], 'components' => $c];
    @mkdir("$this->folder/aq");
    file_put_contents("$this->folder/aq/export.txt", implode("\n", array_map(static fn(array $l): string => 'EX ' . base64_encode(gzdeflate(json_encode($l))), [['kind' => 'site', 'front' => '/home'], ['kind' => 'end']])) . "\n");
    file_put_contents("$this->folder/aq/host.txt", "airquality.mecknc.gov\n");
    $mapper = new Mapper(Source::load('aq'), static fn(): ?string => NULL, static fn(): ?string => NULL);
    $out = $mapper->map(['title' => 'Jane', 'fields' => [], 'layout' => [
      $section([$block('alert-banner', ['type' => 'error', 'heading' => 'Now', 'text' => ['value' => '<p>Go</p><table><tr><th>Fee for eCheck:</th><th>$1.50</th></tr><tr><td>Fee for cards:&nbsp;</td><td>2.5%</td></tr></table>']])]),
      $section([$block('subheading', ['heading' => '3', 'text' => 'Report']), $block('text', ['text' => ['value' => '<p><strong>How do I?</strong></p><p>So.</p><p><strong>And then?</strong></p><p>Then.</p>']], 1)]),
      $section([$block('text', ['text' => ['value' => '<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td><strong>1</strong></td><td class="x dollars y"><strong>2,340</strong></td></tr><tr><td><strong>N</strong></td><td class="dollars"> 670</td></tr><tr><td><p><strong>Big Center</strong></p><p>95 Old Road<br>Charlotte</p></td><td class="dollars">N/A</td></tr></tbody></table>']])]),
    ]]);
    $made = [];
    foreach ($out['sections'] as $s) {
      foreach ($s->getComponents() as $c) {
        $made[] = $c->get('configuration');
      }
    }
    self::assertSame(['meck_page_alert', 'meck_heading', 'meck_text', 'responsive_table_builder'], array_column($made, 'id'));
    self::assertSame('warning', $made[0]['type']);
    self::assertSame('<p>Go</p><ul><li>Fee for eCheck: $1.50</li><li>Fee for cards: 2.5%</li></ul>', $made[0]['text']['value']);
    self::assertSame('2', $made[1]['heading_level']);
    self::assertSame('<h3>How do I?</h3><p>So.</p><h3>And then?</h3><p>Then.</p>', $made[2]['data']['text']['value']);
    self::assertSame([['<strong>1</strong>', '<strong>$2,340</strong>'], ['<strong>N</strong>', '$670'], ['<strong>Big Center</strong><br><br>95 Old Road<br>Charlotte', 'N/A']], array_map(static fn(array $r): array => array_column($r, 'text'), array_slice($made[3]['table']['rows'], 1)));
  }

  public function testNumberDates(): void {
    self::assertSame('(Updated Nov. 1, 2026)', Cleaner::apDates('(Updated 11/1/2026)'));
    self::assertSame('March 26, 2020 to April 29, 2020', Cleaner::apDates('3/26/20-4/29/20'));
    self::assertSame('24/7, 1/2 and a/b/c 1/2/3/4', Cleaner::apDates('24/7, 1/2 and a/b/c 1/2/3/4'));
  }

  public function testLivePageAndChecker(): void {
    $live = '<html><head><link rel="stylesheet" href="/a.css"></head><body onload="x()"><script>x()</script><main><p>Kept words</p><p>Lost words</p><a href="https://a.org/x">Kept</a><a href="https://b.org">words</a></main></body></html>';
    $html = LivePage::html($live, 'bocc.mecknc.gov', static fn(string $p): string => "/css$p");
    self::assertStringNotContainsString('x()', $html);
    self::assertStringContainsString('href="/css/a.css"', $html);
    self::assertSame('a{b:url("https://h/t/fonts/x.woff")}', LivePage::css('a{b:url(../fonts/x.woff)}', '/t/css/a.css', 'h'));
    $container = new \Drupal\Core\DependencyInjection\ContainerBuilder();
    $stack = new \Symfony\Component\HttpFoundation\RequestStack();
    $stack->push(\Symfony\Component\HttpFoundation\Request::create('https://new.test/'));
    $container->set('request_stack', $stack);
    \Drupal::setContainer($container);
    self::assertSame(['Words: "Lost words"', 'Link: https://b.org'], Checker::compare(Source::load('bocc'), $live, '<p>Kept words</p><a href="https://a.org/x">Kept</a>', 'T'));
  }

}
