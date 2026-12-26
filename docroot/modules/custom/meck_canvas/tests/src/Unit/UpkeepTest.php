<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Unit;

use Drupal\meck_canvas\Upkeep;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * A08: dates that have passed and text that repeats.
 */
#[Group('meck_canvas')]
final class UpkeepTest extends UnitTestCase {

  #[DataProvider('sentences')]
  public function testPassedDates(string $text, int $expected): void {
    $this->assertCount($expected, Upkeep::passedDates($text, mktime(12, 0, 0, 12, 26, 2026)), $text);
  }

  public static function sentences(): array {
    return [
      'deadline passed' => ['Apply by Oct. 6, 2025, to get a grant.', 1],
      'numbers' => ['The deadline is 10/6/2025.', 1],
      'long month' => ['Registration opens October 6, 2025, at 9 a.m.', 1],
      'still ahead' => ['Apply by Jan. 15, 2027, to get a grant.', 0],
      'today' => ['The deadline is Dec. 26, 2026.', 0],
      'range still open' => ['The exhibit will run from Oct. 6, 2025, through March 1, 2027.', 0],
      'history' => ['The program began Jan. 5, 2019, and will serve every town.', 0],
      'adopted' => ['Commissioners adopted the plan June 3, 2025, and it will guide growth.', 0],
      'no year' => ['Apply by Oct. 6.', 0],
      'plain record' => ['Meeting minutes, Oct. 6, 2025.', 0],
      'fiscal year over' => ['The proposed budget for fiscal year 2025 will raise pay.', 1],
      'fiscal year open' => ['The proposed budget for fiscal year 2027 will raise pay.', 0],
      'two sentences' => ['The office moved. Join us Oct. 6, 2025. Applications are due Nov. 3, 2025.', 2],
      'bad date' => ['Apply by Feb. 31, 2025.', 0],
    ];
  }

  public function testSimilarity(): void {
    $words = array_map(static fn($i) => "word$i", range(1, 200));
    $a = Upkeep::shingles(implode(' ', $words));
    $this->assertSame(1.0, Upkeep::similarity($a, $a));
    // The last quarter rewritten: similar, not a duplicate.
    $b = Upkeep::shingles(implode(' ', [...array_slice($words, 0, 150), ...array_map(static fn($i) => "other$i", range(1, 50))]));
    $this->assertGreaterThan(Upkeep::SIMILAR, Upkeep::similarity($a, $b));
    $this->assertLessThan(Upkeep::DUPLICATE, Upkeep::similarity($a, $b));
    $this->assertSame([], Upkeep::shingles('Too short to compare.'));
  }

}
