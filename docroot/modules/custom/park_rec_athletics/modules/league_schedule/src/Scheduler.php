<?php

declare(strict_types=1);

namespace Drupal\league_schedule;

use Drupal\Core\Database\Connection;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\park_rec_athletics\AthleticsLists;

/**
 * Builds round-robin schedules and checks for conflicts.
 */
class Scheduler {

  use StringTranslationTrait;

  /**
   * Day keys (PHP 'N' format: 1 = Monday) => labels.
   */
  public static function days(): array {
    return [
      1 => t('Monday'),
      2 => t('Tuesday'),
      3 => t('Wednesday'),
      4 => t('Thursday'),
      5 => t('Friday'),
      6 => t('Saturday'),
      7 => t('Sunday'),
    ];
  }

  /**
   * Facility term ID by court term ID (static cache).
   *
   * @var array<int, int>
   */
  protected array $facilities = [];

  public function __construct(
    protected Connection $database,
    protected ModuleHandlerInterface $moduleHandler,
    protected ?AthleticsLists $lists = NULL,
  ) {}

  /**
   * A sport's default game length (minutes), 60 when not set.
   */
  public function sportGameLength(int $sportTid): int {
    if ($this->lists && method_exists($this->lists, 'gameLength')) {
      return GameOverlap::resolve($this->lists->gameLength($sportTid));
    }
    return GameOverlap::DEFAULT_LENGTH;
  }

  /**
   * A league's game length (minutes): its own, else its sport's, else 60.
   */
  public function gameLength(array $league): int {
    $own = (int) ($league['game_length'] ?? 0);
    return $own ? GameOverlap::resolve($own, $this->sportGameLength((int) ($league['sport_tid'] ?? 0))) : $this->sportGameLength((int) ($league['sport_tid'] ?? 0));
  }

  /**
   * The facility a court belongs to (the court itself when top level).
   */
  public function facilityOf(int $courtTid): int {
    if (!$courtTid) {
      return 0;
    }
    if (!isset($this->facilities[$courtTid])) {
      $term = $this->lists ? $this->lists->term($courtTid) : NULL;
      $parent = $term && $term->hasField('parent') ? (int) ($term->get('parent')->target_id ?? 0) : 0;
      $this->facilities[$courtTid] = $parent ?: $courtTid;
    }
    return $this->facilities[$courtTid];
  }

  /**
   * Adds length and facility to a game for GameOverlap.
   */
  protected function booking(array $g, int $length): array {
    $court = (int) ($g['court_tid'] ?? 0);
    return [
      'game_date' => (string) ($g['game_date'] ?? ''),
      'game_time' => substr((string) ($g['game_time'] ?? ''), 0, 5),
      'court_tid' => $court,
      'facility_tid' => $this->facilityOf($court),
      'length' => $length,
    ] + $g;
  }

  /**
   * Plain-text "6 p.m. to 7 p.m." for a booking (AP Style).
   */
  public static function span(string $start, int $length): string {
    return (string) t('@start to @end', [
      '@start' => LeagueStorage::formatTime($start),
      '@end' => LeagueStorage::formatTime(GameOverlap::endTime($start, $length)),
    ]);
  }

  /**
   * Pairings for a round robin, round by round (circle method).
   *
   * Each team plays every other team once per cycle; the next cycle swaps
   * home and away. Rounds continue until every team has $gamesPerTeam games
   * (the last rounds may be partial). With an odd number of teams one team
   * has a bye each round.
   *
   * @param int[] $teamIds
   *   Team IDs in order.
   * @param int $gamesPerTeam
   *   Games each team should play.
   *
   * @return array<int, array<int, array{0: int, 1: int}>>
   *   Rounds (1-based) of [home, away] pairs.
   */
  public function pairings(array $teamIds, int $gamesPerTeam): array {
    $teams = array_values($teamIds);
    if (count($teams) < 2 || $gamesPerTeam < 1) {
      return [];
    }
    if (count($teams) % 2) {
      $teams[] = 0;
    }
    $n = count($teams);
    $count = array_fill_keys($teamIds, 0);
    $rounds = [];
    $round = 0;
    // Safety cap: enough cycles for the requested games plus one.
    $maxRounds = ($n - 1) * (intdiv($gamesPerTeam, max(1, $n - 2)) + 2);
    $arr = $teams;
    while (min($count) < $gamesPerTeam && $round < $maxRounds) {
      $cycle = intdiv($round, $n - 1);
      $pairs = [];
      for ($i = 0; $i < $n / 2; $i++) {
        $a = $arr[$i];
        $b = $arr[$n - 1 - $i];
        if (!$a || !$b || $count[$a] >= $gamesPerTeam || $count[$b] >= $gamesPerTeam) {
          continue;
        }
        $swap = (($round % ($n - 1)) + $i) % 2 === 1;
        if ($cycle % 2) {
          $swap = !$swap;
        }
        $pairs[] = $swap ? [$b, $a] : [$a, $b];
        $count[$a]++;
        $count[$b]++;
      }
      $round++;
      if ($pairs) {
        $rounds[count($rounds) + 1] = $pairs;
      }
      // Rotate all but the first team one step clockwise.
      $fixed = array_shift($arr);
      array_unshift($arr, array_pop($arr));
      array_unshift($arr, $fixed);
    }
    return $rounds;
  }

  /**
   * Builds a full schedule from builder settings.
   *
   * @param array $league
   *   Loaded league (teams, id).
   * @param array $settings
   *   Keys: games_per_team, start_date, end_date (optional), days (int[] 1-7),
   *   times (H:i[]), courts (int[]), skip (list of date/reason).
   *
   * @return array
   *   games (list), nights (int), errors (string[]), last_date (Y-m-d).
   */
  public function generate(array $league, array $settings): array {
    $result = ['games' => [], 'nights' => 0, 'errors' => [], 'last_date' => ''];
    $rounds = $this->pairings(array_keys($league['teams']), (int) $settings['games_per_team']);
    $total = array_sum(array_map('count', $rounds));
    $dates = $this->gameDates($settings);
    $times = array_values($settings['times']);
    $courts = array_values($settings['courts']);
    if (!$rounds || !$dates || !$times || !$courts) {
      $result['errors'][] = (string) $this->t('Add at least two teams, one game day with open dates, one time slot and one place.');
      return $result;
    }
    $length = $this->gameLength($league);
    // Bookings by date: other leagues, tournaments and games placed so far.
    $taken = [];
    foreach ($this->busySlots((int) $league['id']) as $b) {
      $taken[$b['game_date']][] = $b;
    }
    $teamDay = [];
    $pointer = 0;
    $placed = 0;
    foreach ($rounds as $roundNo => $pairs) {
      $firstIndex = NULL;
      foreach ($pairs as $k => [$home, $away]) {
        $slot = NULL;
        for ($d = $pointer; $d < count($dates) && !$slot; $d++) {
          $date = $dates[$d];
          if (isset($teamDay[$date][$home]) || isset($teamDay[$date][$away])) {
            continue;
          }
          // Rotate the start slot so teams do not always play early.
          $offset = ($roundNo + $k) % count($times);
          for ($t = 0; $t < count($times) && !$slot; $t++) {
            $time = $times[($t + $offset) % count($times)];
            foreach ($courts as $court) {
              $try = $this->booking(['game_date' => $date, 'game_time' => $time, 'court_tid' => (int) $court], $length);
              $free = TRUE;
              foreach ($taken[$date] ?? [] as $b) {
                if (GameOverlap::clash($try, $b)) {
                  $free = FALSE;
                  break;
                }
              }
              if ($free) {
                $slot = [$d, $date, $time, (int) $court];
                break;
              }
            }
          }
        }
        if (!$slot) {
          break 2;
        }
        [$d, $date, $time, $court] = $slot;
        $taken[$date][] = $this->booking(['game_date' => $date, 'game_time' => $time, 'court_tid' => $court], $length);
        $teamDay[$date][$home] = $teamDay[$date][$away] = TRUE;
        $firstIndex = $firstIndex === NULL ? $d : min($firstIndex, $d);
        $result['games'][] = [
          'round' => $roundNo,
          'game_date' => $date,
          'game_time' => $time,
          'court_tid' => $court,
          'home_team' => $home,
          'away_team' => $away,
        ];
        $placed++;
      }
      $pointer = $firstIndex ?? $pointer;
    }
    if ($placed < $total) {
      $result['errors'][] = (string) $this->t('Only @placed of @total games fit before the end date. Games last @length minutes, so start times on one court must be at least @length minutes apart. Add game days, time slots or courts, or choose a later end date.', [
        '@placed' => $placed,
        '@total' => $total,
        '@length' => $length,
      ]);
    }
    usort($result['games'], static fn($a, $b) => [$a['game_date'], $a['game_time'], $a['court_tid']] <=> [
      $b['game_date'],
      $b['game_time'],
      $b['court_tid'],
    ]);
    $nights = array_unique(array_column($result['games'], 'game_date'));
    $result['nights'] = count($nights);
    $result['last_date'] = $nights ? max($nights) : '';
    return $result;
  }

  /**
   * Open game dates (Y-m-d) from the settings, skip dates removed.
   *
   * @return string[]
   *   Dates in order (at most 400 days from the start).
   */
  public function gameDates(array $settings): array {
    $start = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($settings['start_date'] ?? ''));
    if (!$start) {
      return [];
    }
    $end = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($settings['end_date'] ?? '')) ?: $start->modify('+400 days');
    $skip = array_column($settings['skip'] ?? [], 'date');
    $days = array_map('intval', $settings['days'] ?? []);
    $out = [];
    for ($d = $start; $d <= $end && count($out) < 400; $d = $d->modify('+1 day')) {
      $date = $d->format('Y-m-d');
      if (in_array((int) $d->format('N'), $days, TRUE) && !in_array($date, $skip, TRUE)) {
        $out[] = $date;
      }
    }
    return $out;
  }

  /**
   * Court bookings by other leagues and by tournaments.
   *
   * @return array<int, array>
   *   Bookings with game_date, game_time (H:i), court_tid, facility_tid,
   *   length (minutes) and owner (plain text: the game and its league, or the tournament).
   */
  public function busySlots(int $exceptLeagueId): array {
    $busy = [];
    $hasLength = $this->database->schema()->fieldExists(LeagueStorage::T_LEAGUE, 'game_length');
    $query = $this->database->select(LeagueStorage::T_GAME, 'g');
    $query->join(LeagueStorage::T_LEAGUE, 'l', 'l.id = g.league_id');
    $query->leftJoin(LeagueStorage::T_TEAM, 'h', 'h.id = g.home_team');
    $query->leftJoin(LeagueStorage::T_TEAM, 'a', 'a.id = g.away_team');
    $query->addField('h', 'name', 'home');
    $query->addField('a', 'name', 'away');
    $query->fields('g', ['game_date', 'game_time', 'court_tid'])->fields('l', $hasLength ? ['name', 'sport_tid', 'game_length'] : ['name', 'sport_tid'])
      ->condition('g.league_id', $exceptLeagueId, '<>')
      ->condition('g.court_tid', 0, '>')
      ->condition('g.canceled', 0)
      // Leagues whose season is over, or that are archived, do not hold courts.
      ->condition('l.status', ['archived', 'completed'], 'NOT IN');
    if ($this->database->schema()->fieldExists(LeagueStorage::T_LEAGUE, 'archived')) {
      $query->condition('l.archived', 0);
    }
    foreach ($query->execute() as $r) {
      $length = $this->gameLength(['sport_tid' => (int) $r->sport_tid, 'game_length' => (int) ($r->game_length ?? 0)]);
      $busy[] = $this->booking([
        'game_date' => (string) $r->game_date,
        'game_time' => (string) $r->game_time,
        'court_tid' => (int) $r->court_tid,
      ], $length) + ['owner' => $r->home . ' vs. ' . $r->away . ' (' . $r->name . ')'];
    }
    if ($this->moduleHandler->moduleExists('tournament_bracket') && $this->database->schema()->tableExists('tournament_bracket_game')) {
      $query = $this->database->select('tournament_bracket_game', 'g');
      $query->join('tournament_bracket_tournament', 't', 't.id = g.tournament_id');
      $query->fields('g', ['game_date', 'game_time', 'court_tid'])->fields('t', ['name', 'sport_tid'])
        ->condition('g.court_tid', 0, '>')
        ->condition('g.game_date', '', '<>')
        ->condition('g.game_time', '', '<>');
      foreach ($query->execute() as $r) {
        // Tournament games use their sport's default length.
        $busy[] = $this->booking([
          'game_date' => (string) $r->game_date,
          'game_time' => (string) $r->game_time,
          'court_tid' => (int) $r->court_tid,
        ], $this->sportGameLength((int) $r->sport_tid)) + ['owner' => (string) $r->name];
      }
    }
    return $busy;
  }

  /**
   * One period where "p.m." ends a sentence.
   */
  private static function sentence(string $text): string {
    return str_replace('.m..', '.m.', $text);
  }

  /**
   * Pairs of games, in any league, that need the same court at one time.
   *
   * @param array<int, array> $leagues
   *   Loaded leagues by ID.
   * @param string $from
   *   The first day to look at (Y-m-d).
   *
   * @return array<int, array{0: array, 1: array}>
   *   Pairs of games.
   */
  public function doubleBookings(array $leagues, string $from): array {
    $bookings = [];
    foreach ($leagues as $league) {
      $length = $this->gameLength($league);
      foreach ($league['games'] as $id => $g) {
        if ($g['game_date'] >= $from && $g['court_tid'] && !$g['canceled']) {
          $bookings[$id] = $this->booking($g, $length);
        }
      }
    }
    return array_map(static fn(array $pair): array => [$bookings[$pair[0]], $bookings[$pair[1]]], GameOverlap::clashingPairs($bookings));
  }

  /**
   * Finds conflicts in a set of games.
   *
   * @param array $league
   *   Loaded league (id, teams).
   * @param array $games
   *   Games (id optional) with game_date, game_time, court_tid, home_team,
   *   away_team. Each game holds its court for the league's game length
   *   (see gameLength()); games whose times overlap on the same court, or
   *   on a court and its whole facility, are conflicts.
   * @param int|null $onlyGame
   *   Report only conflicts involving this game ID.
   *
   * @return array
   *   List of ['type' => error|warning, 'message' => plain text,
   *   'games' => ids].
   */
  public function conflicts(array $league, array $games, ?int $onlyGame = NULL): array {
    $out = [];
    // A canceled game holds no court.
    $games = array_filter($games, static fn(array $g): bool => empty($g['canceled']));
    $length = $this->gameLength($league);
    $vs = static fn(array $g): string => ($league['teams'][(int) $g['home_team']]['name'] ?? '') . ' vs. ' . ($league['teams'][(int) $g['away_team']]['name'] ?? '');
    $busyByDate = [];
    foreach ($this->busySlots((int) $league['id']) as $b) {
      $busyByDate[$b['game_date']][] = $b;
    }
    $skip = [];
    foreach ($league['settings']['skip'] ?? [] as $s) {
      $skip[$s['date']] = $s['reason'] ?? '';
    }
    $bookings = [];
    $byTeam = [];
    $byTeamDay = [];
    foreach (array_values($games) as $i => $g) {
      $gid = (int) ($g['id'] ?? 0);
      if ($g['game_date'] === '' || $g['game_time'] === '') {
        continue;
      }
      $b = $this->booking($g, $length);
      if ($b['court_tid']) {
        $bookings[$i] = $b;
      }
      foreach ([$g['home_team'], $g['away_team']] as $team) {
        $byTeam[$team][$i] = $b;
        $byTeamDay[$team . '|' . $g['game_date']][] = $gid;
      }
      if ($b['court_tid']) {
        foreach ($busyByDate[$b['game_date']] ?? [] as $other) {
          if (GameOverlap::clash($b, $other)) {
            $out[] = ['type' => 'error', 'games' => [$gid], 'message' => self::sentence((string) $this->t('@owner is at @court on @date, @other. This game is @this.', [
              '@court' => $this->lists ? $this->lists->place($b['court_tid']) : (string) $this->t('the same place'),
              '@owner' => $other['owner'],
              '@date' => LeagueStorage::formatDate($b['game_date']),
              '@other' => self::span($other['game_time'], $other['length']),
              '@this' => self::span($b['game_time'], $length),
            ])),
            ];
          }
        }
      }
      if (isset($skip[$g['game_date']])) {
        $out[] = ['type' => 'warning', 'games' => [$gid], 'message' => (string) $this->t('Game on a skip date (@date: @reason).', [
          '@date' => LeagueStorage::formatDate($g['game_date']),
          '@reason' => $skip[$g['game_date']],
        ]),
        ];
      }
    }
    foreach (GameOverlap::clashingPairs($bookings) as [$a, $b]) {
      $ga = $bookings[$a];
      $gb = $bookings[$b];
      $court = $this->lists ? $this->lists->place($ga['court_tid'] === $ga['facility_tid'] ? $gb['court_tid'] : $ga['court_tid']) : '';
      $out[] = ['type' => 'error', 'games' => [(int) ($ga['id'] ?? 0), (int) ($gb['id'] ?? 0)], 'message' => self::sentence((string) $this->t('Two games overlap at @court on @date: @one, @first, and @two, @second.', [
        '@court' => $court !== '' ? $court : $this->t('the same place'),
        '@one' => $vs($ga),
        '@two' => $vs($gb),
        '@date' => LeagueStorage::formatDate($ga['game_date']),
        '@first' => self::span($ga['game_time'], $length),
        '@second' => self::span($gb['game_time'], $length),
      ])),
      ];
    }
    // A team in two games whose times overlap (any court).
    $teamOverlap = [];
    foreach ($byTeam as $team => $list) {
      foreach ($list as $k => $b) {
        $list[$k]['court_tid'] = $list[$k]['facility_tid'] = 1;
      }
      foreach (GameOverlap::clashingPairs($list) as [$a, $b]) {
        $teamOverlap[$team . '|' . $list[$a]['game_date']] = TRUE;
        $out[] = ['type' => 'error', 'games' => [(int) ($list[$a]['id'] ?? 0), (int) ($list[$b]['id'] ?? 0)], 'message' => self::sentence((string) $this->t('@team has two games at the same time on @date: @one, @first, and @two, @second.', [
          '@one' => $vs($list[$a]),
          '@two' => $vs($list[$b]),
          '@team' => $league['teams'][(int) $team]['name'] ?? '',
          '@date' => LeagueStorage::formatDate($list[$a]['game_date']),
          '@first' => self::span($list[$a]['game_time'], $length),
          '@second' => self::span($list[$b]['game_time'], $length),
        ])),
        ];
      }
    }
    foreach ($byTeamDay as $key => $ids) {
      if (count(array_unique($ids)) > 1 && count($ids) > 1) {
        [$team, $date] = explode('|', $key);
        if (empty($teamOverlap[$key])) {
          $out[] = ['type' => 'warning', 'games' => $ids, 'message' => (string) $this->t('@team plays @n games on @date.', [
            '@team' => $league['teams'][(int) $team]['name'] ?? '',
            '@n' => count($ids),
            '@date' => LeagueStorage::formatDate($date),
          ]),
          ];
        }
      }
    }
    if ($onlyGame !== NULL) {
      $out = array_values(array_filter($out, static fn($c) => in_array($onlyGame, $c['games'], TRUE)));
    }
    return $out;
  }

}
