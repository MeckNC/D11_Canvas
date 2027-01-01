<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_waste_search\Kernel;

use Drupal\Component\Utility\Html;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_waste_search\Plugin\Block\WasteSearchBlock;

/**
 * The CheckMeck Waste Search: every item has an answer on the page.
 *
 * @group meck_waste_search
 */
final class WasteSearchTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'block', 'file', 'image', 'media', 'meck_colors', 'meck_component_base', 'meck_fontawesome', 'meck_waste_search'];

  /**
   * Every item is listed once, with what to do or a note.
   */
  public function testItems(): void {
    $block = WasteSearchBlock::create($this->container, [], 'meck_waste_search', ['provider' => 'meck_waste_search', 'admin_label' => 'Search']);
    $ways = $block->ways();
    $items = WasteSearchBlock::items();
    $this->assertGreaterThan(130, count($items));
    $names = array_map(static fn(array $item): string => mb_strtolower($item['name']), $items);
    $this->assertSame($names, array_unique($names));
    foreach ($items as $item) {
      $this->assertTrue($item['ways'] !== [] || !empty($item['note']), $item['name']);
      $this->assertSame([], array_diff($item['ways'], array_keys($ways)), $item['name']);
      $this->assertStringNotContainsString('<', $item['name'] . ($item['note'] ?? '') . ($item['words'] ?? ''), $item['name']);
    }

    $build = $block->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $page = new \DOMXPath(Html::load($html));
    $this->assertSame(count($items), $page->query('//details//li[contains(@class, "meck-waste-search__item")]')->length);
    // The form needs JavaScript; the list does not.
    $this->assertSame(1, $page->query('//form[@hidden]')->length);
    $row = $page->query('//li[contains(@class, "__item")][p="Paint (latex)"]')->item(0);
    $this->assertStringContainsString('Take it to a full-service drop-off center.', $row->textContent);
  }

}
