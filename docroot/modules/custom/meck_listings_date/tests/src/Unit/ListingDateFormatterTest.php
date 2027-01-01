<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_listings_date\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\meck_listings_date\ListingDateFormatter;
use Drupal\Tests\UnitTestCase;

/**
 * Covers English AP date and time rules and the site's year rollover.
 *
 * @group meck_listings_date
 */
final class ListingDateFormatterTest extends UnitTestCase {

  /**
   * Covers weekday spelling, all month rules, and dates without ordinals.
   */
  public function testDatesAndCalendarLabels(): void {
    $formatter = $this->formatter('2026-11-21 14:00:00Z');
    $dates = [
      '2026-01-01' => 'Thursday, Jan. 1',
      '2026-02-02' => 'Monday, Feb. 2',
      '2026-03-03' => 'Tuesday, March 3',
      '2026-04-04' => 'Saturday, April 4',
      '2026-05-05' => 'Tuesday, May 5',
      '2026-06-06' => 'Saturday, June 6',
      '2026-07-07' => 'Tuesday, July 7',
      '2026-08-08' => 'Saturday, Aug. 8',
      '2026-09-09' => 'Wednesday, Sept. 9',
      '2026-10-10' => 'Saturday, Oct. 10',
      '2026-11-18' => 'Wednesday, Nov. 18',
      '2026-12-12' => 'Saturday, Dec. 12',
      '2027-01-08' => 'Friday, Jan. 8, 2027',
      '2025-11-18' => 'Tuesday, Nov. 18, 2025',
    ];
    $labels = $formatter->calendarLabels();
    foreach ($dates as $iso => $expected) {
      $date = new \DateTimeImmutable($iso);
      $this->assertSame($expected, $formatter->date($date));
      $year = $date->format('Y');
      $this->assertSame($expected, strtr($labels['datePattern'] . ($year === $labels['year'] ? '' : $labels['yearSuffix']), [
        '{weekday}' => $labels['weekdays'][(int) $date->format('w')],
        '{month}' => $labels['monthsWithDay'][(int) $date->format('n') - 1],
        '{day}' => $date->format('j'),
        '{year}' => $year,
      ]));
    }
    $this->assertSame([
      'January', 'February', 'March', 'April', 'May', 'June', 'July',
      'August', 'September', 'October', 'November', 'December',
    ], $labels['months']);
    $this->assertSame('November 2026', strtr($labels['monthPattern'], [
      '{month}' => $formatter->month(new \DateTimeImmutable('2026-11-01')),
      '{year}' => '2026',
    ]));
  }

  /**
   * Covers both forms of ranges, clock precision and named times.
   */
  public function testTimes(): void {
    $formatter = $this->formatter('2026-11-21 14:00:00Z');
    foreach ([
      ['09:00', NULL, '9 a.m.'],
      ['14:30', NULL, '2:30 p.m.'],
      ['12:00', NULL, 'noon'],
      ['00:00', NULL, 'midnight'],
      ['09:00', '11:00', '9-11 a.m.'],
      ['13:30', '15:00', '1:30-3 p.m.'],
      ['11:00', '14:00', '11 a.m.-2 p.m.'],
      ['11:00', '12:00', '11 a.m.-noon'],
      ['12:00', '13:00', 'noon-1 p.m.'],
      ['00:00', '01:00', 'midnight-1 a.m.'],
      ['09:00', '09:00', '9 a.m.'],
      ['09:00', '08:00', '9 a.m.'],
    ] as [$start, $end, $expected]) {
      $this->assertSame($expected, $formatter->time(
        new \DateTimeImmutable('2026-11-21 ' . $start),
        $end ? new \DateTimeImmutable('2026-11-21 ' . $end) : NULL,
      ));
    }
    $at = static fn(string $t): \DateTimeImmutable => new \DateTimeImmutable($t);
    $this->assertTrue($formatter->isAllDay($at('2026-11-21 00:00'), $at('2026-11-21 23:59')));
    $this->assertTrue($formatter->isAllDay($at('2026-11-21 00:00'), $at('2026-11-22 00:00')));
    $this->assertFalse($formatter->isAllDay($at('2026-11-21 00:00'), $at('2026-11-21 00:00')));
    $this->assertFalse($formatter->isAllDay($at('2026-11-21 09:00'), $at('2026-11-21 23:59')));
    $this->assertSame('11 p.m.-midnight', $formatter->time(new \DateTimeImmutable('2026-11-21 23:00'), new \DateTimeImmutable('2026-11-22 00:00')));
  }

  /**
   * Covers the exact New York year boundary after UTC has rolled over.
   */
  public function testYearBoundary(): void {
    $before = $this->formatter('2027-01-01 04:59:59Z');
    $after = $this->formatter('2027-01-01 05:00:00Z');
    $date = new \DateTimeImmutable('2027-01-08');
    $this->assertSame('Friday, Jan. 8, 2027', $before->date($date));
    $this->assertSame('Friday, Jan. 8', $after->date($date));
    $this->assertSame((new \DateTimeImmutable('2027-01-01 05:00:00Z'))->getTimestamp(), $before->yearBoundary());
    $this->assertSame((new \DateTimeImmutable('2028-01-01 05:00:00Z'))->getTimestamp(), $after->yearBoundary());
  }

  /**
   * Creates a formatter with a fixed Drupal request time.
   */
  private function formatter(string $now): ListingDateFormatter {
    $clock = $this->createMock(TimeInterface::class);
    $clock->method('getRequestTime')->willReturn((new \DateTimeImmutable($now))->getTimestamp());
    return new ListingDateFormatter($clock);
  }

}
