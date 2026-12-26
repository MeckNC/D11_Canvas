<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Form\FormState;
use Drupal\Core\Test\AssertMailTrait;
use Drupal\meck_canvas\ContentHealth;
use Drupal\meck_canvas\Controller\ContentReviewController;
use Drupal\meck_canvas\Form\ReviewForm;
use Drupal\meck_canvas\Plugin\views\field\PageStatus;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Content review and "My content to review" (0.36.0).
 */
#[Group('meck_canvas')]
#[RunTestsInSeparateProcesses]
class ContentReviewTest extends CanvasKernelTestBase {

  use AssertMailTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'field', 'taxonomy', 'layout_discovery', 'layout_builder', 'meck_lb_hide', 'views'];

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
    $this->installConfig(['node', 'filter', 'media', 'user', 'system']);
    NodeType::create(['type' => 'meck_page', 'name' => 'Meck Page'])->save();
    \Drupal::service('module_installer')->install(['meck_canvas', 'meck_ai_core', 'meck_ai_quality']);
    // User 1.
    $this->createUser();
  }

  public function testLists(): void {
    $edit = ['access content', 'access content overview', 'edit any meck_page content'];
    $ann = $this->createUser($edit, 'Ann');
    $bob = $this->createUser($edit, 'Bob');
    $overdue = $this->node('Overdue page', $ann->id(), 400);
    $this->node('Old page', $ann->id(), 900);
    $broken = $this->node('Broken page', $ann->id(), 10);
    $this->node('Fresh page', $ann->id(), 5);
    $this->node('Soon page', $ann->id(), 350);
    $this->node('Bob page', $bob->id(), 400);
    $this->node('Draft page', $ann->id(), 400, 0);
    // A page handed to Bob is on Bob's list, not its author's.
    $handed = $this->node('Handed page', $ann->id(), 400);
    ContentHealth::saveReview($handed, ['owner' => (int) $bob->id()]);
    \Drupal::keyValue(ContentHealth::CHECKS)->set((string) $broken->id(), ['broken' => [['url' => '/gone', 'kind' => 'link', 'code' => 404]], 'time' => \Drupal::time()->getRequestTime() - 90000]);

    $this->setCurrentUser($ann);
    $this->assertSame([
      'Old page' => ['overdue', 'stale'],
      'Overdue page' => ['overdue'],
      'Broken page' => ['broken'],
      'Soon page' => ['soon'],
      'Fresh page' => [],
    ], array_column(ContentHealth::pages((int) $ann->id()), 'reasons', 'title'));

    $html = $this->html(ContentReviewController::mine((int) $ann->id()));
    $this->assertStringContainsString('My content to review', $html);
    $this->assertStringContainsString('1 broken link or photo', $html);
    $this->assertStringContainsString('/node/' . $overdue->id() . '/review', $html);
    foreach (['Fresh page', 'Bob page', 'Handed page', 'Draft page'] as $title) {
      $this->assertStringNotContainsString($title, $html);
    }

    // On Ann's own account page and dashboard only.
    foreach (['full' => $ann, 'moderation_dashboard' => $ann] as $mode => $account) {
      $this->assertStringContainsString('My content to review', $this->html(\Drupal::entityTypeManager()->getViewBuilder('user')->view($account, $mode)));
    }
    $this->assertStringNotContainsString('My content to review', $this->html(\Drupal::entityTypeManager()->getViewBuilder('user')->view($bob, 'full')));

    // Content review: what needs attention by default, then the filters.
    $page = fn(array $query) => $this->html((new ContentReviewController())->page($this->request($query)));
    $html = $page([]);
    foreach (['Old page' => TRUE, 'Broken page' => TRUE, 'Bob page' => TRUE, 'Handed page' => TRUE, 'Soon page' => FALSE, 'Fresh page' => FALSE] as $title => $listed) {
      $this->assertSame($listed, str_contains($html, $title), $title);
    }
    $html = $page(['owner' => $bob->id()]);
    $this->assertStringContainsString('Handed page', $html);
    $this->assertStringNotContainsString('Old page', $html);
    $html = $page(['problem' => 'broken']);
    $this->assertStringContainsString('Broken page', $html);
    $this->assertStringNotContainsString('Overdue page', $html);
    $this->assertStringContainsString('Fresh page', $page(['problem' => 'all', 'sort' => 'grade']));

    // Mark reviewed takes a page off; Save alone does not count as a review.
    foreach (['save' => 0, 'reviewed' => \Drupal::time()->getRequestTime()] as $button => $expected) {
      $state = (new FormState())->set('nid', $overdue->id())->setValues(['owner' => $ann->id(), 'interval' => 12, 'emails' => '', 'due' => '2020-01-01']);
      $state->setTriggeringElement(['#name' => $button]);
      $form = [];
      ReviewForm::create($this->container)->submitForm($form, $state);
      $this->assertSame($expected, ContentHealth::review($overdue)['reviewed']);
    }
    $this->assertStringNotContainsString('Overdue page', $this->html(ContentReviewController::mine((int) $ann->id())));

    // Someone who owns nothing sees no panel.
    $this->assertSame([], ContentReviewController::mine((int) $this->createUser($edit, 'Cal')->id()));
  }

  /**
   * The Page status column on the Content page.
   */
  public function testStatusColumn(): void {
    $path = \Drupal::service('extension.list.module')->getPath('node') . '/config/optional/views.view.content.yml';
    if (!View::load('content')) {
      View::create(Yaml::decode(file_get_contents($path)))->save();
    }
    $this->assertStringContainsString('Added', PageStatus::addColumn());
    $this->assertStringContainsString('already', PageStatus::addColumn());
    $fields = array_keys(View::load('content')->getDisplay('default')['display_options']['fields']);
    $this->assertSame(array_search('status', $fields, TRUE) + 1, array_search('meck_page_status', $fields, TRUE));

    $ann = $this->createUser(['access content', 'access content overview', 'edit any meck_page content'], 'Ann');
    $overdue = $this->node('Overdue page', $ann->id(), 400);
    $this->node('Fresh page', $ann->id(), 5);
    $this->node('Draft page', $ann->id(), 400, 0);
    $this->setCurrentUser($ann);
    $view = Views::getView('content');
    $view->setDisplay('page_1');
    $view->execute();
    $view->render();
    $cells = [];
    foreach ($view->result as $i => $row) {
      $cells[$row->_entity->label()] = (string) $view->style_plugin->getField($i, 'meck_page_status');
    }
    $this->assertStringContainsString('Good', $cells['Fresh page']);
    $this->assertStringContainsString('meck-status-dot--urgent', $cells['Overdue page']);
    $this->assertStringContainsString('/node/' . $overdue->id() . '/review', $cells['Overdue page']);
    $this->assertStringContainsString('Review overdue since', $cells['Overdue page']);
    if (isset($cells['Draft page'])) {
      $this->assertStringNotContainsString('meck-status-dot', $cells['Draft page']);
    }
  }

  public function testRechecks(): void {
    $ann = $this->createUser(['access content'], 'Ann', FALSE, ['mail' => 'ann@example.com']);
    $fixed = $this->node('Fixed page', $ann->id(), 10);
    $this->node('Never checked', $ann->id(), 10);
    $recent = $this->node('Checked today', $ann->id(), 10);
    $now = \Drupal::time()->getRequestTime();
    $checks = \Drupal::keyValue(ContentHealth::CHECKS);
    $checks->set((string) $fixed->id(), ['broken' => [['url' => '/x', 'kind' => 'link', 'code' => 404]], 'time' => $now]);
    $checks->set((string) $recent->id(), ['broken' => [], 'time' => $now]);
    $queue = \Drupal::queue(ContentHealth::QUEUE);
    $queue->deleteQueue();
    $this->assertSame(2, ContentHealth::queueChecks(), 'The broken page and the one never checked.');
    $this->assertSame((int) $fixed->id(), $queue->claimItem()->data['nid'], 'Broken pages first.');

    // The recheck finds nothing broken: off the list, and no email.
    \Drupal::service('plugin.manager.queue_worker')->createInstance(ContentHealth::QUEUE)->processItem(['nid' => $fixed->id(), 'recheck' => TRUE]);
    $this->assertSame([], $checks->get((string) $fixed->id())['broken']);

    // Overdue pages: one email, once.
    $this->node('Overdue page', $ann->id(), 400);
    $this->assertSame(1, ContentHealth::remind());
    $this->assertSame(0, ContentHealth::remind());
    $mails = $this->getMails();
    $this->assertCount(1, $mails);
    $this->assertSame('Time to review: Overdue page', $mails[0]['subject']);
  }

  private function node(string $title, int|string $uid, int $days, int $status = 1): NodeInterface {
    $node = Node::create(['type' => 'meck_page', 'title' => $title, 'uid' => $uid, 'status' => $status, 'changed' => \Drupal::time()->getRequestTime() - $days * 86400]);
    $node->save();
    return $node;
  }

  private function request(array $query): Request {
    $request = Request::create('/admin/content/review', 'GET', $query);
    $request->setSession(\Drupal::request()->getSession());
    return $request;
  }

  private function html(array $build): string {
    return (string) \Drupal::service('renderer')->renderInIsolation($build);
  }

}
