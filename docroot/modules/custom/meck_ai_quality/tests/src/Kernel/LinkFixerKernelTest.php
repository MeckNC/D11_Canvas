<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_quality\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Component\EventDispatcher\Event;
use Drupal\meck_ai_quality\LinkFixer;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;

/**
 * A10 fixes go into a draft; the published page stays; gate is enforced.
 *
 * @group meck_ai_quality
 */
final class LinkFixerKernelTest extends KernelTestBase {

  use \Drupal\Tests\user\Traits\UserCreationTrait;

  use ContentModerationTestTrait;

  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter', 'path_alias', 'workflows', 'content_moderation', 'meck_ai_core', 'meck_ai_quality'];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('content_moderation_state');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('meck_ai_core', ['meck_ai_audit', 'meck_ai_finding']);
    $this->installConfig(['filter', 'node', 'content_moderation', 'meck_ai_core']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'type' => 'text_long'])->save();
    FieldConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'bundle' => 'page', 'label' => 'Body'])->save();
    $workflow = $this->createEditorialWorkflow();
    $workflow->getTypePlugin()->addEntityTypeAndBundle('node', 'page');
    $workflow->save();
  }

  public function testFixGoesToDraft(): void {
    $node = Node::create([
      'type' => 'page', 'title' => 'Parks', 'moderation_state' => 'published',
      'body' => ['value' => '<p><a href="https://old.mecknc.gov/parks">Parks</a></p>', 'format' => 'plain_text'],
    ]);
    $node->save();
    $fixer = $this->container->get('meck_ai_quality.fixer');

    // Off by default: refused, nothing changed.
    $r = $fixer->fix($node, ['https://old.mecknc.gov/parks' => 'https://www.mecknc.gov/parks']);
    $this->assertFalse($r['applied']);
    $this->assertStringContainsString('A10 is turned off', $r['note']);

    $this->container->get('meck_ai_core.gate')->setEnabled('A10', TRUE);
    $r = $fixer->fix(Node::load($node->id()), ['https://old.mecknc.gov/parks' => 'https://www.mecknc.gov/parks']);
    $this->assertTrue($r['applied'], $r['note']);
    $this->assertSame(['body'], $r['fields']);

    // The published (default) revision is unchanged; the latest is a draft.
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $published = $storage->loadUnchanged($node->id());
    $this->assertStringContainsString('old.mecknc.gov', $published->body->value);
    $latest = $storage->loadRevision($storage->getLatestRevisionId($node->id()));
    $this->assertSame('draft', $latest->moderation_state->value);
    $this->assertStringContainsString('https://www.mecknc.gov/parks', $latest->body->value);
    $this->assertStringContainsString('A10 link fix', $latest->getRevisionLogMessage());

    // A second fix is not stacked on the open draft.
    $r = $fixer->fix($published, ['https://www.mecknc.gov/x' => 'https://www.mecknc.gov/y']);
    $this->assertFalse($r['applied']);
    $this->assertStringContainsString('unpublished draft', $r['note']);
  }

  /**
   * A person publishes many fixes at once. A draft on top stays a draft.
   */
  public function testFixAndPublish(): void {
    $old = 'https://mecknc.widen.net/s/abc/guide';
    $new = 'https://mecknc.widen.net/content/xyz/original/Guide.pdf';
    $body = static fn(string $text) => ['value' => "<p>$text <a href=\"https://mecknc.widen.net/s/abc/guide\">Guide</a></p>", 'format' => 'plain_text'];
    $node = Node::create(['type' => 'page', 'title' => 'Parks', 'moderation_state' => 'published', 'body' => $body('Live.')]);
    $node->save();
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $draft = $storage->createRevision($node, FALSE);
    $draft->set('body', $body('New text.'))->set('moderation_state', 'draft')->save();
    $fixer = $this->container->get('meck_ai_quality.fixer');

    // The first user may do everything.
    $this->createUser();
    $editor = $this->createUser(['access content', 'edit any page content', 'use editorial transition create_new_draft']);
    $r = $fixer->fixAndPublish($node, [$old => $new], $editor);
    $this->assertSame([FALSE, 'Not changed: you may not publish this page.'], [$r['applied'], $r['note']]);

    $seen = 0;
    \Drupal::service('event_dispatcher')->addListener('content_moderation.state_changed', function () use (&$seen): void {
      $seen++;
    });
    $publisher = $this->createUser(['access content', 'edit any page content', 'use editorial transition publish']);
    $r = $fixer->fixAndPublish($node, [$old => $new], $publisher);
    $this->assertSame([TRUE, 1, TRUE], [$r['applied'], $r['count'], $r['draft']], $r['note']);
    $live = $storage->loadUnchanged($node->id());
    $this->assertSame(['published', TRUE, (int) $publisher->id()], [$live->moderation_state->value, $live->isPublished(), (int) $live->getRevisionUserId()]);
    $this->assertStringContainsString('Live. <a href="' . $new, $live->body->value);
    $latest = $storage->loadRevision($storage->getLatestRevisionId($node->id()));
    $this->assertSame(['draft', FALSE], [$latest->moderation_state->value, $latest->isDefaultRevision()]);
    $this->assertStringContainsString('New text. <a href="' . $new, $latest->body->value);

    // No email about a draft that was there already.
    $this->assertFalse(LinkFixer::$quiet);
    $dispatcher = \Drupal::service('event_dispatcher');
    LinkFixer::$quiet = TRUE;
    $dispatcher->dispatch(new Event(), 'content_moderation.state_changed');
    $this->assertSame(0, $seen);
    LinkFixer::$quiet = FALSE;
    $dispatcher->dispatch(new Event(), 'content_moderation.state_changed');
    $this->assertSame(1, $seen);
  }

  /**
   * A page is read in the theme of the site, also from an admin page.
   */
  public function testSiteTheme(): void {
    \Drupal::service('theme_installer')->install(['stark', 'claro']);
    \Drupal::configFactory()->getEditable('system.theme')->set('default', 'stark')->save();
    $themes = \Drupal::service('theme.initialization');
    \Drupal::theme()->setActiveTheme($themes->getActiveThemeByName('claro'));
    $pages = $this->container->get('meck_ai_quality.pages');
    $method = new \ReflectionMethod($pages, 'inSiteTheme');
    $this->assertSame('stark', $method->invoke($pages, static fn() => \Drupal::theme()->getActiveTheme()->getName()));
    $this->assertSame('claro', \Drupal::theme()->getActiveTheme()->getName());
  }

  /**
   * An inner page read is as secure as the visitor's own request, or the
   * site's HTTPS rule answers with a redirect in place of the page.
   */
  public function testInnerRequestIsSecureWhenTheVisitorIs(): void {
    $stack = \Drupal::requestStack();
    $visitor = \Symfony\Component\HttpFoundation\Request::create('http://site.example/batch', 'POST', [], [], [], ['HTTP_X_FORWARDED_PROTO' => 'https', 'REMOTE_ADDR' => '10.1.2.3']);
    $stack->push($visitor);
    $request = \Drupal\meck_ai_quality\PageFetcher::request('/some-page?a=1');
    $stack->pop();
    $this->assertSame('https', $request->server->get('HTTP_X_FORWARDED_PROTO'));
    $this->assertSame('site.example', $request->getHost());
    $this->assertSame('/some-page', $request->getPathInfo());
    $this->assertSame('1', $request->query->get('a'));
    $this->assertSame('10.1.2.3', $request->server->get('REMOTE_ADDR'));
    $this->assertSame('GET', $request->getMethod());
    $stack->push(\Symfony\Component\HttpFoundation\Request::create('http://site.example/x'));
    $plain = \Drupal\meck_ai_quality\PageFetcher::request('/some-page');
    $stack->pop();
    $this->assertNull($plain->server->get('HTTP_X_FORWARDED_PROTO'));
  }

}
