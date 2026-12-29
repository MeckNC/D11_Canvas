<?php

declare(strict_types=1);

namespace Drupal\Tests\league_schedule\Unit;

use Drupal\league_schedule\Season;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The season name and the days off follow the first day of games.
 *
 * @group league_schedule
 */
#[Group('league_schedule')]
class SeasonTest extends UnitTestCase {

  /**
   * Same season a year later, or another season.
   */
  public function testLabel(): void {
    $this->assertSame('Fall 2027', Season::label('Fall 2026', '2026-09-08', '2027-09-07'));
    $this->assertSame('Winter 2027-28', Season::label('Winter 2026-27', '2026-11-30', '2027-11-29'));
    $this->assertSame('Winter 2026-27', Season::label('Fall 2026', '2026-09-08', '2026-12-29'));
    $this->assertSame('Winter 2026-27', Season::label('Fall 2026', '2026-09-08', '2027-01-05'));
    $this->assertSame('Winter 2027-28', Season::label('Fall 2027', '2026-12-29', '2027-12-28'));
    $this->assertSame('Men’s Soccer, Winter 2026-27', Season::name('Men’s Soccer, Fall 2026', 'Fall 2026', 'Winter 2026-27'));
    $this->assertSame('City League, Fall 2027', Season::name('City League', 'Fall 2026', 'Fall 2027'));
  }

  /**
   * A season name with the wrong year is found.
   */
  public function testFits(): void {
    $this->assertFalse(Season::fits('Fall 2027', '2026-12-29'));
    $this->assertTrue(Season::fits('Winter 2026-27', '2026-12-29'));
    $this->assertTrue(Season::fits('Winter 2026-27', '2027-01-05'));
    $this->assertTrue(Season::fits('Winter 2027', '2026-12-29'));
    $this->assertFalse(Season::fits('Winter 2027-28', '2026-12-29'));
    $this->assertTrue(Season::fits('Open league', '2026-12-29'));
  }

  /**
   * Days off land inside the new season, holidays on their weekday.
   */
  public function testSkip(): void {
    $old = [['date' => '2026-11-26', 'reason' => 'Thanksgiving'], ['date' => '2026-12-25', 'reason' => 'Christmas'], ['date' => '2027-01-01', 'reason' => 'New Year'], ['date' => '2027-01-18', 'reason' => 'MLK']];
    $this->assertSame(['2027-11-25', '2027-12-25', '2028-01-01', '2028-01-17'], array_column(Season::skip($old, '2027-11-22', 80), 'date'));
    $this->assertSame(['2027-01-01', '2027-01-18'], array_column(Season::skip($old, '2026-12-29', 80), 'date'));
  }

}
