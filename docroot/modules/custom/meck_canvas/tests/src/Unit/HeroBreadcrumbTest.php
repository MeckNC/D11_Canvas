<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Unit;

use Drupal\meck_canvas\HeroBreadcrumb;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The breadcrumb goes inside the banner that opens a page.
 */
#[Group('meck_canvas')]
final class HeroBreadcrumbTest extends UnitTestCase {

  private const NAV = '<nav class="usa-breadcrumb meck-breadcrumb" aria-label="Breadcrumb"><ol><li>PID</li></ol></nav>';
  private const HERO = '<section class="meck-hero"><div class="meck-hero__inner"><!-- canvas-prop-start-x --><h1 class="meck-hero__title">Title</h1></div></section>';

  public function testMovesIntoTheHero(): void {
    $html = (string) HeroBreadcrumb::apply('<header></header>' . self::NAV . '<main><!-- canvas-start-1 -->' . self::HERO . '<h2>Next</h2></main>', []);
    $this->assertSame('<header></header><main><!-- canvas-start-1 --><section class="meck-hero"><div class="meck-hero__inner"><div class="meck-hero__breadcrumb">' . self::NAV . '</div><!-- canvas-prop-start-x --><h1 class="meck-hero__title">Title</h1></div></section><h2>Next</h2></main>', $html);
  }

  public function testDepartmentHero(): void {
    $hero = '<section><div class="meck-hero-search__main">%s<h1>Air Quality</h1></div></section>';
    $nav = str_replace('meck-breadcrumb"', 'meck-breadcrumb meck-hero-search__breadcrumb"', self::NAV);
    foreach (['', "\n" . str_replace('PID', 'Own', $nav)] as $own) {
      $this->assertSame('<main>' . sprintf($hero, $nav) . '</main>', (string) HeroBreadcrumb::apply(self::NAV . '<main>' . sprintf($hero, $own) . '</main>', []));
    }
  }

  public function testOtherPagesAreLeftAlone(): void {
    foreach ([
      // No hero.
      self::NAV . '<main><h1>Title</h1></main>',
      // A title before the hero.
      self::NAV . '<main><h1>Page</h1>' . self::HERO . '</main>',
      // A hero that is not the page's main heading.
      self::NAV . '<main>' . str_replace('h1', 'h2', self::HERO) . '</main>',
      // The breadcrumb is already in the title band.
      '<main><header>' . self::NAV . '</header>' . self::HERO . '</main>',
    ] as $html) {
      $this->assertSame($html, HeroBreadcrumb::apply($html, []));
    }
  }

}
