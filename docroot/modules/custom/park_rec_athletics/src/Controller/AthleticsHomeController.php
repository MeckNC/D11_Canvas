<?php

declare(strict_types=1);

namespace Drupal\park_rec_athletics\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\league_schedule\LeagueStorage;

/**
 * Athletics: four big buttons and what needs attention.
 *
 * Made for a recreation admin who is not technical (Mike, Dec. 29, 2026).
 * Everything else is one level down.
 */
class AthleticsHomeController extends ControllerBase {

  /**
   * The page.
   */
  public function page(): array {
    $account = $this->currentUser();
    $admin = $account->hasPermission('administer leagues');
    $today = date('Y-m-d');
    $counts = ['today' => 0, 'canceled' => 0, 'missing' => 0, 'oldest' => NULL];
    $places = [];
    $groups = [];
    $drafts = [];
    $pairs = [];
    $leagues = [];
    if (\Drupal::hasService('league_schedule.storage')) {
      $storage = \Drupal::service('league_schedule.storage');
      $access = \Drupal::service('league_schedule.access');
      $lists = \Drupal::service('park_rec_athletics.lists');
      foreach ($storage->listLeagues(['status' => ['draft', 'published']]) as $row) {
        if (!$access->canScore($row)) {
          continue;
        }
        if ($row['status'] === 'draft') {
          $drafts[] = $row;
        }
        $league = $leagues[$row['id']] = $storage->load($row['id']);
        foreach ($league['games'] as $g) {
          if ($g['game_date'] === $today) {
            $counts['canceled'] += (int) $g['canceled'];
            $counts['today'] += (int) !$g['canceled'];
            $places[$lists->facilityOf($g['court_tid'])] = TRUE;
          }
          elseif (LeagueStorage::isMissing($g, $today)) {
            $counts['missing']++;
            if (!$counts['oldest'] || self::order($league, $g) < self::order(...$counts['oldest'])) {
              $counts['oldest'] = [$league, $g];
            }
          }
        }
        if ($row['status'] === 'published') {
          $key = $row['sport_tid'];
          $groups[$key] ??= ['name' => $lists->label($key), 'leagues' => 0, 'teams' => 0];
          $groups[$key]['leagues']++;
          $groups[$key]['teams'] += $row['team_count'];
        }
      }
      if ($admin) {
        $pairs = \Drupal::service('league_schedule.scheduler')->doubleBookings($leagues, $today);
      }
    }

    $intro = $counts['today']
      ? $this->formatPlural(count($places), '@games today at one place.', '@games today at @count places.', ['@games' => $this->formatPlural($counts['today'], '1 game', '@count games')])
      : $this->t('No games today.');
    if ($counts['canceled']) {
      $intro .= ' ' . $this->formatPlural($counts['canceled'], '1 game today is canceled.', '@count games today are canceled.');
    }
    $build = [
      '#attached' => ['library' => ['park_rec_athletics/home']],
      '#cache' => ['max-age' => 0],
      'intro' => ['#type' => 'html_tag', '#tag' => 'p', '#attributes' => ['class' => ['pra-home__today']], '#value' => SchedulesResultsController::apDate($today) . '. ' . $intro],
    ];

    $buttons = [
      'scores' => ['Enter scores', $counts['missing'] ? $this->formatPlural($counts['missing'], '1 game is waiting', '@count games are waiting') : $this->t("Today's games"), 'park_rec_athletics.schedules_results', []],
      'change' => ['Rainout or change', $this->t('Cancel or move games'), 'league_schedule.change_day', []],
      'season' => ['Start a season', $this->t('Copy a league and change the teams'), 'league_schedule.start_season', []],
      'playoffs' => ['Playoffs', $this->t('Turn the standings into a bracket'), 'league_schedule.playoffs', []],
    ];
    $titles = ['scores' => $this->t('Enter scores'), 'change' => $this->t('Rainout or change'), 'season' => $this->t('Start a season'), 'playoffs' => $this->t('Playoffs')];
    $build['nav'] = ['#type' => 'html_tag', '#tag' => 'nav', '#attributes' => ['class' => ['pra-home__buttons'], 'aria-label' => $this->t('What do you want to do?')]];
    foreach ($buttons as $key => [, $help, $route, $query]) {
      $url = $this->url($route, [], $query);
      if ($url) {
        $build['nav'][$key] = [
          '#type' => 'link',
          '#url' => $url,
          '#title' => [
            'icon' => ['#markup' => self::icon($key), '#allowed_tags' => ['svg', 'path', 'rect']],
            'text' => ['#type' => 'inline_template', '#template' => '<span><strong>{{ title }}</strong><span>{{ help }}</span></span>', '#context' => ['title' => $titles[$key], 'help' => $help]],
          ],
          '#attributes' => ['class' => ['pra-big']],
        ];
      }
    }

    $todo = [];
    if ($counts['missing']) {
      [$league, $g] = $counts['oldest'];
      $todo[] = [
        $this->formatPlural($counts['missing'], '1 game has no score.', '@count games have no score.'),
        $this->t('The oldest is @game.', ['@game' => rtrim($storage->describeGame($league, $g), '.')]),
        $this->t('Enter scores'),
        $this->url('park_rec_athletics.schedules_results', [], ['show' => 'missing']),
      ];
    }
    foreach (array_slice($pairs, 0, 3) as [$a, $b]) {
      $todo[] = [
        $this->t('Two games need the same place at the same time.'),
        $this->t('@place: @a and @b.', [
          '@place' => $lists->place($a['court_tid']),
          '@a' => $storage->describeGame($leagues[$a['league_id']], $a),
          '@b' => rtrim($storage->describeGame($leagues[$b['league_id']], $b), '.'),
        ]),
        $this->t('Move a game'),
        $this->url('league_schedule.game_edit', ['league_schedule_league' => $b['league_id'], 'game' => $b['id']]),
      ];
    }
    if ($drafts && $admin) {
      $todo[] = [
        $this->formatPlural(count($drafts), '1 league is not finished.', '@count leagues are not finished.'),
        $this->t('Visitors cannot see: @names.', ['@names' => implode('; ', array_column(array_slice($drafts, 0, 4), 'name'))]),
        $this->t('Finish'),
        count($drafts) === 1 ? $this->url('league_schedule.schedule', ['league_schedule_league' => $drafts[0]['id']]) : $this->url('league_schedule.list', [], ['status' => 'draft']),
      ];
    }
    $build['todo'] = ['#type' => 'html_tag', '#tag' => 'section', '#attributes' => ['aria-labelledby' => 'pra-todo']];
    $build['todo']['h'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('Needs attention'), '#attributes' => ['id' => 'pra-todo']];
    $build['todo']['list'] = $todo ? ['#type' => 'inline_template', '#template' => '<ul class="pra-todo">{% for t in todo %}<li><span><strong>{{ t.0 }}</strong> {{ t.1 }}</span>{% if t.3 %}<a class="button button--primary" href="{{ t.3 }}">{{ t.2 }}</a>{% endif %}</li>{% endfor %}</ul>', '#context' => ['todo' => $todo]]
      : ['#markup' => '<p>' . $this->t('Nothing. You are all caught up.') . '</p>'];

    if ($groups && $admin) {
      $cards = [];
      foreach ($groups as $tid => $g) {
        $cards[] = [
          'name' => $g['name'],
          'text' => $this->formatPlural($g['leagues'], '1 league', '@count leagues') . ', ' . $this->formatPlural($g['teams'], '1 team', '@count teams'),
          'url' => $this->url('league_schedule.list', [], ['sport' => $tid]),
        ];
      }
      $build['leagues'] = ['#type' => 'inline_template', '#template' => '<section aria-labelledby="pra-now"><h2 id="pra-now">{{ title }}</h2><div class="pra-cards">{% for c in cards %}<a href="{{ c.url }}"><strong>{{ c.name }}</strong><span>{{ c.text }}</span></a>{% endfor %}</div></section>', '#context' => ['title' => $this->t('Leagues playing now'), 'cards' => $cards]];
    }
    $more = [];
    foreach ([
      'league_schedule.list' => $this->t('All leagues'),
      'tournament_bracket.list' => $this->t('All playoff brackets'),
      'league_schedule.scorekeepers' => $this->t('Scorekeepers'),
      'park_rec_athletics.settings' => $this->t('Athletics settings'),
    ] as $route => $label) {
      if ($url = $this->url($route)) {
        $more[] = ['#type' => 'link', '#title' => $label, '#url' => $url];
      }
    }
    if ($more) {
      $build['more'] = ['#theme' => 'item_list', '#title' => $this->t('More'), '#items' => $more, '#attributes' => ['class' => ['pra-more']]];
    }
    return $build;
  }

  /**
   * A link that this person may open, or NULL.
   */
  private function url(string $route, array $parameters = [], array $query = []): ?Url {
    try {
      $url = Url::fromRoute($route, $parameters, $query ? ['query' => $query] : []);
      return $url->access() ? $url : NULL;
    }
    catch (\Exception) {
      return NULL;
    }
  }

  /**
   * The order of the list of games without a score.
   */
  private static function order(array $league, array $g): string {
    return $g['game_date'] . ($g['game_time'] ?: '99:99') . '|' . $league['name'] . '|' . sprintf('%08d', $g['id']);
  }

  private static function icon(string $key): string {
    $paths = [
      'scores' => '<rect x="5" y="10" width="38" height="28" rx="4"/><path d="M24 10v28M14 19v10M31 19h6v10h-6z"/>',
      'change' => '<path d="M14 30a9 9 0 0 1 1-18 12 12 0 0 1 22 4 7 7 0 0 1-2 14z"/><path d="M16 36l-2 6M25 36l-2 6M34 36l-2 6"/>',
      'season' => '<rect x="6" y="9" width="36" height="33" rx="4"/><path d="M6 19h36M15 5v8M33 5v8M24 25v11M18.5 30.5h11"/>',
      'playoffs' => '<path d="M15 7h18v13a9 9 0 0 1-18 0zM15 11H7c0 7 3 11 9 12M33 11h8c0 7-3 11-9 12M24 29v8M15 41h18"/>',
    ];
    return '<svg aria-hidden="true" width="48" height="48" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">' . $paths[$key] . '</svg>';
  }

}
