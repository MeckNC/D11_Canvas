<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_quality\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_ai_quality\Optimize;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Monthly Optimize findings: one per page, no duplicates; files; justified
 * text removed on save.
 *
 * @group meck_ai_quality
 */
final class OptimizeSyncKernelTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter', 'path_alias', 'meck_ai_core', 'meck_ai_quality', 'meck_component_base'];

  /**
   * What the fake Optimize reports.
   */
  public static array $dead = [];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installSchema('meck_ai_core', ['meck_ai_audit', 'meck_ai_finding']);
    $this->installConfig(['filter', 'node', 'meck_ai_core']);
    $gate = $this->container->get('meck_ai_core.gate');
    $gate->setEnabled('A10', TRUE);
    $gate->setEnabled('A05', TRUE);
  }

  public function register($container): void {
    parent::register($container);
    $container->register('meck_ai_quality.optimize', FakeOptimize::class)->addArgument(new \Symfony\Component\DependencyInjection\Reference('http_client'));
  }

  public function testFindings(): void {
    $sync = fn(bool $save = TRUE) => $this->container->get('meck_ai_quality.optimize_sync')->run($save);
    $rows = fn() => \Drupal::database()->select('meck_ai_finding', 'f')->fields('f', ['page_url', 'status'])->orderBy('page_url')->execute()->fetchAllKeyed();
    self::$dead = [
      ['id' => 1, 'url' => 'https://old.example.com/a', 'status_code' => 404, 'pages' => ['https://www.mecknc.gov/parks', 'https://www.mecknc.gov/jobs']],
      ['id' => 2, 'url' => 'https://old.example.com/b', 'status_code' => 410, 'pages' => ['https://www.mecknc.gov/parks']],
    ];
    $sync(FALSE);
    $this->assertSame([], $rows(), 'Report only saves nothing.');
    $this->assertStringContainsString('2 new', $sync()['summary'], 'One finding per page, not per link.');
    $this->assertStringContainsString('2 unchanged', $sync()['summary']);
    $this->assertSame(['/jobs' => 'open', '/parks' => 'open'], $rows());

    // One link fixed on parks, jobs fixed entirely.
    self::$dead = [['id' => 2, 'url' => 'https://old.example.com/b', 'status_code' => 410, 'pages' => ['https://www.mecknc.gov/parks']]];
    $summary = $sync()['summary'];
    $this->assertStringContainsString('1 changed', $summary);
    $this->assertStringContainsString('1 resolved', $summary);
    $this->assertSame(['/jobs' => 'resolved', '/parks' => 'open'], $rows());
  }

  /**
   * PDFs and photos have no Drupal route but are not broken links.
   */
  public function testFilesAreNotBroken(): void {
    $links = $this->container->get('meck_ai_quality.links');
    $page = 'http://localhost/parks';
    $this->assertSame('ok', $links->check('/core/misc/druplicon.png', $page)['status']);
    $this->assertSame('ok', $links->check('/core/misc/druplicon.png?itok=1', $page)['status']);
    $this->assertSame('broken', $links->check('/core/misc/no-such-file.pdf', $page)['status']);
    $this->assertSame('broken', $links->check('/core/misc/../../../composer.json', $page)['status']);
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
