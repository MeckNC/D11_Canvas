<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_canvas\Unit;

use Drupal\meck_ai_canvas\Facts;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * A03 never keeps a fact the editor did not give.
 */
#[Group('meck_ai_canvas')]
final class FactsTest extends UnitTestCase {

  private const SOURCE = 'Birth certificates cost $24, and $15 for each extra copy. Open 8am-5pm Monday to Friday. Call 704.336.2817 or write deeds@mecknc.gov. Order at https://www.mecknc.gov/deeds. Allow 5 days. Closed 12/25/2026 and January 1. About 1,200 orders a year. 50% are online.';

  #[DataProvider('texts')]
  public function testCheck(string $text, string $expected): void {
    $this->assertSame($expected, (new Facts(self::SOURCE))->check($text));
  }

  public static function texts(): array {
    $same = static fn(string $t): array => [$t, $t];
    return [
      'price' => $same('A copy costs $24. Extra copies are $15 each.'),
      'price with cents' => $same('A copy costs $24.00.'),
      'wrong price' => ['A copy costs $25.', 'A copy costs [Add amount].'],
      'hours in AP style' => $same('Open 8 a.m. to 5 p.m. weekdays.'),
      'wrong half of the day' => ['Open until 8 p.m. daily.', 'Open until [Add time] daily.'],
      'wrong time' => ['Open at 9:30 a.m. daily.', 'Open at [Add time] daily.'],
      'phone in another format' => $same('Call 704-336-2817.'),
      'wrong phone' => ['Call 704-336-2818.', 'Call [Add phone number].'],
      'email' => $same('Write to deeds@mecknc.gov.'),
      'wrong email' => ['Write to help@mecknc.gov.', 'Write to [Add email address].'],
      'web address' => $same('Go to mecknc.gov/deeds.'),
      'wrong web address' => ['Go to vitalrecords.gov/order now.', 'Go to [Add web address] now.'],
      'dates in AP style' => $same('Closed Dec. 25, 2026, and Jan. 1.'),
      'wrong month, right day' => ['Closed Nov. 25.', 'Closed [Add date].'],
      'wrong year' => ['Closed Dec. 25, 2027.', 'Closed [Add date].'],
      'time frame as a word' => $same('It takes five days.'),
      'wrong time frame' => ['It takes three business days.', 'It takes [Add time frame].'],
      'number' => $same('About 1,200 people order each year, and 50% order online.'),
      'wrong number' => ['Bring 14 forms. About 60% order online.', 'Bring [Add number] forms. About [Add percentage] order online.'],
      'existing placeholder' => $same('Call [Add phone number for the 2nd floor].'),
      'no facts' => $same('Anyone can ask for a copy of their own record.'),
    ];
  }

  public function testHtml(): void {
    $this->assertSame('<p><a href="/node/99">Pay $24</a> &amp; wait [Add time frame]</p>', (new Facts(self::SOURCE))->html('<p><a href="/node/99">Pay $24</a> &amp; wait nine weeks</p>'));
  }

}
