<?php

declare(strict_types=1);

namespace Drupal\league_schedule;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\meck_component_base\Heading;
use Drupal\park_rec_athletics\AthleticsLists;

/**
 * Builds the public schedule and standings render array.
 *
 * All names come from plain-text table columns and taxonomy labels and are
 * printed by Twig with auto-escaping; nothing is marked safe except the
 * fixed icon markup.
 */
class LeagueRenderer {

  use StringTranslationTrait;

  public function __construct(
    protected LeagueStorage $storage,
    protected Standings $standings,
    protected AthleticsLists $lists,
    protected DateFormatterInterface $dateFormatter,
    protected AccountInterface $currentUser,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Default display options.
   */
  public static function defaultOptions(): array {
    return [
      'display' => 'both',
      'heading_level' => 'h2',
      // 1.4.0: title style: '' (same as the level), '1' to '6' or 'hidden'.
      'heading_display' => '',
      'heading_text' => '',
      'hide_rank_column' => FALSE,
      'show_updated' => TRUE,
      'show_filter' => TRUE,
      'team' => 0,
      // 1.2.5: the placement (Layout Builder component UUID or block
      // entity id); '' makes the ids unique on the page instead.
      'instance' => '',
    ];
  }

  /**
   * The HTML id of one league block (1.2.5).
   *
   * The same league placed twice with the same settings repeated every id
   * (section, title, caption, team filter, week panels). The seed now
   * includes the placement (Layout Builder component UUID or block entity
   * id), which is stable across page loads; without one the id is made
   * unique on the page with Html::getUniqueId().
   *
   * @param int $league_id
   *   The league id.
   * @param array $options
   *   Options merged with defaultOptions().
   */
  public static function htmlId(int $league_id, array $options): string {
    $o = $options + self::defaultOptions();
    // The title style (1.4.0) is left out, so saved blocks keep their ids.
    $seed = serialize(array_diff_key($o, ['team' => 0, 'instance' => '', 'heading_display' => '']));
    $instance = (string) $o['instance'];
    $uid = 'ls-' . $league_id . '-' . substr(hash('crc32b', $instance === '' ? $seed : $seed . ':' . $instance), 0, 6);
    return $instance === '' ? Html::getUniqueId($uid) : $uid;
  }

  /**
   * The title class for a style (1.4.0).
   *
   * @param string $display
   *   The style: '' (same as the level), '1' to '6' or 'hidden'.
   *
   * @return string
   *   '', meckco-heading-N or visually-hidden.
   */
  public static function headingClass(string $display): string {
    return match (TRUE) {
      $display === Heading::HIDDEN => 'visually-hidden',
      (bool) preg_match('/^[1-6]$/', $display) => 'meckco-heading-' . $display,
      default => '',
    };
  }

  /**
   * Builds the render array for one league.
   *
   * @param array $league
   *   Loaded league.
   * @param array $options
   *   See defaultOptions().
   * @param bool $preview
   *   TRUE when staff are looking at a draft.
   */
  public function build(array $league, array $options = [], bool $preview = FALSE): array {
    $o = $options + self::defaultOptions();
    $level = (int) substr((string) $o['heading_level'], 1);
    $level = max(1, min(6, $level ?: 2));
    $h = static fn(int $plus) => 'h' . min(6, $level + $plus);
    $defaults = $this->lists->sportDefaults($league['sport_tid']);
    $scoreLabel = $defaults['score_label'];
    $uid = self::htmlId((int) $league['id'], $o);

    $cache = new CacheableMetadata();
    $cache->addCacheTags(LeagueStorage::cacheTags($league['id']));
    $cache->addCacheTags(['league_schedule_list', 'taxonomy_term_list']);
    $cache->addCacheContexts(['url.query_args:ls_team', 'user.permissions']);
    // Past weeks fold up at midnight.
    $cache->setCacheMaxAge(max(60, strtotime('tomorrow') - time()));

    $meta = array_values(array_filter([
      $this->lists->label($league['sport_tid']),
      $this->lists->label($league['age_group_tid']),
      $this->lists->label($league['season_tid']),
    ]));

    $updated = '';
    if ($o['show_updated']) {
      $ts = $this->storage->lastUpdated($league);
      $updated = $ts ? ApDate::dateTime($ts, FALSE, date_default_timezone_get()) : '';
    }

    $build = [
      '#theme' => 'league_schedule',
      '#id' => $uid,
      '#league_name' => $league['name'],
      '#heading_tag' => 'h' . $level,
      '#heading_class' => self::headingClass((string) $o['heading_display']),
      '#heading_text' => trim((string) $o['heading_text']) !== '' ? trim((string) $o['heading_text']) : $league['name'],
      '#sub_tag' => $h(1),
      '#week_tag' => $h(2),
      '#day_tag' => $h(3),
      '#meta' => $meta,
      '#updated' => $updated,
      '#preview' => $preview,
      '#archived' => !empty($league['archived']),
      '#icons' => Icons::all(),
      '#show_standings' => in_array($o['display'], ['both', 'standings'], TRUE),
      '#show_schedule' => in_array($o['display'], ['both', 'schedule'], TRUE),
      '#attached' => ['library' => array_merge(['league_schedule/league', 'meck_component_base/heading'], Icons::libraries())],
    ];

    if ($build['#show_standings']) {
      $build['#standings'] = $this->standingsVars($league, (bool) $o['hide_rank_column'], $scoreLabel);
    }
    if ($build['#show_schedule']) {
      $team = (int) $o['team'];
      if ($team && !isset($league['teams'][$team])) {
        $team = 0;
      }
      $build['#schedule'] = $this->scheduleVars($league, $team, $scoreLabel);
      $build['#next'] = $this->nextVars($league, $team);
      $build['#filter'] = $o['show_filter'] && count($league['teams']) > 1 ? [
        'id' => $uid . '-team',
        'teams' => array_map(static fn($t) => ['id' => $t['id'], 'name' => $t['name'], 'selected' => $t['id'] === $team], array_values($league['teams'])),
        'team' => $team,
        'status' => $team
          ? (string) $this->formatPlural($build['#schedule']['count'], 'Showing 1 game for @team.', 'Showing @count games for @team.', ['@team' => $league['teams'][$team]['name']])
          : (string) $this->formatPlural($build['#schedule']['count'], 'Showing 1 game for all teams.', 'Showing @count games for all teams.'),
      ] : NULL;
    }
    foreach ($league['courts'] as $tid) {
      $cache->addCacheTags(['taxonomy_term:' . $tid]);
    }
    $cache->applyTo($build);
    return $build;
  }

  /**
   * Standings table variables.
   */
  public function standingsVars(array $league, bool $hideRankColumn, string $scoreLabel): array {
    $points = $league['standings_style'] === 'points';
    $showTies = $points || $league['ties_allowed'];
    $columns = $hideRankColumn ? [] : [['key' => 'rank', 'label' => $this->t('Rank'), 'abbr' => '']];
    $columns = array_merge($columns, [
      ['key' => 'team', 'label' => $this->t('Team'), 'abbr' => ''],
      ['key' => 'w', 'label' => 'W', 'abbr' => $this->t('Wins')],
      ['key' => 'l', 'label' => 'L', 'abbr' => $this->t('Losses')],
    ]);
    if ($showTies) {
      $columns[] = ['key' => 't', 'label' => 'T', 'abbr' => $this->t('Ties')];
    }
    $columns[] = $points
        ? ['key' => 'pts', 'label' => 'Pts', 'abbr' => $this->t('Points')]
        : ['key' => 'gb', 'label' => 'GB', 'abbr' => $this->t('Games back')];
    $rows = [];
    foreach ($this->standings->compute($league) as $r) {
      $rows[] = [
        'rank' => $r['rank'],
        'team' => $r['name'],
        'w' => $r['w'],
        'l' => $r['l'],
        't' => $r['t'],
        'pts' => $r['pts'],
        'gb' => $this->gbText($r),
        'leader' => $r['rank'] === 1,
      ];
    }
    $key = [(string) $this->t('W = wins'), (string) $this->t('L = losses')];
    if ($showTies) {
      $key[] = (string) $this->t('T = ties');
    }
    $key[] = $points ? (string) $this->t('Pts = points') : (string) $this->t('GB = games back from first place');
    return [
      'caption' => $this->t('Standings for @league', ['@league' => $league['name']]),
      'columns' => $columns,
      'rows' => $rows,
      'key' => implode('. ', $key) . '.',
      'note' => Standings::note($league, $scoreLabel),
      'played' => count(array_filter($league['games'], [LeagueStorage::class, 'isScored'])),
    ];
  }

  /**
   * Games back text for one standings row.
   *
   * "—" for first place, "0" for a team level with it on games back but lower
   * on win percentage, "+0.5" when ahead on games back (uneven games played).
   */
  protected function gbText(array $r): string {
    if ($r['rank'] === 1) {
      return '—';
    }
    if (abs($r['gb']) < 0.0001) {
      return '0';
    }
    return $r['gb'] < 0 ? '+' . Standings::formatGb(-$r['gb']) : Standings::formatGb($r['gb']);
  }

  /**
   * Schedule variables: weeks, days and games.
   */
  public function scheduleVars(array $league, int $team, string $scoreLabel): array {
    $today = date('Y-m-d');
    $skip = [];
    foreach ($league['settings']['skip'] ?? [] as $s) {
      if (!empty($s['date'])) {
        $skip[$s['date']] = (string) ($s['reason'] ?? '');
      }
    }
    $games = array_filter($league['games'], static fn($g) => $g['game_date'] !== '' && (!$team || $g['home_team'] === $team || $g['away_team'] === $team));
    // Days off show only next to games, not a year away from them.
    $played = array_filter(array_column($league['games'], 'game_date'));
    if ($played) {
      $from = (new \DateTimeImmutable(min($played)))->modify('-7 days')->format('Y-m-d');
      $to = (new \DateTimeImmutable(max($played)))->modify('+7 days')->format('Y-m-d');
      $skip = array_filter($skip, static fn(string $d): bool => $d >= $from && $d <= $to, ARRAY_FILTER_USE_KEY);
    }
    $dates = array_unique(array_merge(array_column($games, 'game_date'), array_keys($skip)));
    sort($dates);
    $first = $dates ? $this->monday($dates[0]) : NULL;
    $weeks = [];
    foreach ($dates as $date) {
      $monday = $this->monday($date);
      $index = (int) round(($monday->getTimestamp() - $first->getTimestamp()) / (7 * 86400)) + 1;
      $weeks[$index] ??= ['number' => $index, 'days' => [], 'dates' => [], 'games' => 0, 'scored' => 0];
      $weeks[$index]['dates'][] = $date;
      $day = [
        'label' => LeagueStorage::formatDate($date, 'l, F j'),
        'date' => $date,
        'games' => [],
        'skip' => $skip[$date] ?? NULL,
      ];
      foreach ($games as $g) {
        if ($g['game_date'] !== $date) {
          continue;
        }
        $day['games'][] = $this->gameVars($league, $g);
        $weeks[$index]['games']++;
        $weeks[$index]['scored'] += (int) (LeagueStorage::isScored($g) || $g['canceled']);
      }
      $weeks[$index]['days'][] = $day;
    }
    $current = NULL;
    foreach ($weeks as $i => &$week) {
      $week['range'] = $this->range(min($week['dates']), max($week['dates']));
      $week['past'] = max($week['dates']) < $today;
      if (!$week['past'] && $current === NULL) {
        $current = $i;
      }
    }
    unset($week);
    foreach ($weeks as $i => &$week) {
      $week['current'] = $i === $current;
      // Before the season, and in a break, the open week is not this week.
      $week['now'] = $i === $current && $this->monday(min($week['dates']))->format('Y-m-d') <= $today;
      // Earlier weeks fold up once every game in them has a score.
      $week['folded'] = $week['past'] && $week['scored'] === $week['games'];
      $week['summary'] = $week['games']
        ? (string) $this->formatPlural($week['games'], '1 game', '@count games')
        : (string) $this->t('No games');
    }
    unset($week);
    return [
      'weeks' => array_values($weeks),
      'count' => count($games),
      'score_label' => $scoreLabel,
      'empty' => $games ? '' : (string) $this->t('No games scheduled yet.'),
    ];
  }

  /**
   * What a visitor looks for first: the next games, and canceled ones.
   */
  public function nextVars(array $league, int $team): ?array {
    $today = date('Y-m-d');
    $games = array_filter($league['games'], static fn($g) => $g['game_date'] >= $today && !LeagueStorage::isScored($g) && (!$team || $g['home_team'] === $team || $g['away_team'] === $team));
    usort($games, static fn(array $a, array $b): int => [$a['game_date'], $a['game_time'], $a['court_tid']] <=> [$b['game_date'], $b['game_time'], $b['court_tid']]);
    $on = array_filter($games, static fn(array $g): bool => !$g['canceled']);
    $date = $on ? reset($on)['game_date'] : '';
    $row = fn(array $g): array => $this->gameVars($league, $g) + ['date' => LeagueStorage::formatDate($g['game_date'], 'l, F j')];
    $canceled = array_filter($games, static fn(array $g): bool => (bool) $g['canceled']);
    if (!$on && !$canceled) {
      return NULL;
    }
    return [
      'date' => $date !== '' ? LeagueStorage::formatDate($date, 'l, F j') : '',
      'games' => array_values(array_map($row, array_filter($on, static fn(array $g): bool => $g['game_date'] === $date))),
      'canceled' => array_values(array_map($row, array_slice($canceled, 0, 6))),
      'more' => max(0, count($canceled) - 6),
    ];
  }

  /**
   * One game's variables.
   */
  protected function gameVars(array $league, array $g): array {
    $scored = LeagueStorage::isScored($g);
    $court = $g['court_tid'] ? $this->lists->term($g['court_tid']) : NULL;
    $facility = '';
    if ($court) {
      $parents = $this->entityTypeManager->getStorage('taxonomy_term')->loadParents($court->id());
      $parent = reset($parents);
      $facility = $parent ? (string) $parent->label() : '';
    }
    $address = $g['court_tid'] ? $this->lists->address($g['court_tid']) : '';
    $teams = [];
    foreach (['home' => $g['home_team'], 'away' => $g['away_team']] as $side => $tid) {
      $score = $scored ? $g[$side . '_score'] : NULL;
      $other = $scored ? $g[($side === 'home' ? 'away' : 'home') . '_score'] : NULL;
      $teams[] = [
        'id' => $tid,
        'name' => $league['teams'][$tid]['name'] ?? '',
        'score' => $score,
        'winner' => $scored && $score > $other,
        'tie' => $scored && $score === $other,
      ];
    }
    return [
      'id' => $g['id'],
      'time' => LeagueStorage::formatTime($g['game_time']),
      'datetime' => $g['game_date'] . ($g['game_time'] !== '' ? 'T' . $g['game_time'] : ''),
      'court' => $court ? (string) $court->label() : '',
      'facility' => $facility,
      'map_url' => $address !== '' ? Url::fromUri('https://www.google.com/maps/search/', [
        'query' => ['api' => 1, 'query' => $address],
      ])->toString() : '',
      'teams' => $teams,
      'team_ids' => $g['home_team'] . ' ' . $g['away_team'],
      'scored' => $scored,
      'canceled' => $g['canceled'],
      'note' => $g['note'],
    ];
  }

  /**
   * The Monday of a date's week.
   */
  protected function monday(string $date): \DateTimeImmutable {
    $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
  }

  /**
   * Week range label in AP Style, e.g. "Oct. 6 to 8, 2026" or
   * "Oct. 29 to Nov. 3, 2026".
   */
  protected function range(string $from, string $to): string {
    return ApDate::dateRange($from, $to);
  }

}
