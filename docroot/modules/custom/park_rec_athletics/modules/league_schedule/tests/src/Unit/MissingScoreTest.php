<?php

declare(strict_types=1);

namespace Drupal\Tests\league_schedule\Unit;

use Drupal\league_schedule\LeagueStorage;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Which games wait for a score (1.5.0).
 *
 * @group league_schedule
 */
#[Group('league_schedule')]
class MissingScoreTest extends UnitTestCase {

  /**
   * A canceled game, a scored game and a coming game wait for nothing.
   */
  public function testIsMissing(): void {
    $game = ['game_date' => '2026-12-19', 'canceled' => FALSE, 'home_score' => NULL, 'away_score' => NULL];
    $this->assertTrue(LeagueStorage::isMissing($game, '2026-12-29'));
    $this->assertFalse(LeagueStorage::isMissing(['canceled' => TRUE] + $game, '2026-12-29'));
    $this->assertFalse(LeagueStorage::isMissing(['home_score' => 3, 'away_score' => 1] + $game, '2026-12-29'));
    $this->assertFalse(LeagueStorage::isMissing(['game_date' => '2027-01-02'] + $game, '2026-12-29'));
  }

}
