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
