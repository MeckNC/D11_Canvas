<?php

declare(strict_types=1);

namespace Drupal\Tests\responsive_table_builder\Unit;

use Drupal\responsive_table_builder\TableChart;
use Drupal\responsive_table_builder\TableData;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The chart drawn from a table's numbers (1.8.0).
 */
#[Group('responsive_table_builder')]
final class TableChartTest extends UnitTestCase {

  private function table(array $rows, string $chart = 'stacked'): array {
    return TableData::normalize(['caption' => 'C', 'header_row' => TRUE, 'chart' => $chart, 'rows' => $rows]);
  }

  public function testChart(): void {
    $rows = [['Pollutant', 'Cars', 'Plants'], ['CO', '97%', '3%'], ['SO2', '$1,000', '3000']];
    $chart = TableChart::build($this->table($rows));
    $this->assertSame(['Cars', 'Plants'], $chart['names']);
    $this->assertSame([97.0, 3.0], array_column($chart['bars'][0]['parts'], 'size'));
    $this->assertSame(['97%', ''], array_column($chart['bars'][0]['parts'], 'text'));
    $this->assertSame('Plants: 3%', $chart['bars'][0]['parts'][1]['title']);
    $this->assertSame([25.0, 75.0], array_column($chart['bars'][1]['parts'], 'size'));
    $this->assertSame('stacked', TableData::normalize(TableData::compact($this->table($rows)))['chart']);
    $this->assertArrayNotHasKey('chart', TableData::compact($this->table($rows, '')));
  }

  public function testNoChart(): void {
    $this->assertNull(TableChart::build($this->table([['A', 'B', 'C'], ['x', '1', '2']], '')));
    $this->assertNull(TableChart::build($this->table([['A', 'B', 'C'], ['x', '1', 'none']])));
    $this->assertNull(TableChart::build($this->table([['A', 'B'], ['x', '1']])));
  }

}
