<?php

/**
 * @file
 * Fills a sandbox with a busy season of made-up leagues and tournaments.
 *
 *   drush php:script scripts/athletics-demo.php            adds the season
 *   drush php:script scripts/athletics-demo.php -- remove  takes it out again
 *
 * Teams, facilities and scores are invented. The script only runs in a Cloud
 * IDE or on a local site, and "remove" deletes only what it added.
 */

declare(strict_types=1);

use Drupal\taxonomy\Entity\Term;
use Drupal\user\Entity\User;

$state = \Drupal::state();
$key = 'park_rec_athletics.demo';
$leagues = \Drupal::service('league_schedule.storage');
$tournaments = \Drupal::service('tournament_bracket.storage');
$scheduler = \Drupal::service('league_schedule.scheduler');
$standings = \Drupal::service('league_schedule.standings');
$lists = \Drupal::service('park_rec_athletics.lists');

$ah = (string) getenv('AH_SITE_ENVIRONMENT');
if ($ah !== '' && strtolower($ah) !== 'ide') {
  print "This is $ah. The demo season is for a sandbox only. Nothing was changed.\n";
  return;
}
// Seeding a playoff asks for an administrator. Not every site has a user 1.
$admins = \Drupal::entityQuery('user')->accessCheck(FALSE)->condition('status', 1)->condition('roles', 'administrator')->sort('uid')->range(0, 1)->execute();
$admin = User::load(reset($admins) ?: 1);
if (!$admin) {
  print "No administrator was found. Nothing was changed.\n";
  return;
}
\Drupal::service('account_switcher')->switchTo($admin);
$saved = $state->get($key);

if (in_array('remove', $extra ?? [], TRUE)) {
  foreach ($saved['tournaments'] ?? [] as $id) {
    $tournaments->load($id) && $tournaments->delete($id);
  }
  foreach ($saved['leagues'] ?? [] as $id) {
    $leagues->load($id) && $leagues->delete($id);
  }
  $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  foreach (array_reverse($saved['terms'] ?? []) as $tid) {
    // Kept when a league or tournament that a person made uses it.
    $term = $terms->load($tid);
    if ($term && !array_sum($lists->usage($term->bundle(), [$tid]))) {
      $term->delete();
    }
  }
  $state->delete($key);
  print "The demo season is gone.\n";
  return;
}
if ($saved) {
  print "The demo season is already here. Remove it first to add it again.\n";
  return;
}

mt_srand(2027);
$made = ['terms' => [], 'leagues' => [], 'tournaments' => []];
$term = static function (string $vid, string $name, array $values = [], int $parent = 0) use (&$made, $state, $key): int {
  $ids = \Drupal::entityQuery('taxonomy_term')->accessCheck(FALSE)->condition('vid', $vid)->condition('name', $name)->condition('parent', $parent)->execute();
  if ($ids) {
    return (int) reset($ids);
  }
  static $weight = 0;
  $entity = Term::create(['vid' => $vid, 'name' => $name, 'parent' => $parent, 'weight' => $weight++]);
  foreach ($values as $field => $value) {
    if ($entity->hasField($field)) {
      $entity->set($field, $value);
    }
  }
  $entity->save();
  $made['terms'][] = (int) $entity->id();
  $state->set($key, $made);
  return (int) $entity->id();
};

// Sports, with the rules each league starts from.
$sport = [
  'b' => $term('pr_sport', 'Basketball', ['field_pr_standings_style' => 'games_back', 'field_pr_ties_allowed' => 0, 'field_pr_tiebreak' => 'head_to_head', 'field_pr_score_label' => 'Points']),
  's' => $term('pr_sport', 'Soccer', ['field_pr_standings_style' => 'points', 'field_pr_ties_allowed' => 1, 'field_pr_tiebreak' => 'point_differential', 'field_pr_score_label' => 'Goals']),
];
$region = [];
foreach (['North', 'Central', 'South'] as $name) {
  $region[$name] = $term('pr_region', $name);
}
$courts = [];
foreach ([
  ['Northlake Recreation Center', 'North', 'Court', 3],
  ['Uptown Fieldhouse', 'Central', 'Court', 4],
  ['Southgate Recreation Center', 'South', 'Court', 3],
  ['Eastview Community Gym', 'Central', 'Court', 2],
  ['Long Creek Soccer Complex', 'North', 'Field', 4],
  ['Midtown Turf Fields', 'Central', 'Field', 3],
  ['Sugar Mill Park', 'South', 'Field', 4],
] as [$name, $where, $kind, $count]) {
  $fid = $term('pr_facility', $name, ['field_pr_region' => $region[$where]]);
  for ($i = 1; $i <= $count; $i++) {
    $courts[$name][] = $term('pr_facility', "$kind $i", [], $fid);
  }
}
$season = [
  'fall' => $term('pr_season', 'Fall 2026', ['field_pr_start_date' => '2026-09-08', 'field_pr_end_date' => '2026-11-21']),
  'winter' => $term('pr_season', 'Winter 2026-27', ['field_pr_start_date' => '2026-11-30', 'field_pr_end_date' => '2027-03-13']),
  'spring' => $term('pr_season', 'Spring 2027', ['field_pr_start_date' => '2027-03-20', 'field_pr_end_date' => '2027-06-05']),
];

$youth = [
  'Comets', 'Thunder', 'Wildcats', 'Rockets', 'Falcons', 'Blue Waves', 'Raptors', 'Lightning', 'Bobcats', 'Jets', 'Tigers', 'Stingrays',
  'Red Hawks', 'Titans', 'Otters', 'Meteors', 'Cyclones', 'Bears', 'Firebirds', 'Storm', 'Wolves', 'Dragons', 'Gators', 'Mustangs',
];
$adult = [
  'b' => ['Bank Shots', 'Court Kings', 'Queen City Ballers', 'Fast Break', 'Net Gains', 'Old School', 'Air Ballers', 'Full Court Press', 'The Rebounders', 'Buzzer Beaters', 'Pick and Rollers', 'Hoop Dreams'],
  's' => ['Queen City FC', 'Kickin’ It', 'Netflix and Kick', 'Real Charlotte', 'Boot Scooters', 'Goal Diggers', 'Inter Carolina', 'Offside United', 'Late Tacklers', 'Pitch Perfect', 'Corner Kicks', 'Extra Time FC'],
];

$sat = ['days' => [6], 'times' => ['09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00']];
$eve = static fn(array $days): array => ['days' => $days, 'times' => ['18:00', '19:00', '20:00', '21:00']];
$late = static fn(array $days): array => ['days' => $days, 'times' => ['17:30', '18:30', '19:30']];
$rows = [
  // Season, sport, division, teams, facility, when, games per team, status.
  ['winter', 'b', '8U Coed', 8, 'Northlake Recreation Center', $sat, 9, 'published'],
  ['winter', 'b', '10U Boys', 10, 'Uptown Fieldhouse', $sat, 9, 'published'],
  ['winter', 'b', '10U Girls', 8, 'Southgate Recreation Center', $sat, 9, 'published'],
  ['winter', 'b', '12U Boys', 10, 'Northlake Recreation Center', $late([2, 4]), 12, 'published'],
  ['winter', 'b', '12U Girls', 8, 'Eastview Community Gym', $late([2, 4]), 12, 'published'],
  ['winter', 'b', '14U Boys', 10, 'Southgate Recreation Center', $late([1, 3]), 12, 'published'],
  ['winter', 'b', '14U Girls', 6, 'Eastview Community Gym', $late([1, 3]), 10, 'published'],
  ['winter', 'b', '17U Boys', 8, 'Uptown Fieldhouse', $late([5]), 9, 'published'],
  ['winter', 'b', 'Men’s A', 8, 'Uptown Fieldhouse', $eve([2]), 10, 'published'],
  ['winter', 'b', 'Men’s B', 10, 'Uptown Fieldhouse', $eve([1, 3]), 12, 'published'],
  ['winter', 'b', 'Men’s 40+', 6, 'Southgate Recreation Center', $eve([2]), 10, 'published'],
  ['winter', 'b', 'Women’s Open', 6, 'Southgate Recreation Center', $eve([4]), 10, 'published'],
  ['winter', 's', '8U Coed', 10, 'Long Creek Soccer Complex', $sat, 9, 'published'],
  ['winter', 's', '10U Boys', 8, 'Sugar Mill Park', $sat, 9, 'published'],
  ['winter', 's', '10U Girls', 8, 'Sugar Mill Park', $sat, 9, 'published'],
  ['winter', 's', '12U Coed', 10, 'Midtown Turf Fields', $sat, 9, 'published'],
  ['winter', 's', '14U Boys', 8, 'Long Creek Soccer Complex', $late([2, 4]), 11, 'published'],
  ['winter', 's', '14U Girls', 6, 'Long Creek Soccer Complex', $late([1, 3]), 10, 'published'],
  ['winter', 's', 'Men’s Open', 10, 'Midtown Turf Fields', $eve([2, 4]), 11, 'published'],
  ['winter', 's', 'Women’s Open', 8, 'Midtown Turf Fields', $eve([1]), 9, 'published'],
  ['winter', 's', 'Coed Open', 10, 'Sugar Mill Park', $eve([3, 5]), 11, 'published'],
  ['winter', 's', 'Men’s 40+', 6, 'Sugar Mill Park', $eve([2]), 10, 'published'],
  ['fall', 's', '12U Coed', 8, 'Long Creek Soccer Complex', $sat, 7, 'completed'],
  ['fall', 's', 'Coed Open', 8, 'Midtown Turf Fields', $eve([2, 4]), 7, 'completed'],
  ['fall', 'b', 'Men’s A', 8, 'Uptown Fieldhouse', $eve([2]), 7, 'completed'],
  ['spring', 's', '10U Boys', 10, 'Long Creek Soccer Complex', $sat, 9, 'draft'],
  ['spring', 's', '14U Girls', 8, 'Sugar Mill Park', NULL, 0, 'draft'],
  ['spring', 'b', 'Women’s Open', 6, 'Eastview Community Gym', NULL, 0, 'draft'],
];
$skip = [];
foreach (['2026-12-23', '2026-12-24', '2026-12-25', '2026-12-26'] as $date) {
  $skip[] = ['date' => $date, 'reason' => 'Winter break'];
}
foreach (['2026-12-31', '2027-01-01'] as $date) {
  $skip[] = ['date' => $date, 'reason' => 'New Year’s'];
}
$skip[] = ['date' => '2027-01-18', 'reason' => 'Martin Luther King Jr. Day'];

// Sports of each division.
$divisions = [];
foreach ($rows as [, $s, $division]) {
  $divisions[$division][$sport[$s]] = $sport[$s];
}
foreach ($divisions as $division => $sports) {
  $divisions[$division] = $term('pr_age_group', $division, ['field_pr_sport' => array_values($sports)]);
}
$lists->resetCache();

$today = date('Y-m-d');
$dates = ['fall' => ['2026-09-08', '2026-11-21'], 'winter' => ['2026-11-30', '2027-03-13'], 'spring' => ['2027-03-20', '2027-06-05']];
$names = ['b' => 'Basketball', 's' => 'Soccer'];
$missing = 0;
$playoffs = [];
foreach ($rows as $i => [$when, $s, $division, $count, $facility, $times, $each, $status]) {
  $grown = str_contains($division, 'Men') || str_contains($division, 'Open');
  $pool = $grown ? $adult[$s] : $youth;
  $teams = [];
  for ($n = 0; $n < $count; $n++) {
    $teams[] = $pool[($n + $i * 5) % count($pool)];
  }
  $defaults = $lists->sportDefaults($sport[$s]);
  $id = $leagues->save([
    'name' => ($grown ? $division : "Youth $division") . ' ' . $names[$s] . ', ' . $lists->label($season[$when]),
    'sport_tid' => $sport[$s],
    'age_group_tid' => $divisions[$division],
    'season_tid' => $season[$when],
    'courts' => $courts[$facility],
    'standings_style' => $defaults['standings_style'],
    'ties_allowed' => $defaults['ties_allowed'],
    'tiebreak' => $s === 's' ? 'pts_h2h_gd' : 'win_h2h_pd_pa',
    'game_length' => 60,
  ], $teams);
  $made['leagues'][] = $id;
  $state->set($key, $made);
  $league = $leagues->load($id, TRUE);
  if ($times) {
    $settings = $times + ['games_per_team' => $each, 'start_date' => $dates[$when][0], 'end_date' => $dates[$when][1], 'courts' => $courts[$facility], 'skip' => $skip];
    $result = $scheduler->generate($league, $settings);
    foreach ($result['errors'] as $error) {
      print $league['name'] . ": $error\n";
    }
    $leagues->saveSettings($id, $settings);
    $leagues->replaceSchedule($id, $result['games'], 'Schedule built: ' . count($result['games']) . ' games.');
    $league = $leagues->load($id, TRUE);
    // Better teams win more often. A few scores of the last days are missing.
    $strength = [];
    foreach (array_keys($league['teams']) as $team) {
      $strength[$team] = mt_rand(0, 100) / 100;
    }
    foreach ($league['games'] as $g) {
      if ($g['game_date'] >= $today) {
        continue;
      }
      if ($status === 'published' && $g['game_date'] >= '2026-12-19' && $missing < 7 && mt_rand(1, 9) === 1) {
        $missing++;
        continue;
      }
      $edge = $strength[$g['home_team']] - $strength[$g['away_team']];
      if ($s === 's') {
        $home = max(0, (int) round(1.6 + $edge * 2 + mt_rand(-16, 18) / 10));
        $away = max(0, (int) round(1.5 - $edge * 2 + mt_rand(-16, 18) / 10));
      }
      else {
        $base = $grown ? 62 : 34;
        $home = max(6, (int) round($base + $edge * 14 + mt_rand(-9, 10)));
        $away = max(6, (int) round($base - $edge * 14 + mt_rand(-9, 9)));
        $away += $home === $away ? 2 : 0;
      }
      $leagues->saveScore($id, $g['id'], $home, $away);
    }
  }
  if ($status !== 'draft') {
    $leagues->setStatus($id, $status);
  }
  if ($status === 'completed') {
    $playoffs[$id] = $facility;
  }
}

// One double booking, as happens when a game is moved by hand.
foreach ($made['leagues'] as $id) {
  $league = $leagues->load($id, TRUE);
  $next = array_values(array_filter($league['games'], static fn(array $g): bool => $g['game_date'] > $today));
  if ($league['status'] === 'published' && count($next) > 4) {
    $leagues->updateGame($id, $next[3]['id'], ['game_date' => $next[1]['game_date'], 'game_time' => $next[1]['game_time'], 'court_tid' => $next[1]['court_tid']]);
    break;
  }
}

// Playoffs of the fall leagues: two finished, one still going.
$last = array_key_last($playoffs);
foreach ($playoffs as $id => $facility) {
  $league = $leagues->load($id, TRUE);
  $seeds = array_map(static fn(array $r): array => ['name' => $r['name'], 'record' => $r['record']], $standings->compute($league));
  $tid = $tournaments->save([
    'name' => $league['name'] . ' Playoffs',
    'sport_tid' => $league['sport_tid'],
    'age_group_tid' => $league['age_group_tid'],
    'season_tid' => $league['season_tid'],
    'facility_tid' => $lists->facilityOf($courts[$facility][0]),
  ], array_column($seeds, 'name'));
  $made['tournaments'][] = $tid;
  $state->set($key, $made);
  $tournaments->seedFromStandings($tid, $seeds, $league['name']);
  $tournaments->setLeague($tid, $id);
  $going = $id === $last;
  // Sundays, when no league plays.
  $days = $going ? [1 => '2026-12-20', '2027-01-03', '2027-01-10'] : [1 => '2026-11-22', '2026-12-06', '2026-12-13'];
  foreach ($days as $round => $date) {
    $slot = 0;
    foreach ($tournaments->load($tid, TRUE)['games'] as $g) {
      if ($g['round'] !== $round) {
        continue;
      }
      $list = $courts[$facility];
      $result = NULL;
      if ($date < $today) {
        $a = $league['sport_tid'] === $sport['s'] ? mt_rand(1, 4) : mt_rand(55, 78);
        $b = max(0, $a - mt_rand(1, $league['sport_tid'] === $sport['s'] ? 2 : 11));
        $first = mt_rand(1, 3) > 1;
        $result = ['outcome' => 'score', 'score1' => $first ? $a : $b, 'score2' => $first ? $b : $a, 'winner' => $first ? 1 : 2];
      }
      $tournaments->saveGame($tid, $g['id'], $result, ['game_date' => $date, 'game_time' => $slot < 2 ? '14:00' : '15:00', 'court_tid' => $list[$slot % 2]]);
      $slot++;
    }
  }
}

$totals = ['published' => 0, 'draft' => 0, 'completed' => 0];
$games = $teams = $tonight = $open = $conflicts = 0;
foreach ($made['leagues'] as $id) {
  $league = $leagues->load($id, TRUE);
  $totals[$league['status']]++;
  $games += count($league['games']);
  $teams += count($league['teams']);
  $conflicts += count($scheduler->conflicts($league, array_values($league['games'])));
  foreach ($league['games'] as $g) {
    $tonight += (int) ($g['game_date'] === $today);
    $open += (int) ($g['game_date'] < $today && $g['home_score'] === NULL);
  }
}
printf("Leagues: %d active, %d in draft, %d finished. Teams: %d. Games: %d, %d today, %d still without a score. Schedule problems: %d. Tournaments: %d.\n",
  $totals['published'], $totals['draft'], $totals['completed'], $teams, $games, $tonight, $open, $conflicts, count($made['tournaments']));
