<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_quality\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_ai_quality\Monday;
use Drupal\meck_ai_quality\Optimize;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Monthly Optimize tickets: one item per page, no duplicates; justified
 * text removed on save.
 *
 * @group meck_ai_quality
 */
final class OptimizeSyncKernelTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter', 'meck_ai_core', 'meck_ai_quality', 'meck_component_base'];

  /**
   * Monday calls: [item, name].
   */
  public static array $calls = [];

  /**
   * What the fake Optimize reports.
   */
  public static array $dead = [];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('meck_ai_core', ['meck_ai_audit', 'meck_ai_finding']);
    $this->installConfig(['filter', 'node', 'meck_ai_core']);
    $gate = $this->container->get('meck_ai_core.gate');
    $gate->setEnabled('A10', TRUE);
    $gate->setEnabled('A05', TRUE);
    self::$calls = [];
  }

  public function register($container): void {
    parent::register($container);
    $container->register('meck_ai_quality.optimize', FakeOptimize::class)->addArgument(new \Symfony\Component\DependencyInjection\Reference('http_client'));
    $container->register('meck_ai_quality.monday', FakeMonday::class)
      ->addArgument(new \Symfony\Component\DependencyInjection\Reference('http_client'))
      ->addArgument(new \Symfony\Component\DependencyInjection\Reference('meck_ai_core.gate'))
      ->addArgument(new \Symfony\Component\DependencyInjection\Reference('logger.factory'));
  }

  public function testNoDuplicates(): void {
    $sync = fn() => $this->container->get('meck_ai_quality.optimize_sync')->run(TRUE);
    self::$dead = [
      ['id' => 1, 'url' => 'https://old.example.com/a', 'status_code' => 404, 'pages' => ['https://www.mecknc.gov/parks', 'https://www.mecknc.gov/jobs']],
      ['id' => 2, 'url' => 'https://old.example.com/b', 'status_code' => 410, 'pages' => ['https://www.mecknc.gov/parks']],
    ];
    $r = $sync();
    $creates = array_filter(self::$calls, static fn($c) => $c[0] === '');
    $this->assertCount(2, $creates, 'One item per page (parks, jobs), not per link. ' . $r['summary']);
    $this->assertStringContainsString('(2)', array_values($creates)[0][1], 'Parks has both links in one item.');

    // Same report next month: nothing sent.
    self::$calls = [];
    $sync();
    $this->assertSame([], self::$calls);

    // One link fixed on parks, jobs fixed entirely.
    self::$dead = [['id' => 2, 'url' => 'https://old.example.com/b', 'status_code' => 410, 'pages' => ['https://www.mecknc.gov/parks']]];
    self::$calls = [];
    $r = $sync();
    $this->assertCount(2, self::$calls, 'An update on parks and a "no longer reported" note on jobs. ' . $r['summary']);
    foreach (self::$calls as $c) {
      $this->assertNotSame('', $c[0], 'Existing items are updated, none created.');
    }
    $this->assertStringContainsString('1 resolved', $r['summary']);
  }

  public function testJustifyRemovedOnSave(): void {
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'type' => 'text_long'])->save();
    FieldConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'bundle' => 'page', 'label' => 'Body'])->save();
    $node = Node::create(['type' => 'page', 'title' => 'T', 'body' => ['value' => '<p style="text-align:justify;">x</p><p class="text-align-justify">y</p>', 'format' => 'plain_text']]);
    $node->save();
    $this->assertSame('<p>x</p><p>y</p>', Node::load($node->id())->body->value);
  }

}

/**
 * Fake Optimize from OptimizeSyncKernelTest::$dead.
 */
class FakeOptimize extends Optimize {

  public function configured(): bool {
    return TRUE;
  }

  public function setting(string $key, mixed $default = NULL): mixed {
    return $default;
  }

  public function deadLinks(): array {
    return OptimizeSyncKernelTest::$dead;
  }

  public function linkPages(int|string $linkId): array {
    foreach (OptimizeSyncKernelTest::$dead as $l) {
      if ($l['id'] === $linkId) {
        return array_map(static fn($u) => ['url' => $u, 'title' => basename($u)], $l['pages']);
      }
    }
    return [];
  }

  public function accessibilityChecks(): array {
    return [];
  }

}

/**
 * Fake Monday: records calls, hands out item IDs.
 */
class FakeMonday extends Monday {

  private static int $next = 100;

  public function upsert(string $existing, string $name, string $body, array $context = [], string $agent = 'A10'): array {
    OptimizeSyncKernelTest::$calls[] = [$existing, $name, $body];
    return ['ok' => TRUE, 'item' => $existing !== '' ? $existing : (string) self::$next++, 'note' => ''];
  }

}
