<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_publish_checks\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_ai_core\GateDeniedException;
use Drupal\meck_ai_core\Model;
use Drupal\meck_publish_checks\Fingerprint;
use Drupal\meck_publish_checks\Form\ChecksForm;
use Drupal\meck_publish_checks\Store;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\Entity\Role;
use Symfony\Component\Routing\Route;

/**
 * A page goes live only after both checks pass.
 *
 * @group meck_publish_checks
 */
final class PublishChecksKernelTest extends KernelTestBase {

  use ContentModerationTestTrait;
  use UserCreationTrait;

  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter', 'path_alias', 'workflows', 'content_moderation', 'meck_component_base', 'meck_ai_core', 'meck_ai_quality', 'meck_ai_editor', 'meck_publish_checks'];

  /**
   * The model's answers: words to change => [new words, kind].
   */
  public static array $answers = [];
  public static ?\Exception $fails = NULL;
  public static int $asked = 0;
  public static string $easier = '';

  protected function setUp(): void {
    parent::setUp();
    $this->container->get('module_handler')->loadInclude('meck_publish_checks', 'install');
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('content_moderation_state');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('meck_ai_core', ['meck_ai_audit', 'meck_ai_finding']);
    $this->installConfig(['system', 'filter', 'node', 'content_moderation', 'meck_ai_core']);
    FilterFormat::create(['format' => 'open', 'name' => 'Open'])->save();
    foreach (['page', 'ordinance'] as $type) {
      NodeType::create(['type' => $type, 'name' => ucfirst($type)])->save();
    }
    FieldStorageConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'type' => 'text_long'])->save();
    foreach (['page', 'ordinance'] as $type) {
      FieldConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'bundle' => $type, 'label' => 'Body'])->save();
      \Drupal::service('entity_display.repository')->getViewDisplay('node', $type)->setComponent('body', ['type' => 'text_default'])->save();
    }
    $workflow = $this->createEditorialWorkflow();
    $type = $workflow->getTypePlugin();
    $configuration = $type->getConfiguration();
    $configuration['states']['ready_to_publish'] = ['label' => 'Ready to publish', 'weight' => 1, 'published' => FALSE, 'default_revision' => FALSE];
    $configuration['transitions']['submit_for_publishing'] = ['label' => 'Ready to publish', 'from' => ['draft'], 'to' => 'ready_to_publish', 'weight' => 5];
    $configuration['transitions']['publish']['from'][] = 'ready_to_publish';
    $type->setConfiguration($configuration);
    $type->addEntityTypeAndBundle('node', 'page');
    $type->addEntityTypeAndBundle('node', 'ordinance');
    $workflow->save();

    self::$answers = [];
    self::$fails = NULL;
    self::$asked = 0;
    $model = $this->createMock(Model::class);
    $model->method('available')->willReturn(TRUE);
    $model->method('json')->willReturnCallback(static function (string $agent, string $system, string $user): array {
      self::$asked++;
      if (self::$fails) {
        throw self::$fails;
      }
      if (str_contains($system, 'You write link text')) {
        return ['links' => [['link' => 1, 'words' => 'Apply for a deck permit']]];
      }
      if (str_contains($system, 'plain-language editor')) {
        return ['passages' => [['passage' => 1, 'text' => self::$easier]]];
      }
      if (str_contains($system, '"passages"')) {
        return ['passages' => [['passage' => 1, 'text' => str_replace('<a-1>', 'use <a-1>', explode('. ', trim($user), 2)[1])]]];
      }
      $changes = [];
      foreach (preg_split('/^--- Text (\d+).*$/m', $user, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
        foreach ($i && $i % 2 === 0 ? self::$answers : [] as $old => [$new, $kind]) {
          if (str_contains($part, $old)) {
            $changes[] = ['text' => $i / 2, 'original' => $old, 'proposed' => $new, 'kind' => $kind, 'reason' => 'Because'];
          }
        }
      }
      return ['changes' => $changes, 'questions' => []];
    });
    $this->container->set('meck_ai_core.model', $model);
    $this->container->get('meck_ai_core.gate')->setEnabled('A17', TRUE);
    $this->container->get('meck_publish_checks.gate')->enforce = TRUE;
    $this->setUpCurrentUser([], [], TRUE);
  }

  private function page(string $body, string $state = 'ready_to_publish', string $type = 'page'): NodeInterface {
    $node = Node::create(['type' => $type, 'title' => 'Deck permits', 'moderation_state' => $state, 'body' => ['value' => $body, 'format' => 'open']]);
    $node->save();
    return $node;
  }

  private function process(NodeInterface $node): array {
    $this->container->get('meck_publish_checks.runner')->process((int) $node->id());
    $latest = $this->latest($node);
    return [$latest, $this->store()->approval((int) $node->id(), Fingerprint::of($latest))];
  }

  private function latest(NodeInterface $node): NodeInterface {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    return $storage->loadRevision($storage->getLatestRevisionId($node->id()));
  }

  private function live(NodeInterface $node): NodeInterface {
    return \Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($node->id());
  }

  private static function rules(array $fixes): array {
    $rules = array_column($fixes, 'rule');
    sort($rules);
    return $rules;
  }

  private function store(): Store {
    return $this->container->get('meck_publish_checks.store');
  }

  /**
   * From "Publish" on a new page to live, with fixes on the way.
   */
  public function testNewPage(): void {
    self::$answers = ['recieve' => ['receive', 'spelling'], 'In order to get' => ['To get', 'plain']];
    $node = $this->page('<p>In order to get a permit, <a href="https://a.example/x">click here</a>. You recieve it by October 6th.</p><p>• An ID</p><p>• A form</p>', 'published');
    $this->assertFalse($this->live($node)->isPublished(), 'A new page cannot go live at once.');
    $this->assertSame('ready_to_publish', $this->latest($node)->moderation_state->value);
    $this->assertTrue($this->store()->busy((int) $node->id()));

    [$latest, $approval] = $this->process($node);
    $this->assertSame('<p>In order to get a permit, use <a href="https://a.example/x">Apply for a deck permit</a>. You receive it by Oct. 6.</p><ul><li>An ID</li><li>A form</li></ul>', $latest->body->value);
    $this->assertSame([], $approval['editorial']['problems']);
    $this->assertSame([], $approval['accessibility']['problems']);
    $this->assertTrue(Store::passed($approval));
    $this->assertSame('ready_to_publish', $latest->moderation_state->value, 'A person publishes.');
    $this->assertFalse($this->live($node)->isPublished());
    $this->assertSame(4, $this->store()->run((int) $node->id())['made'], 'The editor opens again to show them.');
    $this->process($latest);
    $this->assertSame(4, $this->store()->run((int) $node->id())['made']);
    $this->container->get('meck_publish_checks.runner')->request((int) $node->id());
    $this->process($latest);
    $this->assertSame(0, $this->store()->run((int) $node->id())['made'], 'Nothing new in a second run.');
    $this->assertSame(['ap-date', 'link-words', 'list-fake', 'spelling'], self::rules($this->store()->fixes((int) $node->id())));

    $this->container->get('meck_publish_checks.gate')->move($latest, 'published', 'Go.');
    $this->assertTrue($this->live($node)->isPublished());
  }

  /**
   * A live page stays as it is until its new version has passed.
   */
  public function testEditOfLivePage(): void {
    $gate = $this->container->get('meck_publish_checks.gate');
    $gate->enforce = FALSE;
    $node = $this->page('<p>Old text with <a href="/y">here</a>.</p>', 'published');
    $gate->enforce = TRUE;
    $this->assertTrue($this->live($node)->isPublished(), 'Pages that are live stay live.');

    // Saving it without a change is not an edit.
    $same = $this->live($node);
    $same->setNewRevision(TRUE);
    $same->save();
    $this->assertTrue($this->live($node)->isPublished());
    $this->assertSame('published', $this->latest($node)->moderation_state->value);

    $edit = $this->live($node);
    $edit->set('body', ['value' => '<p>New text [Add phone number].</p>', 'format' => 'open']);
    $edit->save();
    $this->assertStringContainsString('Old text', $this->live($node)->body->value);
    $this->assertTrue($this->live($node)->isPublished());
    [$latest, $approval] = $this->process($node);
    $this->assertSame('ready_to_publish', $latest->moderation_state->value);
    $this->assertFalse($approval['editorial']['pass']);
    $this->assertStringContainsString('[Add phone number]', $approval['editorial']['problems'][0]['what']);
    $this->assertTrue($approval['accessibility']['pass']);

    // Trying again does not help, and fixing it does.
    $again = $this->latest($node);
    $again->set('moderation_state', 'published')->save();
    $this->assertStringContainsString('Old text', $this->live($node)->body->value);
    $this->assertFalse(meck_publish_checks_scheduler_publishing_allowed($this->latest($node)));
    $fixed = $this->latest($node);
    $fixed->set('body', ['value' => '<p>New text 704-555-0100.</p>', 'format' => 'open'])->save();
    [$latest, $approval] = $this->process($node);
    $this->assertTrue(Store::passed($approval));
    $this->assertNull(meck_publish_checks_scheduler_publishing_allowed($latest));
    $this->assertFalse($gate->isLive($latest), 'Approved is not yet live.');
    $this->assertTrue($gate->isLive($this->live($node)));

    // Canvas checks a copy of a translated page, and tidies what it saves. The
    // approval belongs to that one save.
    $gate->clear(clone $latest, $gate->allowed($latest));
    $saved = $this->latest($node);
    $saved->set('body', ['value' => '<p>New text 704-555-0100.</p><p></p>', 'format' => 'open'])->set('moderation_state', 'published')->save();
    $this->assertTrue($gate->isLive($saved));
    $this->assertStringContainsString('<p></p>', $this->live($node)->body->value);
    $this->assertFalse($gate->isCleared($saved));
    $refused = $this->latest($node)->set('title', 'Not checked');
    $gate->clear($refused, $gate->allowed($refused));
    $refused->save();
    $this->assertSame('Deck permits', $this->live($node)->label());
    $latest = $this->latest($node);

    // An edit after the approval needs a new one.
    $latest->set('title', 'Another title')->set('moderation_state', 'published')->save();
    $this->assertSame('Deck permits', $this->live($node)->label());
  }

  /**
   * Draft, Submitted, Ready to publish, Published.
   */
  public function testSubmittedState(): void {
    foreach (['content_admin', 'developer', 'webmaster', 'content_contributor'] as $id) {
      $role = Role::create(['id' => $id, 'label' => $id]);
      $role->grantPermission('use editorial transition submit_for_publishing')->grantPermission('use editorial transition create_new_draft');
      if ($id !== 'content_contributor') {
        $role->grantPermission('use editorial transition publish');
      }
      $role->save();
    }
    $this->assertStringContainsString('Submitted', meck_publish_checks_update_11001());
    meck_publish_checks_update_11001();
    $gate = $this->container->get('meck_publish_checks.gate');
    $runner = $this->container->get('meck_publish_checks.runner');
    $states = static fn(array $transitions): array => array_values(array_unique(array_map(static fn($t): string => $t->to()->id(), $transitions)));

    // Publish is held back, and a page that passes gets ready by itself.
    self::$answers = ['recieve' => ['receive', 'spelling']];
    $node = $this->page('<p>You recieve it.</p>', 'published');
    $this->assertSame('submitted', $this->latest($node)->moderation_state->value);
    [$latest, $approval] = $this->process($node);
    $this->assertTrue(Store::passed($approval));
    $this->assertSame('ready_to_publish', $latest->moderation_state->value);
    $this->assertSame('Both publishing checks passed.', $latest->getRevisionLogMessage());
    $this->assertFalse($this->live($node)->isPublished());

    // Who may do what with it.
    $may = [];
    foreach (['content_contributor', 'content_admin', 'developer', 'webmaster'] as $id) {
      $user = $this->createUser();
      $user->addRole($id)->save();
      $may[$id] = in_array('published', $states($this->container->get('content_moderation.state_transition_validation')->getValidTransitions($latest, $user)), TRUE);
      $this->assertNotContains('ready_to_publish', $states($this->container->get('content_moderation.state_transition_validation')->getValidTransitions($latest, $user)));
    }
    $this->assertSame(['content_contributor' => FALSE, 'content_admin' => FALSE, 'developer' => FALSE, 'webmaster' => TRUE], $may);

    // An edit has to be checked again, whatever the form says.
    $latest->set('body', ['value' => '<p>You recieve it. [Add phone number]</p>', 'format' => 'open'])->save();
    $this->assertSame('submitted', $this->latest($node)->moderation_state->value);
    [$latest, $approval] = $this->process($node);
    $this->assertFalse(Store::passed($approval));
    $this->assertSame('draft', $latest->moderation_state->value);
    $this->assertStringContainsString('back to draft, 1 thing to fix', $latest->getRevisionLogMessage());

    // Nobody can say by hand that a page is ready.
    $latest->set('moderation_state', 'ready_to_publish')->save();
    $this->assertSame('submitted', $this->latest($node)->moderation_state->value);

    // Without AI it waits: that is not the writer's to fix.
    self::$fails = new GateDeniedException('the AI account has no credits left');
    $fixed = $this->latest($node);
    $fixed->set('body', ['value' => '<p>You get it by mail.</p>', 'format' => 'open'])->save();
    [$latest] = $this->process($node);
    $this->assertSame('submitted', $latest->moderation_state->value);
    self::$fails = NULL;
    $runner->request((int) $node->id());
    [$latest] = $this->process($node);
    $this->assertSame('ready_to_publish', $latest->moderation_state->value);

    // A webmaster publishes, and the next draft that says the same is ready.
    $gate->move($latest, 'published', 'Go.');
    $this->assertTrue($this->live($node)->isPublished());
  }

  /**
   * AI that does not answer is nothing for the writer to fix, and is retried.
   */
  public function testAiDoesNotAnswer(): void {
    meck_publish_checks_update_11001();
    $runner = $this->container->get('meck_publish_checks.runner');
    self::$fails = new \RuntimeException('Error invoking model response: Missing bearer or basic authentication in header');
    $node = $this->page('<p>You get it by mail.</p>', 'published');
    $nid = (int) $node->id();
    [$latest, $approval] = $this->process($node);
    $this->assertSame('submitted', $latest->moderation_state->value);
    $this->assertTrue(Store::waits($approval));
    $this->assertFalse(Store::passed($approval));
    $this->assertStringContainsString('check the AI key', $approval['editorial']['problems'][0]['what']);
    $this->assertStringContainsString('Waiting for AI', (string) ChecksForm::badge($approval, 'editorial', FALSE)['#value']);
    $this->assertTrue($runner->retries($nid));

    // Too early, then in time. Whoever looks at the page starts it.
    $runner->retry($nid);
    $this->assertTrue($runner->retries($nid));
    self::$fails = NULL;
    \Drupal::keyValue('meck_publish_checks_run')->set((string) $nid, ['time' => time() - 90] + $this->store()->run($nid));
    $runner->retry($nid);
    $this->assertTrue($this->store()->busy($nid));
    $runner->destruct();
    $this->assertSame('ready_to_publish', $this->latest($node)->moderation_state->value);
    $this->assertFalse($runner->retries($nid));

    // A fault of the page sends it back, whether AI answers or not.
    self::$fails = new \RuntimeException('No answer');
    $bad = $this->page('<p>Call us. [Add phone number]</p>', 'submitted');
    [$latest, $approval] = $this->process($bad);
    $this->assertSame('draft', $latest->moderation_state->value);
    $this->assertFalse(Store::waits($approval));
    $this->assertStringContainsString('1 thing to fix', $latest->getRevisionLogMessage());
  }

  /**
   * With all AI stopped, code still fixes and checks, and nothing waits.
   */
  public function testAllAiStopped(): void {
    meck_publish_checks_update_11001();
    $ai = $this->container->get('meck_ai_core.gate');
    $ai->setStopAll(TRUE);
    $node = $this->page('<p>Come at 9:00 AM on October 6th.</p>', 'published');
    [$latest, $approval] = $this->process($node);
    $this->assertSame(0, self::$asked);
    $this->assertStringContainsString('9 a.m. on Oct. 6', $latest->body->value);
    $this->assertTrue(Store::passed($approval));
    $this->assertTrue(Store::skipped($approval));
    $this->assertSame('ready_to_publish', $latest->moderation_state->value);
    $this->assertStringContainsString('AI is off', $latest->getRevisionLogMessage());
    $this->assertStringContainsString('without AI', (string) ChecksForm::badge($approval, 'editorial', FALSE)['#value']);
    $this->assertFalse($this->live($node)->isPublished());
    $gate = $this->container->get('meck_publish_checks.gate');
    $gate->move($latest, 'published', 'Published.');
    $this->assertTrue($this->live($node)->isPublished());

    // The rules still hold a page back.
    [$latest, $approval] = $this->process($this->page('<p>Call us. [Add phone number]</p>', 'submitted'));
    $this->assertSame('draft', $latest->moderation_state->value);
    $this->assertFalse(Store::passed($approval));
    [, $approval] = $this->process($this->page('<p>To apply, <a href="/node/1">click here</a>.</p>', 'submitted'));
    $this->assertFalse($approval['accessibility']['pass']);
    $this->assertSame(0, self::$asked);

    // A new version is reviewed again when AI is back.
    $ai->setStopAll(FALSE);
    [$latest, $approval] = $this->process($this->page('<p>Other words.</p>', 'submitted'));
    $this->assertGreaterThan(0, self::$asked);
    $this->assertFalse(Store::skipped($approval));
    $this->assertSame('ready_to_publish', $latest->moderation_state->value);
  }

  /**
   * Nobody picks "Ready to publish", also not who may use every step.
   */
  public function testReadyIsNotOffered(): void {
    meck_publish_checks_update_11001();
    $node = $this->page('<p>You get it by mail.</p>', 'submitted');
    $state = \Drupal::service('entity_display.repository')->getFormDisplay('node', 'page')->setComponent('moderation_state', ['type' => 'moderation_state_default']);
    $state->save();
    $form = \Drupal::service('entity.form_builder')->getForm($node);
    $options = $form['moderation_state']['widget'][0]['state']['#options'];
    $this->assertArrayHasKey('submitted', $options);
    $this->assertArrayHasKey('published', $options);
    $this->assertArrayNotHasKey('ready_to_publish', $options);
  }

  /**
   * Hard wording is not rewritten without being asked; it gets a warning.
   */
  public function testHardWordingOnlyWarns(): void {
    meck_publish_checks_update_11001();
    self::$answers = ['TEST' => ['Test', 'ap'], 'In order to' => ['To', 'plain']];
    $body = '<p>In order to facilitate the administrative determination of eligibility, applicants must subsequently provide documentation establishing residential occupancy, verification of household composition, and certification of anticipated annual compensation. Documentation is subsequently evaluated by administrative personnel.</p>';
    $node = Node::create(['type' => 'page', 'title' => 'TEST permits', 'moderation_state' => 'submitted', 'body' => ['value' => $body, 'format' => 'open']]);
    $node->save();
    [$latest, $approval] = $this->process($node);
    $this->assertSame($body, $latest->body->value);
    $this->assertSame('TEST permits', $latest->label());
    $this->assertTrue(Store::passed($approval));
    $this->assertSame('ready_to_publish', $latest->moderation_state->value);
    $this->assertGreaterThan(8, max(array_column($approval['editorial']['advice'], 'grade')));
  }

  /**
   * The site's default meta tags are not a change to the page.
   */
  public function testDefaultMetaTagsAreNoChange(): void {
    $written = new \ReflectionMethod(Fingerprint::class, 'written');
    $tags = static fn(string $title): array => Fingerprint::clean([['value' => json_encode(['title' => $title, 'description' => '[node:summary]'])]]);
    $this->assertNull($written->invoke(NULL, $tags('[node:title] | [site:name]')));
    $this->assertSame([['value' => ['title' => 'Rent a shelter']]], $written->invoke(NULL, $tags('Rent a shelter')));
  }

  /**
   * "Publish" in Canvas, for a page that is ready to publish and was edited.
   */
  public function testPublishReadyPageInCanvas(): void {
    meck_publish_checks_update_11001();
    foreach (['editor' => 'submit_for_publishing', 'webmaster' => 'publish', 'reader' => 'create_new_draft'] as $id => $transition) {
      Role::create(['id' => $id, 'label' => $id])->grantPermission("use editorial transition $transition")->grantPermission('use text format open')->save();
    }
    $node = $this->page('<p>You receive it.</p>', 'submitted');
    [$latest] = $this->process($node);
    $this->assertSame('ready_to_publish', $latest->moderation_state->value);
    $messages = static fn(NodeInterface $copy): array => array_map(static fn($v): string => strip_tags((string) $v->getMessage()), iterator_to_array($copy->validate()));
    $as = function (string $role): void {
      $user = $this->createUser();
      $user->addRole($role)->save();
      $this->container->get('current_user')->setAccount($user);
    };
    $wrong = 'Invalid state transition from Ready to publish to Ready to publish';
    $refused = 'Not published: "Deck permits" has not passed the publishing checks yet.';

    // Any other form keeps to the steps of the workflow.
    $as('webmaster');
    $this->assertSame([$wrong], $messages($latest));

    $request = \Drupal::requestStack()->getCurrentRequest();
    $request->attributes->set('_route', 'canvas.api.auto-save.post');
    $request->attributes->set('_route_object', new Route('/canvas/api/v0/auto-saves/publish'));
    \Drupal::service('current_route_match')->resetRouteMatch();
    $this->assertSame([], $messages($latest));
    $latest->set('body', ['value' => '<p>You receive it by mail.</p>', 'format' => 'open']);
    $this->assertSame([$refused], $messages($latest), 'Only the reason that counts.');
    $as('editor');
    $this->assertSame([], $messages($latest), 'Saved, and submitted again.');
    $as('reader');
    $this->assertSame([$wrong], $messages($latest));
  }

  /**
   * A high reading level only warns, and AI makes it easier when asked.
   */
  public function testSimplify(): void {
    meck_publish_checks_update_11001();
    $hard = 'Residents who are interested in obtaining additional information regarding the utilization of recreational facilities may communicate with the administrative office of the department.';
    $more = str_repeat('Individuals requiring supplementary documentation regarding participation should familiarize themselves with applicable organizational administrative procedures immediately. ', 7);
    $node = $this->page("<p>$hard</p><p>$more</p>", 'submitted');
    [$latest, $approval] = $this->process($node);
    $this->assertTrue(Store::passed($approval), 'A warning does not stop the page.');
    $this->assertGreaterThan(8, max(array_column($approval['editorial']['advice'], 'grade')));
    $this->assertSame('ready_to_publish', $latest->moderation_state->value);

    $nid = (int) $node->id();
    $runner = $this->container->get('meck_publish_checks.runner');
    // Words that change what the page says are dropped.
    self::$easier = 'Residents must pay $5 to use a park.';
    $runner->request($nid, TRUE);
    [$latest] = $this->process($node);
    $this->assertStringContainsString($hard, $latest->body->value);
    $this->assertStringContainsString('nothing that it could safely', $this->store()->run($nid)['note']);

    self::$easier = 'Residents may ask the department office how to use a park.';
    $runner->request($nid, TRUE);
    [$latest] = $this->process($node);
    $this->assertStringContainsString('<p>' . self::$easier . '</p>', $latest->body->value);
    $this->assertSame('ready_to_publish', $latest->moderation_state->value);
    $this->assertStringContainsString('made 1 ', $this->store()->run($nid)['note']);
    $this->assertSame('', $runner->undo($nid, (string) array_key_first(array_filter($this->store()->fixes($nid), static fn(array $f): bool => $f['rule'] === 'reading'))));
    $this->assertStringContainsString($hard, $this->latest($node)->body->value);
  }

  /**
   * A required field that is empty is named once, in plain words.
   */
  public function testBlockersInPlainWords(): void {
    FieldConfig::loadByName('node', 'page', 'body')->setRequired(TRUE)->save();
    $node = Node::create(['type' => 'page', 'title' => 'Deck permits', 'moderation_state' => 'draft']);
    $node->save();
    $lines = array_column($this->container->get('meck_publish_checks.runner')->blockers($node), 'what');
    $this->assertSame(['Body is required.'], $lines);
  }

  public function testUndo(): void {
    self::$answers = ['recieve' => ['receive', 'spelling'], 'In order to get' => ['To get', 'plain']];
    $node = $this->page('<p>In order to get help, call. You recieve it.</p>');
    [, $approval] = $this->process($node);
    $this->assertTrue(Store::passed($approval));
    $nid = (int) $node->id();
    $runner = $this->container->get('meck_publish_checks.runner');
    $asked = self::$asked;
    $id = static fn(array $fixes, string $rule): string => (string) array_key_first(array_filter($fixes, static fn(array $f): bool => $f['rule'] === $rule));

    // A mistake that is put back stops the page.
    $this->assertSame('', $runner->undo($nid, $id($this->store()->fixes($nid), 'spelling')));
    $latest = $this->latest($node);
    $approval = $this->store()->approval($nid, Fingerprint::of($latest));
    $this->assertFalse(Store::passed($approval));
    $this->assertSame('"recieve" should be "receive"', $approval['editorial']['problems'][0]['what']);
    $this->assertSame($asked, self::$asked, 'Putting something back costs nothing.');
    $this->assertNotSame('', $runner->undo($nid, $id($this->store()->fixes($nid), 'spelling')));

    // Checking again does not make a change that was put back.
    $runner->request($nid);
    [$latest, $approval] = $this->process($node);
    $this->assertStringContainsString('recieve', $latest->body->value);
    $this->assertFalse(Store::passed($approval));
  }

  /**
   * A mistake that was put back stops the page until someone corrects it.
   */
  public function testPutBackMistakeStays(): void {
    self::$answers = ['help they should' => ['help should', 'grammar']];
    $node = $this->page('<p>Residents who need help they should call.</p>');
    $this->process($node);
    $nid = (int) $node->id();
    $runner = $this->container->get('meck_publish_checks.runner');
    $this->assertSame('', $runner->undo($nid, (string) array_key_first($this->store()->fixes($nid))));

    // Another part of the same text changes, and it is reviewed again; also
    // when AI does not see the mistake this time.
    foreach (['Open <a href="https://a.example/x">click here</a> by October 6th.' => self::$answers, 'Bring an ID.' => []] as $more => $answers) {
      self::$answers = $answers;
      $edit = $this->latest($node);
      $edit->set('body', ['value' => $edit->body->value . "<p>$more</p>", 'format' => 'open'])->save();
      [$latest, $approval] = $this->process($node);
      $this->assertStringContainsString('help they should', $latest->body->value);
      $this->assertFalse($approval['editorial']['pass'], $more);
      $this->assertSame(['"help they should" should be "help should"'], array_column($approval['editorial']['problems'], 'what'));
    }

    $edit = $this->latest($node);
    $edit->set('body', ['value' => str_replace('help they should', 'help should', $edit->body->value), 'format' => 'open'])->save();
    [, $approval] = $this->process($node);
    $this->assertTrue(Store::passed($approval));
  }

  /**
   * Without AI a page waits; an administrator can let it through.
   */
  public function testAiDownAndOverride(): void {
    self::$fails = new GateDeniedException('the AI account has no credits left');
    $node = $this->page('<p>Good text.</p>');
    [$latest, $approval] = $this->process($node);
    $this->assertFalse($approval['editorial']['pass']);
    $this->assertStringContainsString('no credits left', $approval['editorial']['problems'][0]['what']);
    $this->assertTrue($approval['accessibility']['pass']);

    $gate = $this->container->get('meck_publish_checks.gate');
    $gate->override($latest, 'Water main break on Trade Street.');
    $gate->move($latest, 'published', 'Emergency.');
    $this->assertTrue($this->live($node)->isPublished());
    $row = \Drupal::database()->query("SELECT detail FROM {meck_ai_audit} WHERE tool = 'override'")->fetchField();
    $this->assertStringContainsString('Water main break', $row);

    // It counts for that version only.
    $next = $this->live($node);
    $next->set('body', ['value' => '<p>Other text.</p>', 'format' => 'open'])->save();
    $this->assertStringContainsString('Good text', $this->live($node)->body->value);
  }

  public function testOfficialTextIsOnlyChecked(): void {
    self::$answers = ['shall' => ['must', 'plain']];
    $body = '<p>(a) The owner shall apply by October 6th.</p><p>1. One</p><p>2. Two</p><p>The [unclear] board.</p>';
    $node = $this->page($body, 'ready_to_publish', 'ordinance');
    [$latest, $approval] = $this->process($node);
    $this->assertSame($body, $latest->body->value);
    $this->assertSame(0, self::$asked);
    $this->assertCount(1, $approval['editorial']['problems']);
    $this->assertStringContainsString('[unclear]', $approval['editorial']['problems'][0]['what']);
    $this->assertTrue($approval['accessibility']['pass']);
  }

  public function testPolicyPageKeepsItsWords(): void {
    self::$answers = ['shall' => ['must', 'plain']];
    $node = Node::create(['type' => 'page', 'title' => 'Appointment Policy', 'moderation_state' => 'draft', 'body' => ['value' => '<p><strong>1. Attendance</strong></p><p>(a) The report shall be sent by January 31st.</p>', 'format' => 'open']]);
    $node->save();
    $node->set('moderation_state', 'ready_to_publish')->save();
    [$latest] = $this->process($node);
    $this->assertSame('<h2>1. Attendance</h2><p>(a) The report shall be sent by January 31st.</p>', $latest->body->value);
    $this->assertSame(0, self::$asked);
  }

  /**
   * Off in the AI Center, on the command line, and fixes of links only.
   */
  public function testWhereItDoesNotApply(): void {
    $gate = $this->container->get('meck_publish_checks.gate');
    $node = Node::create(['type' => 'page', 'title' => 'A', 'moderation_state' => 'published']);
    $node->meckAiSkipCheck = TRUE;
    $node->save();
    $this->assertTrue($this->live($node)->isPublished());
    $gate->enforce = FALSE;
    $this->assertTrue($this->live($this->page('<p>B</p>', 'published'))->isPublished());
    $gate->enforce = TRUE;
    $this->container->get('meck_ai_core.gate')->setStopAll(TRUE);
    $this->assertFalse($this->live($this->page('<p>C</p>', 'published'))->isPublished(), '"Stop all AI" does not open the gate.');
    $this->container->get('meck_ai_core.gate')->setEnabled('A17', FALSE);
    $this->assertTrue($this->live($this->page('<p>D</p>', 'published'))->isPublished());
  }

}
