<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_layouts\Unit;

use Drupal\meck_layouts\SectionSettings;
use PHPUnit\Framework\TestCase;

/**
 * Normalizing, classes and inline style of Meck section settings.
 *
 * @group meck_layouts
 * @coversDefaultClass \Drupal\meck_layouts\SectionSettings
 */
final class SectionSettingsTest extends TestCase {

  /**
   * The six kinds, with their regions (same machine names as Datum).
   */
  public function testKindsAndRegions(): void {
    $this->assertSame(['full_width', 'one_column', 'two_column', 'three_column', 'four_column', 'card_container'], array_keys(SectionSettings::KINDS));
    $this->assertSame(['column_one'], SectionSettings::regions('full_width'));
    $this->assertSame(['column_one', 'column_two', 'column_three', 'column_four'], SectionSettings::regions('four_column'));
    $this->assertSame(['row_one', 'row_two', 'row_three'], SectionSettings::regions('card_container'));
  }

  /**
   * Unknown or missing values fall back to the defaults.
   */
  public function testNormalizeDefaults(): void {
    $s = SectionSettings::normalize('two_column', ['spacing_outer' => 'huge', 'columns' => '10/90', 'gap' => 'x', 'bg_color' => 'not a ref']);
    $this->assertSame('md', $s['spacing_outer']);
    $this->assertSame('remove', $s['spacing_inner']);
    $this->assertSame('50/50', $s['columns']);
    // A saved None stays None.
    $this->assertSame('remove', SectionSettings::normalize('two_column', ['spacing_outer' => 'remove'])['spacing_outer']);
    $this->assertSame('md', $s['gap']);
    $this->assertSame('', $s['bg_color']);
    $this->assertArrayNotHasKey('cards_per_row', $s);
    $c = SectionSettings::normalize('card_container', []);
    $this->assertSame('center', $c['header_align']);
    $this->assertSame('12', $c['width']);
    $this->assertSame('3', $c['cards_per_row']);
    $this->assertArrayNotHasKey('columns', $c);
    // Datum's values are accepted as they are (migration later maps 1:1).
    $d = SectionSettings::normalize('three_column', ['spacing_outer' => 'xl', 'spacing_inner' => 'xs', 'columns' => '25/50/25', 'gap' => 'lg']);
    $this->assertSame(['xl', 'xs', '25/50/25', 'lg'], [$d['spacing_outer'], $d['spacing_inner'], $d['columns'], $d['gap']]);
  }

  /**
   * Classes: kind, spacing, columns and gap, all theme independent.
   */
  public function testClasses(): void {
    $classes = SectionSettings::classes('two_column', SectionSettings::normalize('two_column', ['columns' => '33/67', 'spacing_outer' => 'md']));
    $this->assertContains('meck-section', $classes);
    $this->assertContains('meck-section--two-column', $classes);
    $this->assertContains('meck-section--outer-md', $classes);
    $this->assertContains('meck-section--inner-remove', $classes);
    $this->assertContains('meck-section--cols-33-67', $classes);
    $this->assertContains('meck-section--gap-md', $classes);
    $this->assertContains('meck-section--contained', $classes);
    $full = SectionSettings::classes('full_width', SectionSettings::normalize('full_width', []));
    $this->assertNotContains('meck-section--contained', $full);
    $card = SectionSettings::classes('card_container', SectionSettings::normalize('card_container', ['header_align' => 'left', 'width' => '8', 'cards_per_row' => '4']));
    $this->assertContains('meck-section--header-left', $card);
    $this->assertContains('meck-section--width-8', $card);
    $this->assertContains('meck-section--cards-4', $card);
  }

  /**
   * Readable text on a background: white or County black, else none.
   */
  /**
   * 2.0.42: white and light grey are light neutrals; colors are not.
   */
  public function testLightNeutral(): void {
    $this->assertTrue(SectionSettings::lightNeutral('#f5f5f6'));
    $this->assertTrue(SectionSettings::lightNeutral('#FFF'));
    $this->assertFalse(SectionSettings::lightNeutral('#e6ecf6'));
    $this->assertFalse(SectionSettings::lightNeutral('#fde8a8'));
    $this->assertFalse(SectionSettings::lightNeutral('#333333'));
    $this->assertFalse(SectionSettings::lightNeutral('not-a-color'));
  }

  public function testTextOn(): void {
    $this->assertSame('#ffffff', SectionSettings::textOn('#211746'));
    $this->assertSame('#333333', SectionSettings::textOn('#f5f5fa'));
    // Mid grey: neither white (2.6:1) nor #333 (3.4:1) reaches 4.5:1.
    // 2.0.53: black where County black is too light (Light Orange, 6.1:1).
    $this->assertSame('#000000', SectionSettings::textOn('#df663d'));
    $this->assertSame('#000000', SectionSettings::textOn('#808080'));
  }

  /**
   * The inline style is empty without a background.
   */
  public function testStyleEmptyWithoutBackground(): void {
    $this->assertSame('', SectionSettings::style(SectionSettings::normalize('one_column', [])));
  }

  /**
   * Two and three columns offer their widths; a saved split stays (2.0.41).
   */
  public function testTwoColumnChoices(): void {
    $this->assertSame(['50/50', '67/33', '75/25'], array_keys(SectionSettings::columnOptions('two_column', '50/50')));
    $this->assertSame(['50/50', '67/33', '75/25', '33/67'], array_keys(SectionSettings::columnOptions('two_column', '33/67')));
    $this->assertSame('50/50', SectionSettings::defaults('two_column')['columns']);
    $this->assertSame('33/67', SectionSettings::normalize('two_column', ['columns' => '33/67'])['columns'], 'A saved split still renders.');
    $this->assertSame('67fr 33fr', SectionSettings::gridTemplate('67/33'));
    $this->assertSame('75fr 25fr', SectionSettings::gridTemplate('75/25'));
    $this->assertSame([], SectionSettings::columnOptions('one_column', ''));
    $this->assertSame(['33/33/33', '25/50/25', '20/60/20'], array_keys(SectionSettings::columnOptions('three_column', '33/33/33')));
    $this->assertSame(['33/33/33', '25/50/25', '20/60/20', '50/25/25'], array_keys(SectionSettings::columnOptions('three_column', '50/25/25')));
    $this->assertSame('20fr 60fr 20fr', SectionSettings::gridTemplate('20/60/20'));
  }

}
