<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_services_cards\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\meck_services_cards\ServiceSource;
use Drupal\views\ResultRow;
use PHPUnit\Framework\Attributes\Group;

/**
 * The same service on two sites is one card that knows both addresses.
 */
#[Group('meck_services_cards')]
class AllSitesCardsTest extends UnitTestCase {

  /**
   * Only allSitesCards() lists the other addresses.
   */
  public function testAlso(): void {
    $source = new class extends ServiceSource {

      public function __construct() {}

      /**
       * {@inheritdoc}
       */
      protected function rows(array $args, bool $preview = FALSE): array {
        return array_map(static fn(array $v): ResultRow => new ResultRow($v), [
          ['title' => 'Pay a tax bill', 'url' => 'https://tax.mecknc.gov/pay'],
          ['title' => 'Flu shots', 'url' => 'https://health.mecknc.gov/flu'],
          ['title' => 'Pay a tax bill', 'url' => 'https://www.mecknc.gov/pay'],
          ['title' => 'Pay a tax bill', 'url' => 'https://www.mecknc.gov/pay'],
        ]);
      }

      /**
       * {@inheritdoc}
       */
      public function rowToCard(ResultRow $row, bool $images = FALSE, bool $full_summary = FALSE): ?array {
        return ['title' => $row->title, 'url' => $row->url, 'summary' => ''];
      }

    };
    $cards = $source->allSitesCards();
    $this->assertCount(2, $cards);
    $this->assertSame(['https://www.mecknc.gov/pay'], $cards[0]['also']);
    $this->assertArrayNotHasKey('also', $cards[1]);
    $this->assertArrayNotHasKey('also', $source->cards([])[0]);
  }

}
