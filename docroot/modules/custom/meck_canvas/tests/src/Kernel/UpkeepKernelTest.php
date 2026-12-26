<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Test\AssertMailTrait;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\meck_ai_core\Model;
use Drupal\meck_canvas\ContentHealth;
use Drupal\meck_canvas\Form\MergeForm;
use Drupal\meck_canvas\Form\ReviewForm;
use Drupal\meck_canvas\Upkeep;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A08 on real pages: what is listed, for whom, and when it goes away.
 */
#[Group('meck_canvas')]
#[RunTestsInSeparateProcesses]
class UpkeepKernelTest extends CanvasKernelTestBase {

  use AssertMailTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'field', 'text', 'taxonomy', 'layout_discovery', 'layout_builder', 'meck_lb_hide'];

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
    $this->installSchema('layout_builder', ['inline_block_usage']);
    $this->installConfig(['node', 'filter', 'media', 'user', 'system']);
    foreach (['meck_page', 'meck_news'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
    }
    FieldStorageConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'type' => 'text_long'])->save();
    foreach (['meck_page', 'meck_news'] as $type) {
      FieldConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'bundle' => $type, 'label' => 'Body'])->save();
    }
    \Drupal::service('module_installer')->install(['redirect', 'ai_translate', 'meck_canvas', 'meck_ai_core', 'meck_ai_quality']);
    $this->createUser();
  }

  public function testUpkeep(): void {
    $edit = ['access content', 'access content overview', 'edit any meck_page content'];
    $ann = $this->createUser($edit, 'Ann', FALSE, ['mail' => 'ann@example.com']);
    $shared = $this->createUser($edit, 'webmaster');
    $words = static fn(string $w, int $from, int $to) => implode(' ', array_map(static fn($i) => $w . $i, range($from, $to)));
    $one = $this->node('Trash pickup', $ann, $words('trash', 1, 200));
    $copy = $this->node('Trash pickup copy', $ann, $words('trash', 1, 200));
    $near = $this->node('Garbage', $ann, $words('trash', 1, 150) . ' ' . $words('new', 1, 50));
    $dated = $this->node('Grants', $ann, 'Apply by Oct. 6, 2020, to get a grant. See <a href="/node/' . $one->id() . '">trash</a>.');
    $owned = $this->node('Shared page', $shared, 'Short.');
    $news = $this->node('Old news', $ann, 'Apply by Oct. 6, 2020.', 'meck_news');
    $all = [$one, $copy, $near, $dated, $owned, $news];

    // Off: nothing checked, nothing added to the lists.
    array_map(Upkeep::check(...), $all);
    $this->assertSame([], \Drupal::keyValue(Upkeep::STORE)->getAll());
    $this->assertSame([], $this->reasons()['Shared page']);

    \Drupal::service('meck_ai_core.gate')->setEnabled('A08', TRUE);
    UpkeepFakeModel::$same = TRUE;
    $this->container->set('meck_ai_core.model', new UpkeepFakeModel(\Drupal::service('meck_ai_core.gate')));
    array_map(Upkeep::check(...), $all);
    $this->assertSame([
      // Made-up words read as very hard.
      'Garbage' => ['similar', 'orphan', 'hard'],
      'Grants' => ['dated', 'orphan'],
      'Old news' => [],
      'Shared page' => ['noowner', 'orphan'],
      'Trash pickup' => ['duplicate', 'similar', 'hard'],
      'Trash pickup copy' => ['duplicate', 'similar', 'orphan', 'hard'],
    ], $this->reasons());

    // The same two texts are asked about once.
    $calls = UpkeepFakeModel::$calls;
    $this->assertSame(2, $calls);
    Upkeep::check($near);
    $this->assertSame($calls, UpkeepFakeModel::$calls);

    // Not the same topic after all: not listed.
    \Drupal::keyValue(Upkeep::PAIRS)->deleteAll();
    UpkeepFakeModel::$same = FALSE;
    Upkeep::check($near);
    $this->assertSame(['orphan', 'hard'], $this->reasons()['Garbage']);
    Upkeep::check($one);

    // The Review tab gives the evidence.
    $this->setCurrentUser($ann);
    $form = \Drupal::formBuilder()->getForm(ReviewForm::class, $dated);
    $this->assertStringContainsString('Apply by Oct. 6, 2020', (string) \Drupal::service('renderer')->renderInIsolation($form['why']));

    // Merge: unpublishing the copy clears the pair, then a redirect.
    $form = [];
    $state = (new FormState())->set('nids', [(int) $one->id(), (int) $copy->id()]);
    $merge = MergeForm::create($this->container);
    $merge->submitForm($form, $state);
    $this->assertSame([], \Drupal::entityTypeManager()->getStorage('redirect')->loadMultiple(), 'Nothing while both are published.');
    $copy->setUnpublished()->save();
    $this->assertSame(['hard'], $this->reasons()['Trash pickup']);
    \Drupal::entityTypeManager()->getStorage('node')->resetCache();
    $merge->submitForm($form, $state);
    $merge->submitForm($form, $state);
    $redirects = \Drupal::entityTypeManager()->getStorage('redirect')->loadMultiple();
    $this->assertCount(1, $redirects);
    $this->assertSame('internal:/node/' . $one->id(), reset($redirects)->get('redirect_redirect')->uri);

    // Fixing the date takes the page off for that reason.
    $dated->set('body', ['value' => 'Apply any time.', 'format' => 'plain_text'])->save();
    Upkeep::check($dated);
    $this->assertSame(['orphan'], $this->reasons()['Grants']);

    // Monthly emails: off by default, then one for Ann and one summary.
    $this->assertFalse(Upkeep::monthlyDue(\Drupal::time()->getRequestTime()));
    \Drupal::state()->set(Upkeep::MONTHLY, TRUE);
    \Drupal::state()->set(ContentHealth::TEAM, 'team@example.com');
    $this->assertFalse(Upkeep::monthlyDue(strtotime('2027-01-01 12:00 America/New_York')), "New Year's Day is a holiday.");
    $this->assertFalse(Upkeep::monthlyDue(strtotime('2027-01-03 12:00 America/New_York')), 'Sunday.');
    $this->assertTrue(Upkeep::monthlyDue(strtotime('2027-01-04 12:00 America/New_York')));
    $this->assertSame(2, Upkeep::monthly());
    $mails = $this->getMails(['id' => 'meck_canvas_upkeep']);
    $this->assertSame(['ann@example.com', 'team@example.com'], array_column($mails, 'to'));
    $this->assertStringContainsString('Grants', $mails[0]['body']);
    $this->assertStringNotContainsString('Shared page', $mails[0]['body']);
    $this->assertStringContainsString('Shared page', $mails[1]['body']);

    $dated->delete();
    $this->assertArrayNotHasKey((string) $dated->id(), \Drupal::keyValue(Upkeep::STORE)->getAll());
  }

  /**
   * Reasons by title, A to Z.
   */
  private function reasons(): array {
    $out = array_column(ContentHealth::pages(NULL, FALSE), 'reasons', 'title');
    ksort($out);
    return $out;
  }

  private function node(string $title, $owner, string $body, string $type = 'meck_page'): NodeInterface {
    $node = Node::create(['type' => $type, 'title' => $title, 'uid' => $owner->id(), 'status' => 1, 'body' => ['value' => "<p>$body</p>", 'format' => 'plain_text']]);
    $node->save();
    return $node;
  }

}

/**
 * Answers the comparison without a model.
 */
class UpkeepFakeModel extends Model {

  public static bool $same = TRUE;
  public static int $calls = 0;

  public function json(string $agent, string $system, string $user, array $context = [], array $schema = []): array {
    self::$calls++;
    return ['same_topic' => self::$same, 'difference' => 'One adds a section.'];
  }

}
