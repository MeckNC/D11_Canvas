<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_canvas\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\filter\Entity\FilterFormat;
use Drupal\meck_ai_canvas\Drafter;
use Drupal\meck_ai_canvas\Form\DraftPageForm;
use Drupal\meck_ai_canvas\Placeholders;
use Drupal\meck_ai_core\Agents;
use Drupal\meck_ai_core\Model;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\Tests\canvas\Traits\GenerateComponentConfigTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A03 from description to draft, with the real Canvas and a scripted model.
 */
#[Group('meck_ai_canvas')]
#[RunTestsInSeparateProcesses]
class DraftPageTest extends CanvasKernelTestBase {

  use GenerateComponentConfigTrait;
  use UserCreationTrait;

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
    foreach (['full_html', 'filtered_html', 'simple'] as $format) {
      FilterFormat::create(['format' => $format, 'name' => $format])->save();
    }
    foreach (['meck_page', 'meck_service'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
    }
    \Drupal::service('module_installer')->install([
      'meck_canvas', 'meck_layouts', 'meck_heading', 'meck_text', 'meck_hero', 'meck_image_text_card',
      'meck_buttons', 'meck_accordion', 'meck_news_listing', 'meck_events_listing', 'meck_services_cards',
      'meck_quick_links', 'meck_page_alert', 'meck_cta', 'meck_ai_core', 'meck_ai_canvas',
    ]);
    foreach (['meck_page', 'meck_service'] as $type) {
      \Drupal::service('entity_display.repository')->getViewDisplay('node', $type)->enableLayoutBuilder()->setOverridable()->save();
    }
    $this->generateComponentConfig();
    foreach (['meck_page', 'meck_service'] as $type) {
      \Drupal::service('meck_canvas.template_builder')->build($type)->setStatus(TRUE)->save();
    }
    $this->createUser();
    $this->setCurrentUser($this->createUser(['access content', 'create meck_page content', 'create meck_service content', 'draft pages with meck ai']));
    ScriptedModel::$replies = ScriptedModel::$asked = [];
    $this->container->set('meck_ai_core.model', new ScriptedModel(\Drupal::service('meck_ai_core.gate')));
  }

  /**
   * Every component can be written, built and saved as a valid page.
   */
  public function testEveryComponent(): void {
    $drafter = \Drupal::service('meck_ai_canvas.drafter');
    $links = ['L1' => ['title' => 'Permits', 'url' => '/node/1', 'href' => '/permits']];
    $sample = static function (array $shape) use (&$sample): array {
      $out = [];
      foreach ($shape as $key => $kind) {
        $out[$key] = match (TRUE) {
          is_array($kind) => array_fill(0, 2, $sample($kind)),
          $kind === 'link' => 'L1',
          $kind === 'html' => '<p>Words with a <a href="L1">link</a>.</p>',
          default => 'Words',
        };
      }
      return $out;
    };
    $outline = $sections = $built = [];
    foreach (array_keys(Drafter::COMPONENTS) as $i => $id) {
      $outline[] = ['component' => $id, 'heading' => "Section $id", 'purpose' => 'x'];
      $sections[] = ['n' => $i + 1] + $sample(Drafter::COMPONENTS[$id][2]);
    }
    foreach (array_chunk($outline, Drafter::MAX_SECTIONS, TRUE) as $offset => $chunk) {
      $first = array_key_first($chunk);
      $reply = array_map(static fn($s) => ['n' => $s['n'] - $first] + $s, array_slice($sections, $first, count($chunk)));
      ScriptedModel::$replies = array_map(static fn($part) => ['sections' => $part], array_chunk($reply, 3));
      $draft = $drafter->write('service', 'Title', 'Request', '', [], array_values($chunk), $links);
      // This test site has no news, events or services to list.
      $this->assertSame([], preg_grep('/ list has nothing to show/', $draft['notes'], PREG_GREP_INVERT));
      $node = Node::create(['type' => 'meck_page', 'title' => 'All', 'status' => 0, TemplateBuilder::FIELD => $draft['tree']]);
      $violations = $node->get(TemplateBuilder::FIELD)->validate();
      $this->assertCount(0, $violations, $violations->count() ? $violations->get(0)->getPropertyPath() . ' ' . $violations->get(0)->getMessage() : '');
      $node->save();
      $built[] = json_encode($draft['tree'], JSON_UNESCAPED_SLASHES);
    }
    $this->assertStringContainsString('/permits', $built[0]);
    foreach (['hero', 'text', 'quick_link', 'accordion_panel', 'image_card', 'cta_card', 'buttons'] as $component) {
      $this->assertStringContainsString("sdc.meck_canvas.$component", $built[0]);
    }
  }

  /**
   * The whole form, with a model that invents things.
   */
  public function testForm(): void {
    $permits = Node::create(['type' => 'meck_page', 'title' => 'Birth records office', 'status' => 1]);
    $permits->save();
    $form = DraftPageForm::create($this->container);
    $state = new FormState();
    $build = $form->buildForm([], $state);
    $this->assertSame(['service', 'department', 'landing', 'information'], array_keys($build['type']['#options']));

    // Off: refused with a reason, nothing saved.
    $state->setValues(['type' => 'service', 'request' => 'A page about birth certificates. A copy costs $24.', 'source' => '', 'address' => '']);
    $form->validatePlan($build, $state);
    $form->submitPlan($build, $state);
    $this->assertNull($state->get('step'));
    $this->assertStringContainsString('A03 is turned off', (string) \Drupal::messenger()->messagesByType('error')[0]);
    \Drupal::messenger()->deleteAll();

    \Drupal::service('meck_ai_core.gate')->setEnabled('A03', TRUE);
    // The budget is $0 until someone sets it.
    $form->submitPlan($build, $state);
    $this->assertStringContainsString('monthly budget used', (string) \Drupal::messenger()->messagesByType('error')[0]);
    \Drupal::messenger()->deleteAll();
    $this->config('meck_ai_core.settings')->set('budgets.A03', 500)->save();

    ScriptedModel::$replies = [
      ['title' => 'Get a birth certificate', 'questions' => ['What is the phone number?', 'What are the hours?'], 'outline' => [
        ['component' => 'text', 'heading' => 'Cost', 'purpose' => 'What a copy costs.'],
        ['component' => 'carousel', 'heading' => 'Made up', 'purpose' => 'Not a County component.'],
        ['component' => 'faq', 'heading' => 'Questions', 'purpose' => 'Common questions.'],
        ['component' => 'cards', 'heading' => 'Bad', 'purpose' => 'Never comes back right.'],
        ['component' => 'text', 'heading' => 'Removed', 'purpose' => 'The editor unticks it.'],
      ]],
      ['sections' => [
        ['n' => 1, 'heading' => 'Cost', 'html' => '<p style="text-align:center" onclick="x()">A copy costs $24 and takes 6 weeks. <a href="L1">Visit the office</a> or <a href="https://evil.example/">order</a>.</p><script>alert(1)</script>'],
        ['n' => 2, 'heading' => 'How to reach us', 'html' => '<p>Call 704-555-0100 from 9 a.m. to 5 p.m.</p>'],
        ['n' => 3, 'heading' => 'Questions', 'items' => [['question' => 'Only one?', 'answer' => '<p>Yes.</p>']]],
      ]],
      ['sections' => [['n' => 4, 'heading' => 'Bad']]],
      ['sections' => [
        ['n' => 3, 'heading' => 'Questions', 'items' => [['question' => 'Can I order by mail?', 'answer' => '<p>[Add mail rules]</p>'], ['question' => 'Who can ask?', 'answer' => '<p>[Add who can ask]</p>']]],
        ['n' => 4, 'heading' => 'Bad'],
      ]],
    ];
    $form->submitPlan($build, $state);
    $this->assertSame('outline', $state->get('step'));
    $build = $form->buildForm([], $state);
    $this->assertSame('text', $build['outline'][1]['component']['#default_value'], 'An unknown component becomes text.');

    $rows = [];
    foreach ($state->get('plan')['outline'] as $i => $row) {
      $rows[$i] = ['keep' => $row['heading'] !== 'Removed', 'weight' => $i] + $row;
    }
    $rows[] = ['component' => '', 'heading' => '', 'purpose' => '', 'keep' => 1, 'weight' => 9];
    $state->setValues(['title' => 'Get a birth certificate', 'answers' => ['', '9 a.m. to 5 p.m.'], 'outline' => $rows]);
    $form->validateWrite($build, $state);
    $this->assertSame([], $state->getErrors());
    $form->submitWrite($build, $state);
    $this->assertSame([], \Drupal::messenger()->messagesByType('error'));
    $this->assertSame('done', $state->get('step'));

    // Only the two bad sections went back, once.
    $this->assertCount(4, ScriptedModel::$asked);
    $again = substr(ScriptedModel::$asked[3], strpos(ScriptedModel::$asked[3], 'SECTIONS TO WRITE'));
    $this->assertStringNotContainsString('1. component', $again);
    $this->assertStringContainsString('3. component faq', $again);
    $this->assertStringContainsString('4. component cards', $again);
    $this->assertStringNotContainsString('Removed', ScriptedModel::$asked[1]);

    $node = Node::load($state->get('nid'));
    $this->assertSame('meck_service', $node->bundle());
    $this->assertFalse($node->isPublished());
    $text = implode("\n", array_map(static fn($i) => json_encode(json_decode($i['inputs']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $node->get(TemplateBuilder::FIELD)->getValue()));
    $this->assertStringContainsString('$24', $text);
    $this->assertStringContainsString('9 a.m. to 5 p.m.', $text);
    $this->assertStringContainsString('<a href=\"/node/' . $permits->id() . '\">Visit the office</a> or order.', $text);
    foreach (['6 weeks', '704-555-0100', 'evil.example', 'script', 'alert(', 'onclick', 'text-align'] as $bad) {
      $this->assertStringNotContainsString($bad, $text);
    }
    $this->assertEqualsCanonicalizing(['[Add time frame]', '[Add phone number]', '[Add mail rules]', '[Add who can ask]', '[Add text for this section]'], array_values(array_unique(Placeholders::in($node))));
    $build = $form->buildForm([], $state);
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('[Add phone number]', $html);
    $this->assertStringContainsString('In &quot;Bad&quot;: AI did not write this section.', $html);
    $this->assertStringContainsString('/canvas/editor/node/' . $node->id(), $html);

    $this->assertStringNotContainsString('&amp;quot;', $html, 'Notes are escaped once.');

    // It cannot be published with facts missing, by either road.
    $node->setPublished();
    $messages = array_map(static fn($v) => (string) $v->getMessage(), iterator_to_array($node->validate()));
    $this->assertNotEmpty(preg_grep('/Fill in the missing facts/', $messages));
    $node->save();
    $this->assertFalse(Node::load($node->id())->isPublished());
    // Filled in: it can.
    $tree = json_decode(preg_replace('/\[Add [^\]]+\]/', 'a fact', json_encode($node->get(TemplateBuilder::FIELD)->getValue())), TRUE);
    $node->set(TemplateBuilder::FIELD, $tree)->setPublished()->save();
    $this->assertTrue(Node::load($node->id())->isPublished());
    $this->assertFalse(Placeholders::isDraft($node));
    // Other pages may say "[Add ...]".
    $permits->setTitle('[Add your event]')->save();
    $this->assertTrue(Node::load($permits->id())->isPublished());
  }

  /**
   * One bad reply costs its own sections at most, never the draft.
   */
  public function testBadReplies(): void {
    $drafter = \Drupal::service('meck_ai_canvas.drafter');
    $outline = array_map(static fn($i) => ['component' => 'text', 'heading' => "Part $i", 'purpose' => 'x'], range(1, 5));
    $say = static fn(int ...$n) => ['sections' => array_map(static fn($i) => ['n' => $i, 'heading' => "Part $i", 'html' => '<p>Words.</p>'], $n)];
    $bad = new \UnexpectedValueException('The model did not return the expected JSON.');

    // The first group fails once, then comes back.
    ScriptedModel::$replies = [$bad, $say(4, 5), $say(1, 2, 3)];
    $this->assertSame([], $drafter->write('service', 'T', 'R', '', [], $outline, [])['notes']);
    $this->assertCount(3, ScriptedModel::$asked);
    // Numbers that start over: the order decides.
    ScriptedModel::$replies = [$say(1, 2, 3), $say(1, 2)];
    $this->assertSame([], $drafter->write('service', 'T', 'R', '', [], $outline, [])['notes']);
    // It never comes back: the others are kept, with a note for each.
    ScriptedModel::$replies = [$bad, $say(4, 5), $bad];
    $this->assertCount(3, $drafter->write('service', 'T', 'R', '', [], $outline, [])['notes']);
    // Nothing usable at all: the real reason comes through.
    ScriptedModel::$replies = [$bad, $bad, $bad, $bad];
    $this->expectExceptionObject($bad);
    $drafter->write('service', 'T', 'R', '', [], $outline, []);
  }

  /**
   * Fields a level down are read, and nothing in the outline is dropped.
   */
  public function testEverySectionIsKept(): void {
    $drafter = \Drupal::service('meck_ai_canvas.drafter');
    $outline = [];
    foreach (['hero', 'text', 'text', 'faq', 'cards', 'text'] as $i => $c) {
      $outline[] = ['component' => $c, 'heading' => 'Part ' . 'abcdef'[$i], 'purpose' => 'x'];
    }
    $words = static fn(array $draft): string => json_encode(array_map(static fn($i) => is_string($i['inputs']) ? json_decode($i['inputs'], TRUE) : $i['inputs'], $draft['tree']), JSON_UNESCAPED_SLASHES);
    // The ways models answer: by key, nested by component or in "fields".
    ScriptedModel::$replies = [
      ['sections' => [
        ['n' => 1, 'hero' => ['heading' => 'Hero words', 'text' => 'Intro', 'buttons' => []]],
        ['n' => 2, 'component' => 'text', 'fields' => ['heading' => 'Nested', 'html' => '<p>Nested words.</p>']],
        ['n' => 3, 'content' => '<p>No heading came back.</p>'],
      ]],
      ['s4' => ['heading' => 'Part d', 'items' => [['question' => 'Only one?', 'answer' => '<p>Yes.</p>']]], 's5' => ['heading' => 'Part e'], 's6' => ['heading' => 'Part f', 'html' => '<p>Last words.</p>']],
      ['s4' => ['heading' => 'Part d', 'items' => [['question' => 'Only one?', 'answer' => '<p>Yes.</p>']]], 's5' => ['heading' => '', 'cards' => []]],
    ];
    $draft = $drafter->write('service', 'T', 'R', '', [], $outline, []);
    $text = $words($draft);
    $at = -1;
    foreach (['Hero words', 'Nested words.', 'No heading came back.', 'Only one?', '[Add text for this section]', 'Last words.'] as $part) {
      $next = strpos($text, $part);
      $this->assertNotFalse($next, "$part is there.");
      $this->assertGreaterThan($at, $next, "$part is in outline order.");
      $at = $next;
    }
    foreach (['Part c', 'Part d', 'Part e'] as $heading) {
      $this->assertStringContainsString($heading, $text);
    }
    $this->assertCount(2, $draft['notes']);
    $node = Node::create(['type' => 'meck_page', 'title' => 'All', 'status' => 0, TemplateBuilder::FIELD => $draft['tree']]);
    $this->assertCount(0, $node->get(TemplateBuilder::FIELD)->validate());
    // Filled in: nothing is left, though the Layers panel keeps its names.
    $this->assertSame(['[Add text for this section]'], Placeholders::in($node));
    $tree = $node->get(TemplateBuilder::FIELD)->getValue();
    foreach ($tree as &$item) {
      $item['inputs'] = is_string($item['inputs']) ? str_replace('[Add text for this section]', 'Words', $item['inputs']) : json_decode(str_replace('[Add text for this section]', 'Words', json_encode($item['inputs'])), TRUE);
    }
    unset($item);
    $node->set(TemplateBuilder::FIELD, $tree);
    $this->assertSame([], Placeholders::in($node));
    // The schema is strict: every key required, no others.
    $this->assertSame(['s1', 's2', 's3'], ScriptedModel::$schemas[0]['required']);
    $this->assertSame(['heading', 'html'], ScriptedModel::$schemas[0]['properties']['s2']['required']);
    $this->assertFalse(ScriptedModel::$schemas[0]['properties']['s2']['additionalProperties']);
    // A long placeholder counts as a missing fact.
    $this->assertSame(1, preg_match(\Drupal\meck_ai_canvas\Facts::PLACEHOLDER, '[Add who can request a birth certificate copy and any limits on applying for someone else.]'));
  }

  /**
   * Empty lists and links with no page are marked, not left blank or dropped.
   */
  public function testListsAndMissingLinks(): void {
    $drafter = \Drupal::service('meck_ai_canvas.drafter');
    $outline = [];
    foreach (['services' => 'Our services', 'events' => 'Coming up', 'text_links' => 'Related pages', 'actions' => 'Take action', 'text_links ' => 'No links'] as $c => $heading) {
      $outline[] = ['component' => trim($c), 'heading' => $heading, 'purpose' => 'x'];
    }
    ScriptedModel::$replies = [[
      's3' => ['heading' => 'Related pages', 'html' => '<p>See these.</p>', 'links' => [['text' => 'Permits', 'link' => 'L1'], ['text' => 'Other vital records', 'link' => ''], ['text' => '[Add waste help page]', 'link' => '']]],
      's4' => ['heading' => 'Take action', 'cards' => [['title' => 'Apply', 'text' => 'Start now.', 'button' => 'Apply', 'link' => 'L1'], ['title' => 'Share a concern', 'text' => 'Tell us.', 'button' => 'Get help', 'link' => '']]],
      's5' => ['heading' => 'No links', 'html' => '<p>Only words.</p>', 'links' => []],
    ]];
    $draft = $drafter->write('department', 'T', 'R', '', [], $outline, ['L1' => ['title' => 'Permits', 'url' => '/node/1', 'href' => '/permits']]);
    $node = Node::create(['type' => 'meck_page', 'title' => 'All', 'status' => 0, TemplateBuilder::FIELD => $draft['tree']]);
    $this->assertCount(0, $node->get(TemplateBuilder::FIELD)->validate());
    $this->assertEqualsCanonicalizing([
      '[Add services, or pick a department for the list below]', '[Add events, or delete this section]',
      '[Add link: Other vital records]', '[Add waste help page]', '[Add link: Get help]',
    ], array_values(array_unique(Placeholders::in($node))));
    $text = json_encode($draft['tree'], JSON_UNESCAPED_SLASHES);
    foreach (['Our services', 'Coming up', 'Share a concern', 'Only words.', 'base:node/1'] as $part) {
      $this->assertStringContainsString($part, $text);
    }
    $this->assertCount(5, $draft['notes']);
    $this->assertStringContainsString('meck_events_listing', $text);
  }

  /**
   * Back keeps the edits, and a page from the browser's history still works.
   */
  public function testBackKeepsTheOutline(): void {
    \Drupal::service('meck_ai_core.gate')->setEnabled('A03', TRUE);
    $this->config('meck_ai_core.settings')->set('budgets.A03', 500)->save();
    ScriptedModel::$replies = [['title' => 'Birth', 'questions' => ['Phone?'], 'outline' => [
      ['component' => 'text', 'heading' => 'One', 'purpose' => 'x'],
      ['component' => 'text', 'heading' => 'Two', 'purpose' => 'x'],
    ]]];
    $form = DraftPageForm::create($this->container);
    $state = new FormState();
    $build = $form->buildForm([], $state);
    $state->setValues(['type' => 'service', 'request' => 'A birth page.', 'source' => '', 'address' => '']);
    $form->submitPlan($build, $state);
    $id = $state->get('draft');

    $state->setUserInput(['title' => 'My title', 'answers' => ['704-555-0100'], 'outline' => [
      ['component' => 'text', 'heading' => 'One, edited', 'purpose' => 'x', 'keep' => '1', 'weight' => '5'],
      ['component' => 'faq', 'heading' => 'Two', 'purpose' => 'x', 'weight' => '1'],
      ['component' => 'made_up', 'heading' => 'No', 'purpose' => 'x', 'weight' => '2'],
    ]]);
    $form->submitBack($build, $state);
    $this->assertSame('describe', $state->get('step'));
    $build = $form->buildForm([], $state);
    $this->assertArrayHasKey('resume', $build['actions']);
    $form->submitResume($build, $state);
    $build = $form->buildForm([], $state);
    $this->assertSame('My title', $build['title']['#default_value']);
    $this->assertSame('704-555-0100', $build['answers'][0]['#default_value']);
    $this->assertSame(['Two', 'One, edited'], [$build['outline'][0]['heading']['#default_value'], $build['outline'][1]['heading']['#default_value']]);
    $this->assertFalse($build['outline'][0]['keep']['#default_value']);

    // The browser's Back button: a fresh form state and only the draft's ID.
    $fresh = new FormState();
    $fresh->setUserInput(['draft' => $id, 'outline' => []]);
    $form->buildForm([], $fresh);
    $this->assertSame('outline', $fresh->get('step'));
    // Someone else's ID, or a made-up one, is worth nothing.
    $this->setCurrentUser($this->createUser(['draft pages with meck ai']));
    $other = new FormState();
    $other->setUserInput(['draft' => $id, 'outline' => []]);
    $form->buildForm([], $other);
    $this->assertNull($other->get('step'));
  }

  /**
   * Canvas's own assistant, which can write code, is still refused.
   */
  public function testCanvasAssistantStaysOff(): void {
    \Drupal::service('meck_ai_core.gate')->setEnabled('A03', TRUE);
    $agent = Agents::fromTags(['canvas_ai']);
    $this->assertSame('A04', $agent);
    $this->assertFalse(\Drupal::service('meck_ai_core.gate')->check($agent, 'model.chat')[0]);
  }

}

/**
 * Returns prepared replies, through the real gate.
 */
class ScriptedModel extends Model {

  public static array $replies = [];
  public static array $asked = [];
  public static array $schemas = [];

  private $realGate;

  public function __construct($gate) {
    parent::__construct($gate);
    $this->realGate = $gate;
  }

  public function json(string $agent, string $system, string $user, array $context = [], array $schema = []): array {
    if (\Drupal::currentUser()->isAuthenticated() && str_contains($user, 'birth')) {
      $this->realGate->require($agent, 'model.chat', $context);
    }
    self::$asked[] = $user;
    self::$schemas[] = $schema;
    $reply = array_shift(self::$replies) ?? [];
    if ($reply instanceof \Throwable) {
      throw $reply;
    }
    return $reply;
  }

}
