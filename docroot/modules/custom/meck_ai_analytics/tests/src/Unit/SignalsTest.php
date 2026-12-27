<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_analytics\Unit;

use Drupal\meck_ai_analytics\Brief;
use Drupal\meck_ai_analytics\Google;
use Drupal\meck_ai_analytics\Signals;
use Drupal\meck_ai_analytics\Writer;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The arithmetic and the checks on what AI writes.
 */
#[Group('meck_ai_analytics')]
final class SignalsTest extends UnitTestCase {

  public function testSignals(): void {
    $task = ['label' => 'Reserve a park shelter', 'starts' => ['month' => 1200, 'mobile' => 800, 'desktop' => 400], 'finishes' => ['month' => 310, 'mobile' => 110, 'desktop' => 200]];
    $signs = Signals::of(['users' => 1300, 'bounce' => 0.4, 'tasks' => [$task], 'yes' => 5, 'no' => 26, 'reasons' => ['Hard' => 3, 'Not found' => 20], 'searches' => ['shelter fee' => 130, 'cost' => 40], 'broken' => ['/old' => 9]]);
    $this->assertSame(['task', 'phone', 'feedback', 'search'], array_keys($signs));
    $this->assertSame('Reserve a park shelter: 1,200 people opened this page and 310 (26%) clicked through.', $signs['task']['text']);
    $this->assertSame(890, $signs['task']['people']);
    $this->assertStringContainsString('26 of 31 people who answered said the page did not help. The top reason, picked 20 times: "Not found."', $signs['feedback']['text']);
    $this->assertStringContainsString('"shelter fee", "cost"', $signs['search']['text']);
    // Too few people, or a page that works.
    $this->assertSame([], Signals::of(['users' => 40, 'bounce' => 0.9, 'yes' => 2, 'no' => 7]));
    $this->assertSame([], Signals::of([]));
  }

  public function testWhatAiWrites(): void {
    $facts = '1,200 people opened this page and 310 (26%) clicked through.';
    $this->assertSame('The fee is likely hard to find for the 1200 visitors.', Writer::checked('The fee is likely hard to find for the 1200 visitors. The fee is $75.', $facts));
    $this->assertSame('', Writer::checked('See https://example.com for more.', $facts));
    $this->assertSame('', Writer::checked(NULL, $facts));
    $themes = Writer::count([
      ['theme' => 'The page is hard to read.', 'comments' => [7, 8, 9]],
      ['theme' => "People can't find the fee.", 'comments' => [1, 2, 3, 3, 4, 99, 0]],
      ['theme' => 'Repeats the first ones.', 'comments' => [1, 2, 3, 10]],
      ['theme' => 'Costs $75.', 'comments' => [10, 11, 12]],
      ['theme' => ['x'], 'comments' => 'x'],
    ], 12);
    $this->assertSame([['theme' => "People can't find the fee.", 'count' => 4], ['theme' => 'The page is hard to read.', 'count' => 3]], $themes);
  }

  public function testAddresses(): void {
    $this->assertSame('/a/b', Brief::path('/A/B/?x=1'));
    $this->assertSame('/', Brief::path(''));
    $this->assertSame(['tax.mecknc.gov', '/pay'], Google::address('https://Tax.mecknc.gov/pay/', 'www.mecknc.gov'));
    $this->assertSame(['www.mecknc.gov', '/pay'], Google::address('/pay', 'www.mecknc.gov'));
    $this->assertFalse(Google::county('mecknc.gov.example.com'));
    $this->assertSame([['startDate' => '2026-01-01', 'endDate' => '2026-01-31', 'name' => 'month'], ['startDate' => '2025-12-01', 'endDate' => '2025-12-31', 'name' => 'before'], ['startDate' => '2025-01-01', 'endDate' => '2025-01-31', 'name' => 'year']], Google::ranges('2026-01'));
  }

}
