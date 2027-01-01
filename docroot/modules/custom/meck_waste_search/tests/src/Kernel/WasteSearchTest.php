<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_waste_search\Kernel;

use Drupal\Component\Utility\Html;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_waste_search\Plugin\Block\WasteSearchBlock;
use Drupal\meck_waste_search\WasteList;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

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
    $items = $this->container->get('meck_waste_search.list')->items();
    $this->assertGreaterThan(130, count($items));
    $names = array_map(static fn(array $item): string => mb_strtolower($item['name']), $items);
    $this->assertSame($names, array_unique($names));
    foreach ($items as $item) {
      $this->assertTrue($item['ways'] !== [] || !empty($item['note']), $item['name']);
      $this->assertSame([], array_diff($item['ways'], array_keys($ways)), $item['name']);
      $this->assertStringNotContainsString('<', $item['name'] . ($item['note'] ?? '') . implode(' ', $item['words']), $item['name']);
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

  /**
   * An item can be added, changed, deleted and brought back.
   */
  public function testChanges(): void {
    $list = $this->container->get('meck_waste_search.list');
    $count = count($list->items());
    $this->assertFalse($list->canUndo());

    $list->save(['name' => 'Car batteries', 'ways' => ['dropoff'], 'words' => ['lead-acid']]);
    $this->assertCount($count + 1, $list->items());
    $id = $list->named('car BATTERIES');
    $this->assertSame('i-car-batteries', $id);
    $this->assertSame(['lead-acid'], $list->items()[$id]['words']);
    // A to Z.
    $names = array_column($list->items(), 'name');
    $this->assertSame('Car wax', $names[array_search('Car batteries', $names, TRUE) + 1]);

    $list->save(['name' => 'Car batteries', 'ways' => [], 'note' => 'Take it back to the store.'], $id);
    $this->assertSame([], $list->items()[$id]['ways']);
    $list->delete($id);
    $this->assertCount($count, $list->items());

    $this->assertSame('deleted', $list->undo()['what']);
    $this->assertSame('Take it back to the store.', $list->items()[$id]['note']);
    $this->assertSame('changed', $list->undo()['what']);
    $this->assertSame('added', $list->undo()['what']);
    $this->assertCount($count, $list->items());
    $this->assertNull($list->undo());
  }

  /**
   * The list is changed on the Solid Waste site (and a sandbox) only.
   */
  public function testHome(): void {
    $sites = [
      'wipeoutwaste.mecknc.gov' => TRUE,
      'recycle-mecklenburgmeostage.prod.acquia-sites.com' => TRUE,
      'health.mecknc.gov' => FALSE,
      'www-mecklenburgmeostage.prod.acquia-sites.com' => FALSE,
      'abc.web.ahdev.cloud' => TRUE,
    ];
    foreach ($sites as $host => $home) {
      $stack = new RequestStack([Request::create("https://$host/")]);
      $list = new WasteList($this->container->get('keyvalue'), $this->container->get('cache_tags.invalidator'), $this->container->get('current_user'), $this->container->get('datetime.time'), $stack);
      $this->assertSame($home, $list->isHome(), $host);
    }
  }

}
