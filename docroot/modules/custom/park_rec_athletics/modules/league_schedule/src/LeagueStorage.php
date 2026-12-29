<?php

declare(strict_types=1);

namespace Drupal\league_schedule;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\park_rec_athletics\AthleticsLists;

/**
 * Reads and writes leagues, teams, games and the change log.
 *
 * All data lives in four module tables (no entity types). Every write
 * invalidates the league's cache tag (league_schedule:ID) and the list tag
 * (league_schedule_list), so public blocks and term pages update at once.
 */
class LeagueStorage {

  use StringTranslationTrait;

  public const T_LEAGUE = 'league_schedule_league';
  public const T_TEAM = 'league_schedule_team';
  public const T_GAME = 'league_schedule_game';
  public const T_LOG = 'league_schedule_log';

  public const STATUSES = ['draft', 'published', 'completed'];

  /**
   * Loaded leagues, keyed by ID.
   *
   * @var array<int, array>
   */
  protected array $loaded = [];

  public function __construct(
    protected Connection $database,
    protected AccountInterface $currentUser,
    protected TimeInterface $time,
    protected CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    protected AthleticsLists $lists,
  ) {}

  /**
   * Cache tags for one league.
   *
   * @return string[]
   *   Tags.
   */
  public static function cacheTags(int $id): array {
    return ['league_schedule:' . $id];
  }

  /**
   * Loads a league with its teams and games.
   *
   * @return array|null
   *   League values plus 'teams' (id => team), 'games' (id => game, in date,
   *   time and court order) and decoded 'courts' and 'settings'; NULL if
   *   missing.
   */
  public function load(int $id, bool $reset = FALSE): ?array {
    if (!$reset && isset($this->loaded[$id])) {
      return $this->loaded[$id];
    }
    $row = $this->database->select(self::T_LEAGUE, 'l')->fields('l')->condition('id', $id)->execute()->fetchAssoc();
    if (!$row) {
      return NULL;
    }
    $league = $this->castLeague($row);
    $league['teams'] = [];
    $teams = $this->database->select(self::T_TEAM, 't')->fields('t')
      ->condition('league_id', $id)->orderBy('weight')->orderBy('id')->execute();
    foreach ($teams as $t) {
      $league['teams'][(int) $t->id] = ['id' => (int) $t->id, 'name' => (string) $t->name, 'weight' => (int) $t->weight];
    }
    $league['games'] = [];
    $games = $this->database->select(self::T_GAME, 'g')->fields('g')->condition('league_id', $id)
      ->orderBy('game_date')->orderBy('game_time')->orderBy('court_tid')->orderBy('id')->execute();
    foreach ($games as $g) {
      $league['games'][(int) $g->id] = $this->castGame((array) $g);
    }
    return $this->loaded[$id] = $league;
  }

  /**
   * Casts a league row.
   */
  protected function castLeague(array $row): array {
    $courts = json_decode((string) ($row['courts'] ?? ''), TRUE);
    $settings = json_decode((string) ($row['settings'] ?? ''), TRUE);
    return [
      'id' => (int) $row['id'],
      'name' => (string) $row['name'],
      'sport_tid' => (int) $row['sport_tid'],
      'age_group_tid' => (int) $row['age_group_tid'],
      'season_tid' => (int) $row['season_tid'],
      'courts' => is_array($courts) ? array_values(array_map('intval', $courts)) : [],
      'standings_style' => $row['standings_style'] === 'points' ? 'points' : 'games_back',
      'ties_allowed' => (bool) $row['ties_allowed'],
      'tiebreak' => (string) $row['tiebreak'],
      'game_length' => (int) ($row['game_length'] ?? 0),
      // 1.0.x "archived" meant "season over, still public"; 1.1.0 calls it
      // "completed". Archiving is now the separate archived flag.
      'status' => $row['status'] === 'archived' ? 'completed' : (string) $row['status'],
      'archived' => (int) ($row['archived'] ?? 0),
      'archived_by' => (int) ($row['archived_by'] ?? 0),
      'settings' => is_array($settings) ? $settings : [],
      'scores_changed' => (int) $row['scores_changed'],
      'created' => (int) $row['created'],
      'changed' => (int) $row['changed'],
      'uid' => (int) $row['uid'],
    ];
  }

  /**
   * Casts a game row.
   */
  protected function castGame(array $g): array {
    return [
      'id' => (int) $g['id'],
      'league_id' => (int) $g['league_id'],
      'round' => (int) $g['round'],
      'game_date' => (string) $g['game_date'],
      'game_time' => (string) $g['game_time'],
      'court_tid' => (int) $g['court_tid'],
      'home_team' => (int) $g['home_team'],
      'away_team' => (int) $g['away_team'],
      'home_score' => $g['home_score'] === NULL ? NULL : (int) $g['home_score'],
      'away_score' => $g['away_score'] === NULL ? NULL : (int) $g['away_score'],
      'note' => (string) $g['note'],
      'canceled' => !empty($g['canceled']),
      'changed' => (int) $g['changed'],
      'changed_by' => (int) $g['changed_by'],
    ];
  }

  /**
   * Whether a game has a score.
   */
  public static function isScored(array $g): bool {
    return $g['home_score'] !== NULL && $g['away_score'] !== NULL;
  }

  /**
   * Whether a game was played, or should have been, and has no score.
   */
  public static function isMissing(array $g, string $today): bool {
    return $g['game_date'] !== '' && $g['game_date'] < $today && !$g['canceled'] && !self::isScored($g);
  }

  /**
   * Lists leagues (without teams and games), newest first.
   *
   * @param array $filters
   *   Optional sport_tid, age_group_tid, season_tid, status (string or list)
   *   and archived: FALSE (default, active only), TRUE (archived only) or
   *   'all'.
   *
   * @return array<int, array>
   *   League rows keyed by ID, each with team_count, game_count and
   *   scored_count.
   */
  public function listLeagues(array $filters = []): array {
    $query = $this->database->select(self::T_LEAGUE, 'l')->fields('l');
    foreach (['sport_tid', 'age_group_tid', 'season_tid'] as $key) {
      if (!empty($filters[$key])) {
        $query->condition('l.' . $key, (array) $filters[$key], 'IN');
      }
    }
    if (!empty($filters['status'])) {
      $query->condition('l.status', (array) $filters['status'], 'IN');
    }
    $archived = $filters['archived'] ?? FALSE;
    if ($archived !== 'all' && $this->database->schema()->fieldExists(self::T_LEAGUE, 'archived')) {
      $query->condition('l.archived', 0, $archived ? '>' : '=');
    }
    $query->orderBy('l.changed', 'DESC')->orderBy('l.id', 'DESC');
    $out = [];
    foreach ($query->execute()->fetchAll(\PDO::FETCH_ASSOC) as $row) {
      $out[(int) $row['id']] = $this->castLeague($row) + ['team_count' => 0, 'game_count' => 0, 'scored_count' => 0];
    }
    if ($out) {
      $q = $this->database->select(self::T_TEAM, 't')->condition('t.league_id', array_keys($out), 'IN');
      $q->addField('t', 'league_id');
      $q->addExpression('COUNT(*)', 'n');
      foreach ($q->groupBy('t.league_id')->execute()->fetchAllKeyed() as $lid => $n) {
        $out[(int) $lid]['team_count'] = (int) $n;
      }
      $q = $this->database->select(self::T_GAME, 'g')->condition('g.league_id', array_keys($out), 'IN');
      $q->addField('g', 'league_id');
      $q->addExpression('COUNT(*)', 'n');
      $q->addExpression('SUM(CASE WHEN g.home_score IS NULL THEN 0 ELSE 1 END)', 's');
      foreach ($q->groupBy('g.league_id')->execute()->fetchAll() as $r) {
        $out[(int) $r->league_id]['game_count'] = (int) $r->n;
        $out[(int) $r->league_id]['scored_count'] = (int) $r->s;
      }
    }
    return $out;
  }

  /**
   * Saves league details and teams.
   *
   * @param array $values
   *   Keys: name, sport_tid, age_group_tid, season_tid, courts (int[]),
   *   standings_style, ties_allowed, tiebreak, game_length (minutes,
   *   optional; 0 uses the sport default).
   * @param array $teams
   *   Team names in order. Existing teams keep their IDs by position, so a
   *   rename keeps the team's games and results.
   * @param int|null $id
   *   League ID, or NULL to create.
   *
   * @return int
   *   League ID.
   */
  public function save(array $values, array $teams, ?int $id = NULL): int {
    $now = $this->time->getRequestTime();
    $teams = array_values(array_filter(array_map(static fn($n) => trim((string) $n), $teams), 'strlen'));
    $fields = [
      'name' => trim((string) ($values['name'] ?? '')),
      'sport_tid' => (int) ($values['sport_tid'] ?? 0),
      'age_group_tid' => (int) ($values['age_group_tid'] ?? 0),
      'season_tid' => (int) ($values['season_tid'] ?? 0),
      'courts' => json_encode(array_values(array_unique(array_filter(array_map('intval', $values['courts'] ?? []))))),
      'standings_style' => ($values['standings_style'] ?? '') === 'points' ? 'points' : 'games_back',
      'ties_allowed' => (int) !empty($values['ties_allowed']),
      'tiebreak' => array_key_exists((string) ($values['tiebreak'] ?? ''), Standings::TIEBREAKS) ? (string) $values['tiebreak'] : 'win_pd_pa',
      'changed' => $now,
    ];
    if (array_key_exists('game_length', $values)) {
      $length = (int) $values['game_length'];
      $fields['game_length'] = ($length >= GameOverlap::MIN_LENGTH && $length <= GameOverlap::MAX_LENGTH) ? $length : 0;
    }
    $tx = $this->database->startTransaction();
    if ($id === NULL) {
      $fields += ['created' => $now, 'uid' => (int) $this->currentUser->id(), 'status' => 'draft', 'settings' => '{}'];
      $id = (int) $this->database->insert(self::T_LEAGUE)->fields($fields)->execute();
      foreach ($teams as $i => $name) {
        $this->database->insert(self::T_TEAM)->fields(['league_id' => $id, 'name' => $name, 'weight' => $i])->execute();
      }
      $this->log($id, NULL, 'setup', (string) $this->t('League created with @n teams.', ['@n' => count($teams)]));
    }
    else {
      $old = $this->load($id, TRUE);
      $changes = [];
      if ($old['name'] !== $fields['name']) {
        $changes[] = ['label' => (string) $this->t('Name'), 'old' => $old['name'], 'new' => $fields['name']];
      }
      foreach ([
        'sport_tid' => $this->t('Sport'),
        'age_group_tid' => $this->t('Age group'),
        'season_tid' => $this->t('Season'),
      ] as $key => $label) {
        if ($old[$key] !== $fields[$key]) {
          $changes[] = [
            'label' => (string) $label,
            'old' => $this->lists->label($old[$key]),
            'new' => $this->lists->label($fields[$key]),
          ];
        }
      }
      $newCourts = json_decode($fields['courts'], TRUE);
      if ($old['courts'] !== $newCourts) {
        $names = fn(array $tids) => implode(', ', array_map(fn($t) => $this->lists->label((int) $t), $tids));
        $changes[] = [
          'label' => (string) $this->t('Courts'),
          'old' => $names($old['courts']),
          'new' => $names($newCourts),
        ];
      }
      if ($old['standings_style'] !== $fields['standings_style']) {
        $styles = Standings::styles();
        $changes[] = [
          'label' => (string) $this->t('Standings style'),
          'old' => (string) $styles[$old['standings_style']],
          'new' => (string) $styles[$fields['standings_style']],
        ];
      }
      if ((int) $old['ties_allowed'] !== $fields['ties_allowed']) {
        $changes[] = [
          'label' => (string) $this->t('Ties allowed'),
          'old' => $old['ties_allowed'] ? (string) $this->t('Yes') : (string) $this->t('No'),
          'new' => $fields['ties_allowed'] ? (string) $this->t('Yes') : (string) $this->t('No'),
        ];
      }
      if (isset($fields['game_length']) && $old['game_length'] !== $fields['game_length']) {
        $minutes = fn(int $n) => $n ? (string) $this->t('@n minutes', ['@n' => $n]) : (string) $this->t('Sport default');
        $changes[] = [
          'label' => (string) $this->t('Game length'),
          'old' => $minutes($old['game_length']),
          'new' => $minutes($fields['game_length']),
        ];
      }
      if ($old['tiebreak'] !== $fields['tiebreak']) {
        $rules = Standings::tiebreakOptions();
        $changes[] = [
          'label' => (string) $this->t('Tiebreaker'),
          'old' => (string) ($rules[$old['tiebreak']] ?? $old['tiebreak']),
          'new' => (string) $rules[$fields['tiebreak']],
        ];
      }
      $this->database->update(self::T_LEAGUE)->fields($fields)->condition('id', $id)->execute();
      if ($changes) {
        $this->log($id, NULL, 'setup', (string) $this->t('League details changed.'), $changes);
      }
      $this->saveTeams($old, $teams);
    }
    unset($tx);
    $this->invalidate($id);
    return $id;
  }

  /**
   * Teams that cannot be removed because they have games.
   *
   * @return string[]
   *   Names of teams that would be removed but still have games.
   */
  public function blockedTeamRemovals(array $old, array $teams): array {
    $teams = array_values(array_filter(array_map(static fn($n) => trim((string) $n), $teams), 'strlen'));
    $blocked = [];
    foreach (array_values($old['teams']) as $i => $team) {
      if (!isset($teams[$i]) && $this->teamHasGames($old, $team['id'])) {
        $blocked[] = $team['name'];
      }
    }
    return $blocked;
  }

  /**
   * Whether a team is in any game of the league.
   */
  public function teamHasGames(array $league, int $teamId): bool {
    foreach ($league['games'] as $g) {
      if ($g['home_team'] === $teamId || $g['away_team'] === $teamId) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Renames, adds and removes teams by position.
   */
  protected function saveTeams(array $old, array $teams): void {
    $id = $old['id'];
    $existing = array_values($old['teams']);
    $changes = [];
    foreach ($teams as $i => $name) {
      if (isset($existing[$i])) {
        if ($existing[$i]['name'] !== $name) {
          $this->database->update(self::T_TEAM)->fields(['name' => $name])->condition('id', $existing[$i]['id'])->execute();
          $changes[] = [
            'label' => (string) $this->t('Team @n', ['@n' => $i + 1]),
            'old' => $existing[$i]['name'],
            'new' => $name,
          ];
        }
      }
      else {
        $this->database->insert(self::T_TEAM)->fields(['league_id' => $id, 'name' => $name, 'weight' => $i])->execute();
        $changes[] = ['label' => (string) $this->t('Team @n', ['@n' => $i + 1]), 'old' => '', 'new' => $name];
      }
    }
    for ($i = count($teams); $i < count($existing); $i++) {
      if (!$this->teamHasGames($old, $existing[$i]['id'])) {
        $this->database->delete(self::T_TEAM)->condition('id', $existing[$i]['id'])->execute();
        $changes[] = [
          'label' => (string) $this->t('Team @n', ['@n' => $i + 1]),
          'old' => $existing[$i]['name'],
          'new' => '',
        ];
      }
    }
    if ($changes) {
      $this->log($id, NULL, 'teams', (string) $this->t('Teams changed.'), $changes);
    }
  }

  /**
   * Sets the league status (draft, published, completed).
   */
  public function setStatus(int $id, string $status): void {
    $status = $status === 'archived' ? 'completed' : $status;
    $old = $this->load($id, TRUE);
    if (!$old || !in_array($status, self::STATUSES, TRUE) || $old['status'] === $status) {
      return;
    }
    $this->database->update(self::T_LEAGUE)
      ->fields(['status' => $status, 'changed' => $this->time->getRequestTime()])
      ->condition('id', $id)->execute();
    $labels = self::statusLabels();
    $this->log($id, NULL, 'publish', (string) $this->t('Status changed to @s.', ['@s' => $labels[$status]]), [
      [
        'label' => (string) $this->t('Status'),
        'old' => (string) $labels[$old['status']],
        'new' => (string) $labels[$status],
      ],
    ]);
    $this->invalidate($id);
  }

  /**
   * Status labels.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by status.
   */
  public static function statusLabels(): array {
    return [
      'draft' => t('Draft (not public)'),
      'published' => t('Published'),
      'completed' => t('Season over (public, not listed as active)'),
    ];
  }

  /**
   * Tournaments seeded from a league (needs Tournament Bracket 1.1.0+).
   *
   * @return array<int, array>
   *   Rows with id, name, status, archived, archived_with_league.
   */
  public function leagueTournaments(int $id): array {
    $schema = $this->database->schema();
    if (!$schema->tableExists('tournament_bracket_tournament') || !$schema->fieldExists('tournament_bracket_tournament', 'league_id')) {
      return [];
    }
    return $this->database->select('tournament_bracket_tournament', 't')
      ->fields('t', ['id', 'name', 'status', 'archived', 'archived_with_league'])
      ->condition('league_id', $id)
      ->orderBy('name')
      ->execute()->fetchAllAssoc('id', \PDO::FETCH_ASSOC);
  }

  /**
   * Archives a league and its tournaments. Data is kept.
   *
   * Archived leagues and tournaments are hidden from all public output
   * (blocks, term pages, the league page). The status is left as it was, so
   * Restore brings back the exact prior status.
   *
   * @return int
   *   Number of tournaments archived with the league.
   */
  public function archive(int $id): int {
    $league = $this->load($id, TRUE);
    if (!$league || $league['archived']) {
      return 0;
    }
    $now = $this->time->getRequestTime();
    $this->database->update(self::T_LEAGUE)
      ->fields(['archived' => $now, 'archived_by' => (int) $this->currentUser->id(), 'changed' => $now])
      ->condition('id', $id)->execute();
    $n = 0;
    if (\Drupal::hasService('tournament_bracket.storage')) {
      $tb = \Drupal::service('tournament_bracket.storage');
      if (method_exists($tb, 'archiveWithLeague')) {
        $n = $tb->archiveWithLeague($id, $league['name']);
      }
    }
    $this->log($id, NULL, 'archive', (string) $this->formatPlural($n,
      'Archived. Hidden from the public, with 1 tournament.',
      'Archived. Hidden from the public, with @count tournaments.'), [
        ['label' => (string) $this->t('Archived'), 'old' => (string) $this->t('No'), 'new' => (string) $this->t('Yes')],
      ]);
    $this->invalidate($id);
    return $n;
  }

  /**
   * Restores an archived league and the tournaments archived with it.
   *
   * @return int
   *   Number of tournaments restored.
   */
  public function restore(int $id): int {
    $league = $this->load($id, TRUE);
    if (!$league || !$league['archived']) {
      return 0;
    }
    $this->database->update(self::T_LEAGUE)
      ->fields(['archived' => 0, 'archived_by' => 0, 'changed' => $this->time->getRequestTime()])
      ->condition('id', $id)->execute();
    $n = 0;
    if (\Drupal::hasService('tournament_bracket.storage')) {
      $tb = \Drupal::service('tournament_bracket.storage');
      if (method_exists($tb, 'restoreWithLeague')) {
        $n = $tb->restoreWithLeague($id, $league['name']);
      }
    }
    $labels = self::statusLabels();
    $this->log($id, NULL, 'archive', (string) $this->formatPlural($n,
      'Restored as @status, with 1 tournament.',
      'Restored as @status, with @count tournaments.', ['@status' => $labels[$league['status']] ?? $league['status']]), [
        ['label' => (string) $this->t('Archived'), 'old' => (string) $this->t('Yes'), 'new' => (string) $this->t('No')],
      ]);
    $this->invalidate($id);
    return $n;
  }

  /**
   * Saves builder settings (JSON) on the league.
   */
  public function saveSettings(int $id, array $settings): void {
    $this->database->update(self::T_LEAGUE)
      ->fields(['settings' => json_encode($settings)])
      ->condition('id', $id)->execute();
    $this->invalidate($id);
  }

  /**
   * Replaces all unscored games with a generated schedule.
   *
   * @param int $id
   *   League ID.
   * @param array $games
   *   Games with round, game_date, game_time, court_tid, home_team,
   *   away_team.
   * @param string $summary
   *   Plain-text log summary.
   */
  public function replaceSchedule(int $id, array $games, string $summary): void {
    $now = $this->time->getRequestTime();
    $uid = (int) $this->currentUser->id();
    $tx = $this->database->startTransaction();
    $removed = (int) $this->database->delete(self::T_GAME)
      ->condition('league_id', $id)
      ->isNull('home_score')
      ->execute();
    foreach ($games as $g) {
      $this->database->insert(self::T_GAME)->fields([
        'league_id' => $id,
        'round' => (int) ($g['round'] ?? 0),
        'game_date' => (string) $g['game_date'],
        'game_time' => (string) $g['game_time'],
        'court_tid' => (int) $g['court_tid'],
        'home_team' => (int) $g['home_team'],
        'away_team' => (int) $g['away_team'],
        'changed' => $now,
        'changed_by' => $uid,
      ])->execute();
    }
    $this->database->update(self::T_LEAGUE)->fields(['changed' => $now])->condition('id', $id)->execute();
    $changes = [];
    if ($removed) {
      $changes[] = [
        'label' => (string) $this->t('Games'),
        'old' => (string) $this->formatPlural($removed, '1 unscored game', '@count unscored games'),
        'new' => (string) $this->formatPlural(count($games), '1 game', '@count games'),
      ];
    }
    $this->log($id, NULL, 'schedule', $summary, $changes);
    unset($tx);
    $this->invalidate($id);
  }

  /**
   * Adds one game (manual builder).
   *
   * @return int
   *   Game ID.
   */
  public function addGame(int $leagueId, array $values): int {
    $league = $this->load($leagueId, TRUE);
    $now = $this->time->getRequestTime();
    $gameId = (int) $this->database->insert(self::T_GAME)->fields([
      'league_id' => $leagueId,
      'round' => 0,
      'game_date' => (string) $values['game_date'],
      'game_time' => (string) $values['game_time'],
      'court_tid' => (int) $values['court_tid'],
      'home_team' => (int) $values['home_team'],
      'away_team' => (int) $values['away_team'],
      'note' => trim((string) ($values['note'] ?? '')),
      'changed' => $now,
      'changed_by' => (int) $this->currentUser->id(),
    ])->execute();
    $game = $this->load($leagueId, TRUE)['games'][$gameId];
    $this->log($leagueId, $game, 'game', (string) $this->t('Game added: @g.', ['@g' => $this->describeGame($league, $game)]));
    $this->database->update(self::T_LEAGUE)->fields(['changed' => $now])->condition('id', $leagueId)->execute();
    $this->invalidate($leagueId);
    return $gameId;
  }

  /**
   * Updates a game's date, time, court, teams or note.
   *
   * @return array
   *   The changes made (label/old/new).
   */
  public function updateGame(int $leagueId, int $gameId, array $values): array {
    $league = $this->load($leagueId, TRUE);
    $old = $league['games'][$gameId] ?? NULL;
    if (!$old) {
      return [];
    }
    $fields = [];
    $changes = [];
    $labels = [
      'game_date' => $this->t('Date'),
      'game_time' => $this->t('Time'),
      'court_tid' => $this->t('Court'),
      'home_team' => $this->t('Home'),
      'away_team' => $this->t('Away'),
      'note' => $this->t('Note'),
    ];
    foreach ($labels as $key => $label) {
      if (!array_key_exists($key, $values)) {
        continue;
      }
      $new = in_array($key, ['court_tid', 'home_team', 'away_team'], TRUE) ? (int) $values[$key] : trim((string) $values[$key]);
      if ($new !== $old[$key]) {
        $fields[$key] = $new;
        $changes[] = [
          'label' => (string) $label,
          'old' => $this->formatValue($league, $key, $old[$key]),
          'new' => $this->formatValue($league, $key, $new),
        ];
      }
    }
    // A canceled game with a new day is on again.
    $canceled = array_key_exists('canceled', $values) ? (bool) $values['canceled'] : ($old['canceled'] && !isset($fields['game_date']));
    if ($canceled !== $old['canceled']) {
      $fields['canceled'] = (int) $canceled;
      $changes[] = [
        'label' => (string) $this->t('Canceled'),
        'old' => (string) ($old['canceled'] ? $this->t('Yes') : $this->t('No')),
        'new' => (string) ($canceled ? $this->t('Yes') : $this->t('No')),
      ];
    }
    if (!$fields) {
      return [];
    }
    $now = $this->time->getRequestTime();
    $fields += ['changed' => $now, 'changed_by' => (int) $this->currentUser->id()];
    $this->database->update(self::T_GAME)->fields($fields)->condition('id', $gameId)->condition('league_id', $leagueId)->execute();
    $this->database->update(self::T_LEAGUE)->fields(['changed' => $now])->condition('id', $leagueId)->execute();
    $this->log($leagueId, $old, 'game', (string) $this->t('Game changed: @g.', ['@g' => $this->describeGame($league, $old)]), $changes);
    $this->invalidate($leagueId);
    return $changes;
  }

  /**
   * Deletes one game.
   */
  public function deleteGame(int $leagueId, int $gameId): void {
    $league = $this->load($leagueId, TRUE);
    $old = $league['games'][$gameId] ?? NULL;
    if (!$old) {
      return;
    }
    $this->database->delete(self::T_GAME)->condition('id', $gameId)->condition('league_id', $leagueId)->execute();
    $this->database->update(self::T_LEAGUE)->fields(['changed' => $this->time->getRequestTime()])->condition('id', $leagueId)->execute();
    $this->log($leagueId, $old, 'game', (string) $this->t('Game deleted: @g.', ['@g' => $this->describeGame($league, $old)]));
    $this->invalidate($leagueId);
  }

  /**
   * Saves (or clears) a score. Corrections are allowed and logged.
   *
   * @param int $leagueId
   *   League ID.
   * @param int $gameId
   *   Game ID.
   * @param int|null $home
   *   Home score, or NULL to clear.
   * @param int|null $away
   *   Away score, or NULL to clear.
   *
   * @return bool
   *   TRUE when something changed.
   */
  public function saveScore(int $leagueId, int $gameId, ?int $home, ?int $away): bool {
    $league = $this->load($leagueId, TRUE);
    $old = $league['games'][$gameId] ?? NULL;
    if (!$old) {
      return FALSE;
    }
    if ($home === NULL || $away === NULL) {
      $home = $away = NULL;
    }
    if ($old['home_score'] === $home && $old['away_score'] === $away) {
      return FALSE;
    }
    $now = $this->time->getRequestTime();
    $this->database->update(self::T_GAME)
      ->fields([
        'home_score' => $home,
        'away_score' => $away,
        // A game with a score was played.
        'canceled' => $home === NULL ? (int) $old['canceled'] : 0,
        'changed' => $now,
        'changed_by' => (int) $this->currentUser->id(),
      ])
      ->condition('id', $gameId)->condition('league_id', $leagueId)->execute();
    $this->database->update(self::T_LEAGUE)->fields(['scores_changed' => $now])->condition('id', $leagueId)->execute();
    $fmt = fn(?int $h, ?int $a) => $h === NULL ? (string) $this->t('No score') : $this->teamName($league, $old['home_team']) . ' ' . $h . ', ' . $this->teamName($league, $old['away_team']) . ' ' . $a;
    $type = LeagueStorage::isScored($old) ? (string) $this->t('Score corrected') : (string) $this->t('Score entered');
    if ($home === NULL) {
      $type = (string) $this->t('Score cleared');
    }
    $this->log($leagueId, $old, 'score', $type . ': ' . $this->describeGame($league, $old) . '.', [
      [
        'label' => (string) $this->t('Score'),
        'old' => $fmt($old['home_score'], $old['away_score']),
        'new' => $fmt($home, $away),
      ],
    ]);
    $this->invalidate($leagueId);
    return TRUE;
  }

  /**
   * Deletes a league with its teams, games and log.
   */
  public function delete(int $id): void {
    $tx = $this->database->startTransaction();
    foreach ([self::T_GAME, self::T_TEAM, self::T_LOG] as $table) {
      $this->database->delete($table)->condition('league_id', $id)->execute();
    }
    $this->database->delete(self::T_LEAGUE)->condition('id', $id)->execute();
    unset($tx);
    $this->invalidate($id);
  }

  /**
   * A team's name ('' when unknown).
   */
  public function teamName(array $league, int $teamId): string {
    return $league['teams'][$teamId]['name'] ?? '';
  }

  /**
   * Plain-text game description: "Hashira vs Greenlight, 7 p.m. Tuesday, Oct. 20, 2026".
   */
  public function describeGame(array $league, array $g): string {
    return (string) $this->t('@home vs. @away, @when', [
      '@home' => $this->teamName($league, $g['home_team']),
      '@away' => $this->teamName($league, $g['away_team']),
      // AP Style puts the time first: "7 p.m. Tuesday, Oct. 20, 2026".
      '@when' => trim(self::formatTime((string) $g['game_time']) . ' ' . self::formatDate((string) $g['game_date'])),
    ]);
  }

  /**
   * Formats a stored value for the log.
   */
  public function formatValue(array $league, string $key, $value): string {
    return match ($key) {
      'game_date' => self::formatDate((string) $value),
      'game_time' => self::formatTime((string) $value),
      'court_tid' => $value ? $this->lists->label((int) $value) : '',
      'home_team', 'away_team' => $this->teamName($league, (int) $value),
      default => (string) $value,
    };
  }

  /**
   * Formats a Y-m-d date in AP Style: "Tuesday, Oct. 20, 2026".
   *
   * A $format with D or l adds the weekday; other letters are ignored.
   */
  public static function formatDate(string $date, string $format = 'D M j, Y'): string {
    // AP Style (1.0.4): weekday spelled out when the format asks for one,
    // AP month abbreviations, and the year is always shown.
    return ApDate::date($date, (bool) preg_match('/[Dl]/', $format));
  }

  /**
   * Formats an H:i time in AP Style: "7 p.m.", "6:30 p.m.", "noon".
   */
  public static function formatTime(string $time): string {
    $d = \DateTimeImmutable::createFromFormat('!H:i', $time);
    return $d ? ApDate::minutes((int) $d->format('G') * 60 + (int) $d->format('i')) : '';
  }

  /**
   * Writes a change log row.
   */
  public function log(int $leagueId, ?array $game, string $type, string $summary, array $changes = []): void {
    $this->database->insert(self::T_LOG)->fields([
      'league_id' => $leagueId,
      'game_id' => $game ? (int) $game['id'] : 0,
      'uid' => (int) $this->currentUser->id(),
      'created' => $this->time->getRequestTime(),
      'type' => $type,
      'summary' => mb_substr($summary, 0, 512),
      'changes' => json_encode(array_values($changes)),
    ])->execute();
  }

  /**
   * Change log rows, newest first.
   *
   * @return array
   *   Rows with decoded changes.
   */
  public function logRows(int $leagueId, array $filters = [], ?int $limit = NULL): array {
    $query = $this->database->select(self::T_LOG, 'l')->fields('l')->condition('league_id', $leagueId)
      ->orderBy('created', 'DESC')->orderBy('id', 'DESC');
    if (!empty($filters['type'])) {
      $query->condition('type', $filters['type']);
    }
    if (!empty($filters['uid'])) {
      $query->condition('uid', (int) $filters['uid']);
    }
    if ($limit) {
      $query->range(0, $limit);
    }
    $out = [];
    foreach ($query->execute()->fetchAll(\PDO::FETCH_ASSOC) as $row) {
      $changes = json_decode((string) $row['changes'], TRUE);
      $row['changes'] = is_array($changes) ? $changes : [];
      $out[] = $row;
    }
    return $out;
  }

  /**
   * The time shown in the public "Updated" line.
   *
   * The latest score change, else the latest league or game change.
   */
  public function lastUpdated(array $league): int {
    $latest = max($league['scores_changed'], $league['changed']);
    foreach ($league['games'] as $g) {
      $latest = max($latest, $g['changed']);
    }
    return $latest;
  }

  /**
   * Term use counts for hook_park_rec_athletics_term_usage().
   *
   * @return array<int, int>
   *   Counts keyed by term ID.
   */
  public function termUsage(string $vid, array $tids): array {
    $tids = array_values(array_filter(array_map('intval', $tids)));
    if (!$tids) {
      return [];
    }
    $out = [];
    $column = ['pr_sport' => 'sport_tid', 'pr_age_group' => 'age_group_tid', 'pr_season' => 'season_tid'][$vid] ?? NULL;
    if ($column) {
      $query = $this->database->select(self::T_LEAGUE, 'l')->condition('l.' . $column, $tids, 'IN');
      $query->addField('l', $column, 'tid');
      $query->addExpression('COUNT(*)', 'n');
      foreach ($query->groupBy('l.' . $column)->execute()->fetchAllKeyed() as $tid => $n) {
        $out[(int) $tid] = (int) $n;
      }
    }
    if ($vid === 'pr_facility') {
      // Courts listed on leagues, and courts used by games.
      foreach ($this->database->select(self::T_LEAGUE, 'l')->fields('l', ['courts'])->execute()->fetchCol() as $json) {
        foreach ((array) json_decode((string) $json, TRUE) as $tid) {
          if (in_array((int) $tid, $tids, TRUE)) {
            $out[(int) $tid] = ($out[(int) $tid] ?? 0) + 1;
          }
        }
      }
      $query = $this->database->select(self::T_GAME, 'g')->condition('g.court_tid', $tids, 'IN');
      $query->addField('g', 'court_tid', 'tid');
      $query->addExpression('COUNT(*)', 'n');
      foreach ($query->groupBy('g.court_tid')->execute()->fetchAllKeyed() as $tid => $n) {
        $out[(int) $tid] = ($out[(int) $tid] ?? 0) + (int) $n;
      }
    }
    return $out;
  }

  /**
   * Published leagues that use a term (for public term pages).
   *
   * @param string $vid
   *   Vocabulary ID.
   * @param int $tid
   *   Term ID. For a facility, its courts (child terms) count too.
   * @param int[] $childTids
   *   Child term IDs (courts) of a facility term.
   *
   * @return array<int, array>
   *   League rows keyed by ID, by name.
   */
  public function activeForTerm(string $vid, int $tid, array $childTids = []): array {
    $leagues = $this->listLeagues(['status' => 'published']);
    $match = [];
    foreach ($leagues as $id => $league) {
      $hit = match ($vid) {
        'pr_sport' => $league['sport_tid'] === $tid,
        'pr_age_group' => $league['age_group_tid'] === $tid,
        'pr_season' => $league['season_tid'] === $tid,
        'pr_facility' => (bool) array_intersect($league['courts'], array_merge([$tid], $childTids)),
        default => FALSE,
      };
      if ($hit) {
        $match[$id] = $league;
      }
    }
    uasort($match, static fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
    return $match;
  }

  /**
   * Clears static cache and invalidates the league's cache tags.
   */
  public function invalidate(int $id): void {
    unset($this->loaded[$id]);
    $this->cacheTagsInvalidator->invalidateTags(array_merge(self::cacheTags($id), ['league_schedule_list']));
  }

}
