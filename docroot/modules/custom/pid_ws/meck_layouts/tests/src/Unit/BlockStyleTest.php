<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_layouts\Unit;

use Drupal\meck_layouts\ApText;
use Drupal\meck_layouts\BlockStyle;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Block padding and background classes and style (feature 8).
 */
#[Group('meck_layouts')]
final class BlockStyleTest extends TestCase {

  public function testDefaultsPrintNothing(): void {
    self::assertSame(BlockStyle::DEFAULTS, BlockStyle::normalize(NULL));
    self::assertSame(BlockStyle::DEFAULTS, BlockStyle::normalize(['spacing_outer' => 'huge', 'bg_color' => '<script>']));
    self::assertTrue(BlockStyle::isDefault([]));
    self::assertSame([], BlockStyle::classes(BlockStyle::DEFAULTS));
    self::assertSame('', BlockStyle::style(BlockStyle::DEFAULTS, NULL, NULL));
  }

  public function testClassesAndReadableText(): void {
    $s = BlockStyle::normalize(['bg_color' => 'county_2027/amber:light-5', 'spacing_outer' => 'sm', 'spacing_inner' => 'md']);
    self::assertSame(['meck-block', 'meck-block--outer-sm', 'meck-block--inner-md', 'meck-block--has-bg'], BlockStyle::classes($s));
    // Amber, light 5 (#F5D59D) takes County black text; Teal, dark 3 white.
    self::assertSame('--meck-block-bg: var(--x, #f5d59d); --meck-block-text: #333333', BlockStyle::style($s, 'var(--x, #f5d59d)', '#f5d59d'));
    self::assertStringEndsWith('#ffffff', BlockStyle::style($s, 'var(--x)', '#23535f'));
    // 2.0.53: where County black is too light, black (as the MeckNC Colors
    // pairings do).
    self::assertSame('--meck-block-bg: var(--x); --meck-block-text: #000000', BlockStyle::style($s, 'var(--x)', '#808080'));
  }

  public function testApText(): void {
    self::assertSame('seven blocks', ApText::count(7, 'block', 'blocks'));
    self::assertSame('one section', ApText::count(1, 'section', 'sections'));
    self::assertSame('12 blocks', ApText::count(12, 'block', 'blocks'));
    self::assertSame('Two sections', ApText::ucfirst(ApText::count(2, 'section', 'sections')));
    self::assertSame('Nov. 22, 2026, 9:58 a.m.', ApText::date(strtotime('2026-11-22T09:58:00-05:00'), 'America/New_York'));
  }

}
