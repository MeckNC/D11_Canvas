<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_documents\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\file\Entity\File;
use Drupal\filter\Entity\FilterFormat;
use Drupal\meck_ai_core\Model;
use Drupal\meck_ai_documents\Controller\DocumentsController;
use Drupal\meck_ai_documents\Documents;
use Drupal\meck_ai_documents\Form\DocumentForm;
use Drupal\meck_ai_documents\Form\FixLinksForm;
use Drupal\meck_ai_documents\LinkFixBatch;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\Tests\canvas\Traits\GenerateComponentConfigTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Finding, checking and drafting, with a scripted model.
 */
#[Group('meck_ai_documents')]
#[RunTestsInSeparateProcesses]
final class DocumentsKernelTest extends CanvasKernelTestBase {

  use GenerateComponentConfigTrait;
  use UserCreationTrait;

  protected $strictConfigSchema = FALSE;

  protected static $modules = ['node', 'field', 'taxonomy', 'layout_discovery', 'layout_builder', 'meck_lb_hide'];

  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'taxonomy_term', 'media', 'file', 'path_alias'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('layout_builder', ['inline_block_usage']);
    $this->installConfig(['node', 'filter', 'media', 'user']);
    foreach (['full_html', 'filtered_html', 'simple'] as $format) {
      FilterFormat::create(['format' => $format, 'name' => $format])->save();
    }
    NodeType::create(['type' => 'meck_page', 'name' => 'Page'])->save();
    \Drupal::service('module_installer')->install(['meck_canvas', 'meck_layouts', 'meck_heading', 'meck_text', 'pdf_alternative', 'responsive_table_builder', 'document_list', 'meck_ai_core', 'meck_ai_quality', 'meck_ai_documents']);
    \Drupal::service('entity_display.repository')->getViewDisplay('node', 'meck_page')->enableLayoutBuilder()->setOverridable()->save();
    $this->generateComponentConfig();
    \Drupal::service('meck_canvas.template_builder')->build('meck_page')->setStatus(TRUE)->save();
    $this->createUser();
    $this->setCurrentUser($this->createUser(['access content', 'create meck_page content', 'edit any meck_page content', 'use meck ai documents']));
  }

  private function file(string $fixture, string $name): void {
    $uri = 'public://' . $name;
    copy(dirname(__DIR__, 2) . "/fixtures/$fixture.pdf", $uri);
    File::create(['uri' => $uri, 'filename' => $name, 'filemime' => 'application/pdf', 'status' => 1])->save();
  }

  private function page(string $title, string $html): Node {
    $b = \Drupal::service('meck_canvas.pattern_builder');
    $tree = \Drupal::service('meck_canvas.layout_converter')->convertSections([$b->section('meck_one_column', [], ['column_one' => [$b->text($html)]])])['tree'];
    $node = Node::create(['type' => 'meck_page', 'title' => $title, 'status' => 1, TemplateBuilder::FIELD => $tree]);
    $node->save();
    return $node;
  }

  /**
   * Ordinances and policies become their own content types, in sections.
   */
  public function testSections(): void {
    \Drupal::service('module_installer')->install(['meck_ordinance']);
    \Drupal::service('meck_ai_core.gate')->setEnabled('A16', TRUE);
    $this->setCurrentUser($this->createUser(['access content', 'create meck_page content', 'create ordinance content', 'create policy content', 'edit any policy content', 'use meck ai documents']));
    $this->file('ordinance', 'noise.pdf');
    $this->file('policy', 'remote.pdf');
    $this->container->set('meck_ai_core.model', new ScriptedDocumentModel(\Drupal::service('meck_ai_core.gate')));
    ScriptedDocumentModel::$echo = TRUE;
    $documents = \Drupal::service('meck_ai_documents.documents');
    $documents->find();
    $documents->checkDue(5);
    $want = [
      'noise' => ['ordinance', 'Noise Ordinance', 'Ordinance No. 2026-14', [['article', '', 'Introduction'], ['article', 'Article I', 'GENERAL'], ['section', 'Section 1.1', 'Title'], ['section', 'Section 1.2', 'Definitions'], ['article', 'Article II', 'LIMITS AND FEES'], ['section', 'Section 2.1', 'Quiet hours'], ['section', 'Section 2.2', 'Permit fees'], ['article', 'Article III', 'ENFORCEMENT'], ['section', 'Section 3.1', 'Penalties'], ['section', 'Section 3.2', 'Appeals']]],
      'remote' => ['policy', 'Remote Work Policy', 'Policy No. HR-4.2', [['article', '1.', 'Purpose'], ['article', '2.', 'Scope'], ['section', '2.1', 'Who may apply'], ['section', '2.2', 'Who may not'], ['article', '3.', 'Steps'], ['article', '4.', 'Equipment']]],
    ];
    foreach ($documents->rows('', FALSE, 0, 0) as $row) {
      [$type, $title, $number, $sections] = $want[$row['title']];
      $drafts = \Drupal::service('meck_ai_documents.drafts');
      $this->assertSame($type, $drafts->guess($row));
      $this->assertSame(['meck_page', 'ordinance', 'policy'], array_keys($drafts->types()));
      $state = (new FormState())->addBuildInfo('args', [(string) $row['id']]);
      $this->assertSame($type, \Drupal::formBuilder()->buildForm(DocumentForm::class, $state)['draft']['type']['#default_value']);
      $context = ['results' => [], 'sandbox' => [], 'finished' => 0];
      for ($i = 0; $i < 20 && $context['finished'] < 1; $i++) {
        $context['finished'] = 1;
        DocumentForm::work((int) $row['id'], $title, $type, $context);
      }
      $this->assertArrayNotHasKey('error', $context['results'], $context['results']['error'] ?? '');
      $node = Node::load($context['results']['nid']);
      $this->assertSame([$type, $number, FALSE], [$node->bundle(), $node->get('field_ord_number')->value, $node->isPublished()]);
      $this->assertSame('Says who follows the rules.', $node->get('field_ord_summary')->value);
      $this->assertSame($sections, array_map(static fn($i) => [$i['level'], (string) $i['number'], (string) $i['heading']], $node->get('field_ord_sections')->getValue()));
      $notes = $documents->load((int) $row['id'])['notes'];
      $this->assertStringContainsString('Compare its Contents list', $notes[0]);
      // Likely mistakes in the PDF: only quotes that are in it.
      $this->assertStringContainsString('County Attorney', implode("\n", $notes));
      $slips = [implode("\n", $notes)];
      $this->assertStringContainsString($type === 'policy' ? '"Who may apply": It names nobody.' : '"Quiet hours": Two sections give other hours.', $slips[0]);
      $this->assertStringNotContainsString('Made up', $slips[0]);
      // AI does not reword official text.
      foreach (['/node/' . $node->id() . '/edit' => 403, "/es/node/add/$type" => 403, '/node/add/meck-page' => 400] as $path => $code) {
        $request = \Symfony\Component\HttpFoundation\Request::create('/x', 'POST', [], [], [], ['HTTP_REFERER' => 'https://example.gov' . $path], json_encode(['html' => $code === 400 ? '' : '<p>Text</p>', 'action' => 'shorten']));
        $this->assertSame($code, (new \Drupal\meck_ai_editor\Controller\RewriteController())->rewrite($request)->getStatusCode(), $path);
      }
      // The page: Contents, links to sections, a County table.
      $build = $node->get('field_ord_sections')->view(['type' => 'meck_ordinance_layout']);
      $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
      $this->assertStringContainsString('Filter within this ' . $type, $html);
      $this->assertStringContainsString('rtb__table', $html);
      $this->assertStringContainsString($type === 'policy' ? 'href="#sec-2-1"' : 'data-xref="same">Section 2.1</a>', $html);
      $this->assertStringNotContainsString($type === 'policy' ? 'ordinance</' : 'policy</', $html);
      preg_match_all('/href="#([^"]+)"/', $html, $links);
      foreach (array_unique($links[1]) as $anchor) {
        $this->assertStringContainsString(' id="' . $anchor . '"', $html);
      }
    }

    // A scan: read twice, compared, settled.
    $this->file('scan', 'scanned ordinance.pdf');
    $documents->find();
    [$id] = $documents->checkDue(5);
    $context = ['results' => [], 'sandbox' => [], 'finished' => 0];
    for ($i = 0; $i < 20 && $context['finished'] < 1; $i++) {
      $context['finished'] = 1;
      DocumentForm::work($id, 'Test', 'ordinance', $context);
    }
    $this->assertArrayNotHasKey('error', $context['results'], $context['results']['error'] ?? '');
    $items = Node::load($context['results']['nid'])->get('field_ord_sections')->getValue();
    // The file has two pages with the same words.
    $this->assertSame(['Sec. I', 'Sec. II', 'Sec. I', 'Sec. II'], array_column($items, 'number'));
    $this->assertSame('<p>Rooms for loving and eating.</p>', $items[0]['body']);
    $this->assertStringContainsString('<li>(a) One</li><li>(b) Two</li>', $items[1]['body']);
    $notes = implode("\n", $documents->load($id)['notes']);
    $this->assertStringContainsString('"loving", not "living"', $notes);
    $this->assertStringContainsString('read them twice', str_replace('read it twice', 'read them twice', $notes));
    ScriptedDocumentModel::$echo = FALSE;
  }

  /**
   * DAM links with the wrong share method: found, graded and put right.
   */
  public function testDamLinks(): void {
    $gate = \Drupal::service('meck_ai_core.gate');
    $gate->setEnabled('A16', TRUE);
    $gate->setEnabled('A10', TRUE);
    $dam = 'https://mecknc.widen.net';
    $pdf = static fn(string $name) => new Response(200, ['Content-Disposition' => 'inline; filename="Shelter Guide.pdf"'], (string) file_get_contents(dirname(__DIR__, 2) . "/fixtures/$name.pdf"));
    $answers = [
      "$dam/s/view1/building" => static fn() => new Response(200, ['Content-Type' => 'text/html'], '<title>B.pdf</title><a id="download" href="/content/real1/original/Building-Code.pdf?u=x&amp;download=true">'),
      "$dam/content/real1/original/Building-Code.pdf" => static fn() => $pdf('tagged'),
      "$dam/s/copy1/shelter-guide" => static fn() => $pdf('untagged'),
      "$dam/content/real2/original/Shelter-Guide.pdf" => static fn() => $pdf('tagged'),
      "$dam/content/real3/pdf/Fees.pdf" => static fn() => $pdf('untagged'),
      "$dam/content/real3/original/Fees.pdf" => static fn() => $pdf('tagged'),
      "$dam/s/photo/park" => static fn() => new Response(200, [], '<title>park.jpg</title>'),
    ];
    $asked = [];
    $this->container->set('http_client', new Client(['handler' => HandlerStack::create(static function ($request) use ($answers, &$asked) {
      $asked[] = (string) $request->getUri();
      return \GuzzleHttp\Promise\Create::promiseFor(($answers[(string) $request->getUri()] ?? static fn() => new Response(404))());
    })]));
    $this->container->set('acquia_dam.client.factory', new class() {

      public function getSiteClient(): object {
        return $this;
      }

      public function search(string $query): array {
        return ['items' => $query === 'filename:("Shelter Guide.pdf")' ? [['filename' => 'Shelter guide.pdf', 'external_id' => 'real2'], ['filename' => 'Old Shelter Guide.pdf', 'external_id' => 'old']] : []];
      }

    });
    $this->container->set('meck_ai_documents.documents', NULL);
    $documents = \Drupal::service('meck_ai_documents.documents');
    $page = $this->page('Codes', '<p><a href="' . $dam . '/s/view1/building#page=3">Building development code</a> <a href="' . $dam . '/s/copy1/shelter-guide">Shelter rental guide</a> <a href="' . $dam . '/content/real3/pdf/Fees.pdf">schedule of all fees</a> <a href="' . $dam . '/s/photo/park">Picture of the park</a></p>');
    $documents->readPages(5);
    $documents->checkDue(10);
    $rows = array_column($documents->rows('', FALSE, 0, 0), NULL, 'title');
    $this->assertEqualsCanonicalizing(['Building development code', 'Shelter rental guide', 'Fees'], array_keys($rows));
    $this->assertSame(['viewer', "$dam/content/real1/original/Building-Code.pdf", 'D', 'real1'], [$rows['Building development code']['link'], $rows['Building development code']['fix'], $rows['Building development code']['grade'], $rows['Building development code']['asset']]);
    // The other file has another number of pages, so it could be the wrong one.
    $same = (new \Drupal\meck_ai_documents\Pdf($pdf('untagged')->getBody()->getContents()))->pageCount() === 2;
    $this->assertSame(['copy', $same ? "$dam/content/real2/original/Shelter-Guide.pdf" : '', $same ? 'D' : 'F'], [$rows['Shelter rental guide']['link'], $rows['Shelter rental guide']['fix'], $rows['Shelter rental guide']['grade']]);
    $this->assertSame(['copy', "$dam/content/real3/original/Fees.pdf", 'D'], [$rows['Fees']['link'], $rows['Fees']['fix'], $rows['Fees']['grade']]);
    $this->assertSame(3, $documents->grades()['wrong']);
    // The picture is not opened again.
    $documents->checkDue(10);
    $this->assertCount(1, array_keys($asked, "$dam/s/photo/park"));
    // A web page is made from the original.
    $this->assertStringContainsString('Stormwater', (new \Drupal\meck_ai_documents\Pdf($documents->data($rows['Fees'])))->text(0));

    // Drafts with the right link. The part after # stays.
    $row = $rows['Building development code'];
    $this->assertSame(["$dam/s/view1/building#page=3" => $row['fix'] . '#page=3'], $documents->replacements($page, $row));
    $state = (new FormState())->addBuildInfo('args', [(string) $row['id']]);
    $form = \Drupal::formBuilder()->buildForm(DocumentForm::class, $state);
    $this->assertSame([(int) $page->id()], array_keys($form['link']['pages']['#options']));
    // A review, which ends when the file changes.
    $state->getFormObject()->reviewed($form, $state);
    $this->assertStringContainsString('Reviewed by', (string) DocumentsController::review($documents->load((int) $row['id'])));
    $documents->check((int) $row['id']);
    $this->assertNotSame('0', (string) $documents->load((int) $row['id'])['reviewed']);
    $documents->update((int) $row['id'], ['facts' => '{"hash":"old"}']);
    $documents->check((int) $row['id']);
    $this->assertSame('0', (string) $documents->load((int) $row['id'])['reviewed']);

    // All of them at once, without opening a page.
    $two = $this->page('More codes', '<p><a href="' . $dam . '/s/view1/building">The building code again</a></p>');
    $documents->readPages(5);
    $documents->update((int) $row['id'], ['reviewed' => 5, 'reviewer' => 1]);
    $state2 = new FormState();
    $form = \Drupal::formBuilder()->buildForm(FixLinksForm::class, $state2);
    $want = array_filter($documents->rows('', FALSE, 0, 0), static fn($r) => $r['fix'] !== '');
    $this->assertEqualsCanonicalizing(array_column($want, 'id'), array_keys($form['documents']['#options']));
    $this->assertStringContainsString('2 pages', (string) $form['intro']['#markup']);
    $this->assertStringContainsString('Codes, More codes', (string) $form['documents'][$row['id']]['#description']);
    $context = ['results' => []];
    $ids = array_map('intval', array_column($want, 'id'));
    foreach ($ids as $id) {
      LinkFixBatch::test($id, $context);
    }
    $this->assertCount(count($ids), $context['results']['good']);
    // Another person may not.
    $me = \Drupal::currentUser()->getAccount();
    $this->setCurrentUser($this->createUser(['access content', 'use meck ai documents']));
    LinkFixBatch::page((int) $page->id(), $ids, $context);
    $this->assertStringContainsString('you may not publish', $context['results']['left'][$page->id()]);
    unset($context['results']['left']);
    $this->setCurrentUser($me);
    $before = Node::load($page->id())->getRevisionId();
    LinkFixBatch::page((int) $page->id(), $ids, $context);
    LinkFixBatch::page((int) $two->id(), $ids, $context);
    foreach ($ids as $id) {
      LinkFixBatch::move($id, $context);
    }
    LinkFixBatch::finish(TRUE, $context['results'], []);
    $this->assertArrayNotHasKey('left', $context['results']);
    $this->assertSame([(int) $page->id(), (int) $two->id()], array_keys($context['results']['pages']));
    $fixed = \Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($page->id());
    $this->assertTrue($fixed->isPublished());
    $this->assertNotSame($before, $fixed->getRevisionId());
    $json = str_replace('\\', '', json_encode($fixed->get(TemplateBuilder::FIELD)->getValue(), JSON_UNESCAPED_SLASHES));
    $this->assertStringContainsString($row['fix'] . '#page=3', $json);
    $this->assertStringNotContainsString('/s/view1', $json);
    // The picture is not touched.
    $this->assertStringContainsString('/s/photo/park', $json);
    // The list shows the right links, with the old titles and the review.
    $after = array_column($documents->rows('', FALSE, 0, 0), NULL, 'url');
    $this->assertArrayNotHasKey($row['url'], $after);
    $this->assertSame(['Building development code', '', 'D', '5', '2'], array_map('strval', [$after[$row['fix']]['title'], $after[$row['fix']]['link'], $after[$row['fix']]['grade'], $after[$row['fix']]['reviewed'], $after[$row['fix']]['uses']]));
    $two->setUnpublished()->save();
    $page = $fixed;

    // A link that no page has any more leaves the list.
    $page->setUnpublished()->save();
    $documents->readPages(5);
    $this->assertSame([], $documents->rows('', FALSE, 0, 0));
  }

  public function testAgent(): void {
    $this->file('tagged', 'credit-guide.pdf');
    $this->file('scan', 'old notice.pdf');
    $this->file('locked', 'locked.pdf');
    $base = parse_url(\Drupal::service('file_url_generator')->generateString('public://'), PHP_URL_PATH);
    $page = $this->page('Stormwater', '<p><a href="' . $base . 'credit-guide.pdf#page=2">Guide</a> <a href="https://www.mecknc.gov/files/fees.pdf">Fee schedule for shelters</a> <a href="https://evil.example/x.pdf">Outside</a></p>');

    // Off: nothing runs.
    $documents = \Drupal::service('meck_ai_documents.documents');
    try {
      $documents->find();
      $this->fail('It ran while off.');
    }
    catch (\RuntimeException) {
    }
    \Drupal::service('meck_ai_core.gate')->setEnabled('A16', TRUE);

    $asked = [];
    $mock = new MockHandler([new Response(200, [], (string) file_get_contents(dirname(__DIR__, 2) . '/fixtures/untagged.pdf'))]);
    $stack = HandlerStack::create($mock);
    $stack->push(\GuzzleHttp\Middleware::history($asked));
    $this->container->set('http_client', new Client(['handler' => $stack]));
    $this->container->set('meck_ai_documents.documents', NULL);
    $documents = \Drupal::service('meck_ai_documents.documents');
    $this->assertSame(3, $documents->find());
    $this->assertSame(0, $documents->find());
    $this->assertSame(1, $documents->readPages(10));
    $this->assertSame(0, $documents->readPages(10));
    $this->assertCount(4, $documents->checkDue(10));
    $this->assertSame([], $documents->checkDue(10));
    $this->assertSame(['https://www.mecknc.gov/files/fees.pdf'], array_map(static fn($a) => (string) $a['request']->getUri(), $asked));
    $rows = array_column($documents->rows('', FALSE, 0, 0), NULL, 'title');
    $this->assertSame(['trouble', 'blocked', 'unknown', 'blocked'], [$rows['credit guide']['state'], $rows['old notice']['state'], $rows['locked']['state'], $rows['Fee schedule for shelters']['state']]);
    $this->assertSame([(int) $page->id()], array_keys($documents->usedOn($rows['credit guide'])));
    $this->assertSame(['blocked' => 1, 'trouble' => 1], $documents->counts(TRUE));

    // The pages for staff.
    $build = DocumentsController::create($this->container)->list(Request::create('/', 'GET', ['show' => 'D']));
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('1 web page', $html);
    $this->assertStringContainsString('meck-documents__letter--d', $html);
    $this->assertStringContainsString('Convert to HTML', $html);
    $this->assertStringContainsString('/admin/content/documents/' . $rows['credit guide']['id'] . '#convert', $html);
    $this->assertStringContainsString('class="rtb__label" aria-hidden="true">Grade', $html);
    $this->assertStringNotContainsString('old notice', $html);
    $build = DocumentsController::create($this->container)->list(Request::create('/', 'GET', []));
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    foreach (['All: 4', 'Grade F: 2', 'No grade: 1', 'Wrong DAM link: 0', 'old notice', 'No page links to it'] as $text) {
      $this->assertStringContainsString($text, $html);
    }
    $this->assertStringNotContainsString('form_build_id" value', explode('meck-ai-documents-filter', $html)[1] ?? '');
    $build = DocumentsController::create($this->container)->list(Request::create('/', 'GET', ['text' => 'NOTICE', 'used' => 'no']));
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('All: 1', $html);
    // Menu and icon.
    $this->assertSame('PDF Check', (string) \Drupal::service('plugin.manager.menu.link')->createInstance('meck_ai_documents.list')->getTitle());
    $state = (new FormState())->addBuildInfo('args', [(string) $rows['credit guide']['id']]);
    $form = \Drupal::formBuilder()->buildForm(DocumentForm::class, $state);
    $this->assertSame('Stormwater fee credit guide', $form['draft']['title_text']['#default_value']);

    // First answer changes a fee; the second is right; the other page's text
    // is changed both times, so it is kept as plain paragraphs.
    $this->container->set('meck_ai_core.model', new ScriptedDocumentModel(\Drupal::service('meck_ai_core.gate')));
    foreach (['converter', 'drafts'] as $id) {
      $this->container->set("meck_ai_documents.$id", NULL);
    }
    $text = \Drupal::service('meck_ai_documents.drafts')->text($rows['credit guide'], []);
    $this->assertCount(1, $text['parts']);
    $plain = \Drupal\meck_ai_documents\Converter::plain(\Drupal\meck_ai_documents\Converter::without($text['parts'][0], 'Stormwater fee credit guide'));
    DocumentForm::$pause = 0;
    // The limit is reached, then the connection drops once.
    ScriptedDocumentModel::$replies = [FALSE, FALSE, FALSE, FALSE, NULL, ['html' => str_replace('$75', '$85', $plain)], ['html' => str_replace('<p>Who can apply', '<h2>Who can apply</h2><p>', $plain)]];
    $context = ['results' => [], 'sandbox' => [], 'finished' => 1];
    $id = (int) $rows['credit guide']['id'];
    for ($i = 0; $i < 20; $i++) {
      $context['finished'] = 1;
      DocumentForm::work($id, 'Stormwater fee credit guide', 'meck_page', $context);
      if ($context['finished'] >= 1) {
        break;
      }
    }
    $this->assertArrayNotHasKey('error', $context['results'], $context['results']['error'] ?? '');
    $this->assertStringContainsString('Your last answer changed the text', ScriptedDocumentModel::$asked[6]);
    $node = Node::load($context['results']['nid']);
    $this->assertFalse($node->isPublished());
    $this->assertCount(0, $node->get(TemplateBuilder::FIELD)->validate());
    $saved = json_encode($node->get(TemplateBuilder::FIELD)->getValue(), JSON_UNESCAPED_SLASHES);
    $this->assertStringContainsString('application fee is $75', $saved);
    $this->assertStringNotContainsString('$85', $saved);
    $this->assertStringContainsString('credit-guide.pdf', $saved);
    $row = $documents->load($id);
    $this->assertSame((int) $node->id(), (int) $row['nid']);
    $this->assertStringContainsString('has a picture', implode(' ', $row['notes']));

    // Pictures: on the page with alt text, stored with it, gone with it.
    $this->file('pictures', 'pictures.pdf');
    $documents->find();
    [$pid] = $documents->checkDue(1);
    ScriptedDocumentModel::$echo = TRUE;
    $context = ['results' => [], 'sandbox' => [], 'finished' => 0];
    for ($i = 0; $i < 60 && $context['finished'] < 1; $i++) {
      $context['finished'] = 1;
      DocumentForm::work($pid, 'Rentals', 'meck_page', $context);
    }
    $this->assertArrayNotHasKey('error', $context['results'], $context['results']['error'] ?? '');
    $page = Node::load($context['results']['nid']);
    $saved = '';
    foreach ($page->get(TemplateBuilder::FIELD)->getValue() as $item) {
      $inputs = is_string($item['inputs']) ? json_decode($item['inputs'], TRUE) : $item['inputs'];
      $saved .= $inputs['data']['body']['value'] ?? '';
    }
    $this->assertStringContainsString('alt="Bar chart of shelter rentals"', $saved);
    $this->assertStringNotContainsString('PICTUREQ', $saved);
    $files = \Drupal::entityTypeManager()->getStorage('file')->getQuery()->accessCheck(FALSE)->condition('uri', 'public://pdf-pictures/%', 'LIKE')->condition('status', 1)->execute();
    $this->assertSame(substr_count($saved, '<img '), count($files));
    $this->assertGreaterThan(3, count($files));
    $this->assertStringContainsString('AI wrote its alt text', implode(' ', $documents->load($pid)['notes']));
    $page->delete();
    $this->assertSame([], \Drupal::entityTypeManager()->getStorage('file')->loadMultiple($files));
    ScriptedDocumentModel::$echo = FALSE;

    // The accessibility checks are in the list.
    $check = new \ReflectionMethod(\Drupal\meck_ai_documents\Drafts::class, 'check');
    $found = $check->invoke(\Drupal::service('meck_ai_documents.drafts'), \Drupal\pdf_alternative\PdfAlternativeData::normalize(['heading' => 'Guide', 'body' => ['value' => '<h2>A</h2><h4>B</h4><p>x</p>', 'format' => 'full_html']] + \Drupal\pdf_alternative\PdfAlternativeData::defaults()));
    $this->assertCount(1, $found);
    $this->assertStringContainsString('skips', $found[0]);

    // Tables use the County responsive table.
    $build = \Drupal\pdf_alternative\PdfAlternativeRenderer::build(\Drupal\pdf_alternative\PdfAlternativeData::normalize([
      'heading' => 'Guide',
      'body' => ['value' => '<h2>Fees</h2><table><thead><tr><th>Size</th><th>Fee</th></tr></thead><tbody><tr><th>Small</th><td>$48.00</td></tr></tbody></table><table><tr><th>Day</th><th>Hours</th></tr><tr><td>Monday</td><td>9 a.m.</td></tr></table><h2>Merged</h2><table><tr><td colspan="2">x</td></tr></table>', 'format' => 'full_html'],
    ] + \Drupal\pdf_alternative\PdfAlternativeData::defaults()), 'test');
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('rtb__visually-hidden">Fees</caption>', $html);
    $this->assertMatchesRegularExpression('/<th[^>]*scope="col"[^>]*>\s*(?:<[^>]+>\s*)*Size/', $html);
    $this->assertMatchesRegularExpression('/<th[^>]*scope="row"[^>]*>\s*(?:<[^>]+>\s*)*Small/', $html);
    $this->assertStringContainsString('$48.00', $html);
    $this->assertStringContainsString('colspan="2"', $html);
    $this->assertStringContainsString('Monday', $html);
    $this->assertSame(1, substr_count($html, '>Fees</caption>'));

    // A changed file is checked again, and its web page is marked.
    $file = current(\Drupal::entityTypeManager()->getStorage('file')->loadByProperties(['filename' => 'credit-guide.pdf']));
    $file->setChangedTime(time() + 100)->save();
    $file->set('changed', time() + 200)->save();
    $documents->find();
    $this->assertSame([$id], $documents->checkDue(10));
    $this->assertSame('1', (string) $documents->load($id)['changed']);

    // Deleted files leave the list, unless a page links to them.
    foreach (\Drupal::entityTypeManager()->getStorage('file')->loadMultiple() as $file) {
      $file->delete();
    }
    $documents->find();
    $documents->checkDue(10);
    $left = array_column($documents->rows('', FALSE, 0, 0), 'state', 'title');
    $this->assertEqualsCanonicalizing(['credit guide', 'Fee schedule for shelters'], array_keys($left));
    $this->assertSame('unknown', $left['credit guide']);

    // A deleted page can be drafted again.
    $node->delete();
    $this->assertNull($documents->webPage($documents->load($id)));

    // No draft without permission to create pages.
    $this->setCurrentUser($this->createUser(['access content', 'use meck ai documents']));
    $this->container->set('meck_ai_documents.drafts', NULL);
    $this->expectExceptionMessage('cannot create pages');
    \Drupal::service('meck_ai_documents.drafts')->save($row, 'X', $text, [['html' => '<p>x</p>', 'plain' => TRUE, 'missing' => [], 'added' => []]]);
  }

}

/**
 * Answers in the order given.
 */
final class ScriptedDocumentModel extends Model {

  public static array $replies = [];
  public static array $asked = [];

  /**
   * Answers with the text itself, as plain paragraphs.
   */
  public static bool $echo = FALSE;

  public function vision(string $agent, string $system, string $user, string $binary, string $mime, string $filename, array $context = []): string {
    if (str_starts_with($user, 'Copy the text')) {
      $top = '# Sec. I. Title.' . "\n\nRooms for " . (str_contains($user, 'this page') ? 'loving' : 'living') . ' and eating.';
      $low = "# Sec. II. Rules.\n\n(a) One\n\n(b) Two\n\n1";
      return str_contains($user, 'upper') ? $top : (str_contains($user, 'lower') ? $low : "$top\n\n$low");
    }
    if (str_starts_with($user, '1. After')) {
      return '1: B';
    }
    return str_starts_with($user, 'Alt text:') ? 'OK' : 'Bar chart of shelter rentals';
  }

  public function json(string $agent, string $system, string $user, array $context = [], array $schema = []): array {
    self::$asked[] = $user;
    if (self::$echo) {
      if (isset($schema['properties']['summary'])) {
        return ['summary' => 'Says who follows the rules.'];
      }
      if (isset($schema['properties']['slips'])) {
        return ['slips' => [
          ['quote' => 'Quiet hours', 'why' => 'Two sections give other hours'],
          ['quote' => 'Purpose', 'why' => 'One word is not enough'],
          ['quote' => 'words that are not there', 'why' => 'Made up'],
          ['quote' => 'Who may apply', 'why' => 'It names nobody'],
        ]];
      }
      return isset($schema['properties']['html']) ? ['html' => \Drupal\meck_ai_documents\Converter::plain($user)] : [];
    }
    if (self::$replies && self::$replies[0] === FALSE) {
      array_shift(self::$replies);
      throw new \Drupal\ai\Exception\AiRateLimitException('Request rate limit has been exceeded.');
    }
    if (self::$replies && self::$replies[0] === NULL) {
      array_shift(self::$replies);
      throw new \RuntimeException('Connection refused');
    }
    return array_shift(self::$replies) ?? ['html' => ''];
  }

}
