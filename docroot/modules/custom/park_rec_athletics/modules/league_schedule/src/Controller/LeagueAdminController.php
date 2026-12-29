<?php

declare(strict_types=1);

namespace Drupal\league_schedule\Controller;

use Drupal\Component\Utility\Tags;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\league_schedule\ApDate;
use Drupal\league_schedule\Form\LeagueStatusForm;
use Drupal\league_schedule\Icons;
use Drupal\league_schedule\LeagueAccess;
use Drupal\league_schedule\LeagueRenderer;
use Drupal\league_schedule\LeagueStorage;
use Drupal\league_schedule\Scheduler;
use Drupal\league_schedule\Season;
use Drupal\park_rec_athletics\AthleticsLists;
use Drupal\park_rec_athletics\ScorekeeperAccess;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Admin pages: league list, schedule, games to score, standings, log.
 */
class LeagueAdminController extends ControllerBase {

  public function __construct(
    protected LeagueStorage $storage,
    protected LeagueAccess $access,
    protected Scheduler $scheduler,
    protected LeagueRenderer $renderer,
    protected AthleticsLists $lists,
    protected ScorekeeperAccess $scorekeeperAccess,
    protected DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('league_schedule.storage'),
      $container->get('league_schedule.access'),
      $container->get('league_schedule.scheduler'),
      $container->get('league_schedule.renderer'),
      $container->get('park_rec_athletics.lists'),
      $container->get('park_rec_athletics.scorekeeper_access'),
      $container->get('date.formatter'),
    );
  }

  /**
   * Page title: the league name.
   */
  public function title(array $league_schedule_league): string {
    return $league_schedule_league['name'];
  }

  /**
   * League list.
   */
  public function list(Request $request): array {
    $view = $request->query->get('view') === 'archived' ? 'archived' : 'active';
    $f = [
      'sport' => (int) $request->query->get('sport', 0),
      'age_group' => (int) $request->query->get('age_group', 0),
      'region' => (int) $request->query->get('region', 0),
      'season' => (int) $request->query->get('season', 0),
    ];
    $status = (string) $request->query->get('status', '');
    $statuses = LeagueStorage::statusLabels();
    $all = $this->storage->listLeagues(['archived' => 'all']);
    $counts = ['active' => 0, 'archived' => 0];
    foreach ($all as $league) {
      $counts[$league['archived'] ? 'archived' : 'active']++;
    }
    $rows = [];
    foreach ($all as $league) {
      if (($view === 'archived') !== (bool) $league['archived']) {
        continue;
      }
      $regions = $this->lists->regionsFor($league['courts']);
      if (($status !== '' && $league['status'] !== $status)
        || ($f['sport'] && $league['sport_tid'] !== $f['sport'])
        || ($f['age_group'] && $league['age_group_tid'] !== $f['age_group'])
        || ($f['season'] && $league['season_tid'] !== $f['season'])
        || ($f['region'] && !isset($regions[$f['region']]))) {
        continue;
      }
      $p = ['league_schedule_league' => $league['id']];
      $name = $league['name'];
      $ops = [
        'edit' => ['title' => $this->t('Details'), 'url' => Url::fromRoute('league_schedule.edit', $p)],
        'schedule' => ['title' => $this->t('Schedule'), 'url' => Url::fromRoute('league_schedule.schedule', $p)],
      ];
      if ($league['archived']) {
        $ops['restore'] = ['title' => $this->t('Restore'), 'url' => Url::fromRoute('league_schedule.restore', $p)];
      }
      else {
        $ops['next'] = ['title' => $this->t('Copy to next season'), 'url' => Url::fromRoute('league_schedule.start_season', [], ['query' => ['league' => $league['id']]])];
        $ops['archive'] = ['title' => $this->t('Archive'), 'url' => Url::fromRoute('league_schedule.archive', $p)];
      }
      $ops['delete'] = ['title' => $this->t('Delete'), 'url' => Url::fromRoute('league_schedule.delete', $p)];
      $ops = array_filter($ops, static fn(array $op): bool => $op['url']->access());
      foreach ($ops as &$op) {
        $op['attributes']['aria-label'] = $op['title'] . ': ' . $name;
      }
      unset($op);
      $row = [
        ['data' => ['#type' => 'link', '#title' => $name, '#url' => $ops['schedule']['url']]],
        $this->lists->label($league['sport_tid']),
        $this->lists->label($league['age_group_tid']),
        $regions ? implode(', ', $regions) : $this->t('Not set'),
        $this->lists->label($league['season_tid']),
        $league['team_count'],
        $this->t('@s of @n scored', ['@s' => $league['scored_count'], '@n' => $league['game_count']]),
      ];
      if ($view === 'active') {
        $row[] = $statuses[$league['status']] ?? $league['status'];
      }
      else {
        $row[] = ApDate::date($league['archived'], FALSE, TRUE, date_default_timezone_get());
      }
      $row[] = ['data' => ['#type' => 'operations', '#links' => $ops]];
      $rows[] = $row;
    }
    $here = fn(array $q) => Url::fromRoute('league_schedule.list', [], ['query' => array_filter($q)]);
    $tab = function (string $key, $label) use ($view, $counts, $here) {
      $attrs = ['class' => ['ls-tab']];
      if ($key === $view) {
        $attrs['aria-current'] = 'page';
        $attrs['class'][] = 'is-active';
      }
      return [
        '#type' => 'link',
        '#title' => $this->t('@label (@n)', ['@label' => $label, '@n' => $counts[$key]]),
        '#url' => $here(['view' => $key === 'archived' ? 'archived' : NULL]),
        '#attributes' => $attrs,
      ];
    };
    $build['tabs'] = [
      '#type' => 'html_tag',
      '#tag' => 'nav',
      '#attributes' => ['class' => ['ls-tabs'], 'aria-label' => $this->t('League lists')],
      'list' => [
        '#theme' => 'item_list',
        '#items' => [$tab('active', $this->t('Active')), $tab('archived', $this->t('Archived'))],
      ],
    ];
    $build['help'] = [
      '#markup' => '<p>' . ($view === 'archived'
        ? $this->t('Archived leagues and their playoffs are hidden from the public. Data is kept. Restore a league to bring it back with its playoffs.')
        : $this->t('Leagues in progress, in draft or with the season over. Archive a league to hide it and its playoffs from the public.')) . '</p>',
    ];
    $select = function (string $name, $label, array $options) use ($f) {
      return [
        '#type' => 'select',
        '#title' => $label,
        '#options' => ['' => $this->t('- Any -')] + $options,
        '#value' => $f[$name] ?: '',
        '#name' => $name,
        '#id' => 'ls-f-' . str_replace('_', '-', $name),
      ];
    };
    $build['filters'] = [
      '#type' => 'html_tag',
      '#tag' => 'form',
      '#attributes' => ['method' => 'get', 'class' => ['ls-filters'], 'role' => 'search', 'aria-label' => $this->t('Filter leagues')],
      'view' => ['#type' => 'hidden', '#value' => $view === 'archived' ? 'archived' : '', '#name' => 'view', '#access' => $view === 'archived'],
      'sport' => $select('sport', $this->t('Sport'), $this->lists->options(AthleticsLists::SPORT)),
      'age_group' => $select('age_group', $this->t('Age group'), $this->lists->options(AthleticsLists::AGE_GROUP)),
      'region' => $select('region', $this->t('Region'), $this->lists->options(AthleticsLists::REGION)),
      'season' => $select('season', $this->t('Season'), $this->lists->options(AthleticsLists::SEASON)),
      'actions' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['ls-filters__actions']],
        'submit' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#attributes' => ['type' => 'submit', 'class' => ['button', 'usa-button']],
          '#value' => $this->t('Filter'),
        ],
        'reset' => [
          '#type' => 'link',
          '#title' => $this->t('Reset'),
          '#url' => $here(['view' => $view === 'archived' ? 'archived' : NULL]),
          '#attributes' => ['class' => ['button', 'usa-button', 'usa-button--outline']],
        ],
      ],
    ];
    $header = [
      $this->t('League'),
      $this->t('Sport'),
      $this->t('Age group'),
      $this->t('Region'),
      $this->t('Season'),
      $this->t('Teams'),
      $this->t('Games'),
      $view === 'active' ? $this->t('Status') : $this->t('Archived'),
      $this->t('Actions'),
    ];
    $caption = $view === 'archived' ? $this->t('Archived leagues') : $this->t('Active leagues');
    $build['table'] = [
      '#type' => 'table',
      '#caption' => $caption,
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $view === 'archived' ? $this->t('No archived leagues match.') : $this->t('No leagues match. Use "Create new league" to add one.'),
      '#attached' => ['library' => ['league_schedule/admin']],
      '#prefix' => '<div class="ls-table-scroll" role="region" tabindex="0" aria-label="' . $this->t('@caption (scrolls sideways)', ['@caption' => $caption]) . '">',
      '#suffix' => '</div>',
    ];
    $build['links'] = [
      '#theme' => 'item_list',
      '#items' => array_filter([
        ['#type' => 'link', '#title' => $this->t('Enter scores'), '#url' => Url::fromRoute('park_rec_athletics.schedules_results')],
        ['#type' => 'link', '#title' => $this->t('Scorekeepers (leagues and tournaments)'), '#url' => Url::fromRoute('league_schedule.scorekeepers')],
      ]),
      '#attributes' => ['class' => ['ls-admin-links']],
    ];
    $build['#cache'] = ['tags' => ['league_schedule_list', 'taxonomy_term_list'], 'contexts' => ['user', 'url.query_args']];
    return $build;
  }

  /**
   * Old "Games to score" page: now part of Athletics > Schedules & results.
   */
  public function scoresRedirect(Request $request): \Symfony\Component\HttpFoundation\RedirectResponse {
    $query = $request->query->get('date') ? ['date' => (string) $request->query->get('date')] : [];
    return new \Drupal\Core\Routing\TrustedRedirectResponse(Url::fromRoute('park_rec_athletics.schedules_results', [], ['query' => $query])->setAbsolute()->toString(), 301);
  }

  /**
   * Tournaments tab: tournaments seeded from this league, and seeding.
   */
  public function tournaments(array $league_schedule_league): array {
    $league = $league_schedule_league;
    $build = ['#attached' => ['library' => ['league_schedule/admin']], '#cache' => ['max-age' => 0]];
    $build['help'] = [
      '#markup' => '<p>' . $this->t('The brackets made from this league. They are archived and restored with the league.') . '</p>',
    ];
    $rows = [];
    $labels = ['upcoming' => $this->t('Upcoming'), 'in_progress' => $this->t('In progress'), 'finished' => $this->t('Finished')];
    foreach ($this->storage->leagueTournaments($league['id']) as $t) {
      $status = (int) $t['archived'] ? $this->t('Archived with league') : ($labels[$t['status']] ?? $t['status']);
      $rows[] = [
        ['data' => ['#type' => 'link', '#title' => $t['name'], '#url' => Url::fromRoute('tournament_bracket.games', ['tournament' => $t['id']])]],
        $status,
      ];
    }
    $build['table'] = [
      '#type' => 'table',
      '#caption' => $this->t('Playoff brackets'),
      '#header' => [$this->t('Bracket'), $this->t('Status')],
      '#rows' => $rows,
      '#empty' => $this->t('No bracket yet.'),
    ];
    $build['links'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['ls-actions']],
      'seed' => [
        '#type' => 'link',
        '#title' => $this->t('Make the bracket'),
        '#url' => Url::fromRoute('league_schedule.seed', ['league_schedule_league' => $league['id']]),
        '#attributes' => ['class' => ['usa-button', 'button', 'button--primary']],
        '#access' => $this->access->canSeed() && !$league['archived'],
      ],
      'standings' => [
        '#type' => 'link',
        '#title' => $this->t('Standings preview'),
        '#url' => Url::fromRoute('league_schedule.standings_admin', ['league_schedule_league' => $league['id']]),
        '#attributes' => ['class' => ['usa-button', 'usa-button--outline', 'button']],
      ],
    ];
    return $build;
  }

  /**
   * Playoffs: every league that can be turned into a bracket.
   */
  public function playoffs(): array {
    $brackets = [];
    $rows = [];
    foreach ($this->storage->listLeagues(['status' => ['published', 'completed']]) as $row) {
      if ($row['team_count'] < 2 || !$row['game_count']) {
        continue;
      }
      $league = $this->storage->load($row['id']);
      $open = count(array_filter($league['games'], static fn(array $g): bool => !LeagueStorage::isScored($g) && !$g['canceled']));
      $links = [];
      foreach ($this->storage->leagueTournaments($row['id']) as $t) {
        if (!(int) $t['archived']) {
          $links[] = ['name' => $t['name'], 'url' => Url::fromRoute('tournament_bracket.games', ['tournament' => $t['id']])];
        }
      }
      $rows[] = [
        'open' => $open,
        'name' => $row['name'],
        'text' => $open ? $this->formatPlural($open, '1 game is left to play.', '@count games are left to play.') : $this->t('All games are played.'),
        'brackets' => $links,
        'url' => Url::fromRoute('league_schedule.seed', ['league_schedule_league' => $row['id']]),
      ];
    }
    usort($rows, static fn(array $a, array $b): int => [$a['open'] > 0, (bool) $a['brackets'], $a['open'], $a['name']] <=> [$b['open'] > 0, (bool) $b['brackets'], $b['open'], $b['name']]);
    return [
      '#attached' => ['library' => ['park_rec_athletics/home']],
      '#cache' => ['max-age' => 0],
      'intro' => ['#markup' => '<p>' . $this->t('Pick a league. Its standings become the bracket: first place is seed 1. Leagues that are done playing come first. To make a bracket again, open the league and its Playoffs tab.') . '</p>'],
      'list' => $rows ? ['#type' => 'inline_template', '#template' => '<ul class="pra-todo">{% for r in rows %}<li><span><strong>{{ r.name }}</strong><br>{{ r.text }}{% for b in r.brackets %} {{ has }} <a href="{{ b.url }}">{{ b.name }}</a>.{% endfor %}</span>{% if r.brackets %}<a class="button" href="{{ r.brackets.0.url }}" aria-label="{{ open }}: {{ r.name }}">{{ open }}</a>{% else %}<a class="button{{ r.open ? "" : " button--primary" }}" href="{{ r.url }}" aria-label="{{ make }}: {{ r.name }}">{{ make }}</a>{% endif %}</li>{% endfor %}</ul>', '#context' => ['rows' => $rows, 'has' => $this->t('Bracket:'), 'make' => $this->t('Make the bracket'), 'open' => $this->t('Open the bracket')]]
        : ['#markup' => '<p>' . $this->t('No league has a schedule yet.') . '</p>'],
    ];
  }

  /**
   * One league's games with score, edit and conflict status.
   */
  public function schedule(array $league_schedule_league): array {
    $league = $league_schedule_league;
    $admin = $this->access->isAdmin();
    $canEdit = $this->access->canEditSchedule($league);
    $build = ['#attached' => ['library' => array_merge(['league_schedule/admin'], Icons::libraries())]];
    $build['summary'] = [
      '#theme' => 'item_list',
      '#items' => [
        $this->t('Sport: @s', ['@s' => $this->lists->label($league['sport_tid']) ?: '—']),
        $this->t('Age group: @a', ['@a' => $this->lists->label($league['age_group_tid']) ?: '—']),
        $this->t('Season: @s', ['@s' => $this->lists->label($league['season_tid']) ?: '—']),
        $this->t('Region: @r', ['@r' => implode(', ', $this->lists->regionsFor($league['courts'])) ?: $this->t('Not set')]),
        $this->t('Status: @s', ['@s' => LeagueStorage::statusLabels()[$league['status']] ?? $league['status']]),
      ],
      '#attributes' => ['class' => ['ls-summary']],
    ];
    if ($league['archived']) {
      $build['archived'] = [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['messages', 'messages--warning'], 'role' => 'status'],
        'text' => ['#markup' => $this->t('Archived on @date. This league and its playoffs are hidden from the public.', ['@date' => ApDate::date($league['archived'], FALSE, TRUE, date_default_timezone_get())])],
        'restore' => [
          '#type' => 'link',
          '#title' => $this->t('Restore league'),
          '#url' => Url::fromRoute('league_schedule.restore', ['league_schedule_league' => $league['id']]),
          '#attributes' => ['class' => ['usa-button', 'button']],
          '#prefix' => ' ',
          '#access' => $admin,
        ],
      ];
    }
    if ($admin) {
      $build['status'] = $this->formBuilder()->getForm(LeagueStatusForm::class, $league);
      $build['actions'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['ls-actions']],
        'change' => [
          '#type' => 'link',
          '#title' => $this->t('Rainout or change'),
          '#url' => Url::fromRoute('league_schedule.change_day', [], ['query' => ['league' => $league['id']]]),
          '#attributes' => ['class' => ['usa-button', 'button']],
          '#access' => $league['games'] && $league['status'] !== 'completed' && !$league['archived'],
        ],
        'next' => [
          '#type' => 'link',
          '#title' => $this->t('Copy to next season'),
          '#url' => Url::fromRoute('league_schedule.start_season', [], ['query' => ['league' => $league['id']]]),
          '#attributes' => ['class' => ['usa-button', 'usa-button--outline', 'button']],
        ],
        'build' => [
          '#type' => 'link',
          '#title' => $this->t('Build schedule automatically'),
          '#url' => Url::fromRoute('league_schedule.build', ['league_schedule_league' => $league['id']]),
          '#attributes' => ['class' => ['usa-button', 'button', ...($league['games'] ? [] : ['button--primary'])]],
        ],
        'add' => [
          '#type' => 'link',
          '#title' => $this->t('Add a game by hand'),
          '#url' => Url::fromRoute('league_schedule.game_add', ['league_schedule_league' => $league['id']]),
          '#attributes' => ['class' => ['usa-button', 'usa-button--outline', 'button']],
        ],
        'public' => [
          '#type' => 'link',
          '#title' => $this->t('View public page'),
          '#url' => Url::fromRoute('league_schedule.public', ['league_schedule_league' => $league['id']]),
          '#attributes' => ['class' => ['usa-button', 'usa-button--outline', 'button']],
        ],
      ];
    }

    $conflicts = $this->scheduler->conflicts($league, array_values($league['games']));
    $flagged = [];
    foreach ($conflicts as $c) {
      foreach ($c['games'] as $gid) {
        $flagged[$gid][] = $c['message'];
      }
    }
    // A season name that does not match the first day of games.
    $dates = array_filter(array_column($league['games'], 'game_date'));
    $season = $this->lists->label($league['season_tid']);
    if ($dates && !Season::fits($season, min($dates))) {
      $conflicts[] = ['type' => 'warning', 'games' => [], 'message' => (string) $this->t('The season is @season, but the first game is on @day. Change the season on the Details tab.', ['@season' => $season, '@day' => LeagueStorage::formatDate(min($dates))])];
    }
    $build['conflicts'] = $conflicts ? [
      '#theme' => 'item_list',
      '#title' => $this->formatPlural(count($conflicts), '1 schedule problem', '@count schedule problems'),
      '#items' => array_map(fn($c) => $c['type'] === 'error' ? $this->t('Conflict: @message', ['@message' => $c['message']]) : $this->t('Check: @message', ['@message' => $c['message']]), $conflicts),
      '#attributes' => ['class' => ['ls-conflicts', 'messages', 'messages--warning']],
      '#wrapper_attributes' => ['role' => 'status'],
    ] : [
      '#markup' => '<p class="ls-ok" role="status">' . Icons::markup('check') . ' ' . $this->t('No conflicts: no team or place is double-booked.') . '</p>',
    ];

    $rows = [];
    foreach ($league['games'] as $g) {
      $ops = [];
      $off = $g['canceled'] && !LeagueStorage::isScored($g);
      // A canceled game has no score to enter until it is back on.
      if (!$off) {
        $ops['score'] = [
          'title' => LeagueStorage::isScored($g) ? $this->t('Correct score') : $this->t('Enter score'),
          'url' => Url::fromRoute('league_schedule.score', ['league_schedule_league' => $league['id'], 'game' => $g['id']]),
        ];
      }
      if ($canEdit) {
        $ops['edit'] = [
          'title' => $off ? $this->t('Put back on or move') : $this->t('Move game'),
          'url' => Url::fromRoute('league_schedule.game_edit', [
            'league_schedule_league' => $league['id'],
            'game' => $g['id'],
          ]),
        ];
      }
      $score = LeagueStorage::isScored($g) ? $g['home_score'] . '–' . $g['away_score'] : ($off ? '' : $this->t('Not scored'));
      $rows[] = [
        'data' => [
          ['data' => LeagueStorage::formatDate($g['game_date']), 'data-label' => $this->t('Date')],
          ['data' => ['#type' => 'inline_template', '#template' => '{{ time }}{% if off %} <strong class="ls-off">{{ off }}</strong>{% endif %}', '#context' => ['time' => LeagueStorage::formatTime($g['game_time']), 'off' => $off ? $this->t('Canceled') : '']], 'data-label' => $this->t('Time')],
          ['data' => $g['court_tid'] ? $this->lists->place($g['court_tid']) : $this->t('Not set'), 'data-label' => $this->t('Place')],
          ['data' => $this->storage->teamName($league, $g['home_team']), 'data-label' => $this->t('Home')],
          ['data' => $this->storage->teamName($league, $g['away_team']), 'data-label' => $this->t('Away')],
          ['data' => $score, 'data-label' => $this->t('Score'), 'class' => $off ? ['ls-empty'] : []],
          ['data' => isset($flagged[$g['id']]) ? implode(' ', array_unique($flagged[$g['id']])) : '', 'data-label' => $this->t('Problems'), 'class' => isset($flagged[$g['id']]) ? [] : ['ls-empty']],
          ['data' => ['#type' => 'inline_template', '#template' => '<div class="ls-game-links">{% for o in ops %}<a class="button button--small" href="{{ o.url }}" aria-label="{{ o.title }}: {{ game }}">{{ o.title }}</a>{% endfor %}</div>', '#context' => ['ops' => $ops, 'game' => $this->storage->describeGame($league, $g)]]],
        ],
        'class' => isset($flagged[$g['id']]) ? ['ls-row--conflict'] : [],
      ];
    }
    $build['games'] = [
      '#type' => 'table',
      '#caption' => $this->t('Games (@n)', ['@n' => count($rows)]),
      '#header' => [
        $this->t('Date'),
        $this->t('Time'),
        $this->t('Place'),
        $this->t('Home'),
        $this->t('Away'),
        $this->t('Score (home–away)'),
        $this->t('Problems'),
        $this->t('Actions'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No games yet. Build the schedule automatically or add games by hand.'),
      '#attributes' => ['class' => ['ls-admin-games']],
    ];
    $build['#cache'] = ['tags' => LeagueStorage::cacheTags($league['id']), 'contexts' => ['user'], 'max-age' => 0];
    return $build;
  }

  /**
   * Games to score: today's and earlier unscored games in allowed leagues.
   */
  public function scores(): array {
    $today = date('Y-m-d');
    $rows = [];
    foreach ($this->storage->listLeagues(['status' => ['draft', 'published']]) as $item) {
      if (!$this->access->canScore($item)) {
        continue;
      }
      $league = $this->storage->load($item['id']);
      foreach ($league['games'] as $g) {
        $due = $g['game_date'] !== '' && $g['game_date'] <= $today;
        if (!$due || ($g['game_date'] < $today && LeagueStorage::isScored($g))) {
          continue;
        }
        $rows[] = [
          'sort' => $g['game_date'] . $g['game_time'],
          'row' => [
            $league['name'],
            $g['game_date'] === $today ? $this->t('Today') : LeagueStorage::formatDate($g['game_date']),
            LeagueStorage::formatTime($g['game_time']),
            $g['court_tid'] ? $this->lists->label($g['court_tid']) : '',
            $this->storage->describeGame($league, $g),
            LeagueStorage::isScored($g) ? $g['home_score'] . '–' . $g['away_score'] : $this->t('Not scored'),
            ['data' => [
              '#type' => 'link',
              '#title' => LeagueStorage::isScored($g) ? $this->t('Correct score') : $this->t('Enter score'),
              '#url' => Url::fromRoute('league_schedule.score', [
                'league_schedule_league' => $league['id'],
                'game' => $g['id'],
              ]),
              '#attributes' => ['class' => ['usa-button', 'button', 'button--small']],
            ],
            ],
          ],
        ];
      }
    }
    usort($rows, static fn($a, $b) => strcmp($b['sort'], $a['sort']));
    return [
      'intro' => ['#markup' => '<p>' . $this->t("Today's games and earlier games still waiting for a score, in the leagues you can score.") . '</p>'],
      'table' => [
        '#type' => 'table',
        '#caption' => $this->t('Games to score'),
        '#header' => [
          $this->t('League'),
          $this->t('Date'),
          $this->t('Time'),
          $this->t('Place'),
          $this->t('Game'),
          $this->t('Score'),
          $this->t('Action'),
        ],
        '#rows' => array_column($rows, 'row'),
        '#empty' => $this->t('Nothing to score right now.'),
      ],
      '#attached' => ['library' => ['league_schedule/admin']],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Scorekeepers and their sport/age-group limits (shared with tournaments).
   */
  public function scorekeepers(): array {
    $uids = $this->entityTypeManager()->getStorage('user')->getQuery()->accessCheck(FALSE)
      ->condition('roles', ScorekeeperAccess::ROLE)->sort('name')->execute();
    $rows = [];
    foreach ($this->entityTypeManager()->getStorage('user')->loadMultiple($uids) as $user) {
      $limits = $this->scorekeeperAccess->limits((int) $user->id());
      if ($limits['all']) {
        $scope = $this->t('All sports and age groups');
      }
      elseif (!$limits['sports'] || !$limits['age_groups']) {
        $scope = $this->t('No leagues yet (no limits set)');
      }
      else {
        $scope = $this->t('Sports: @s. Age groups: @a.', [
          '@s' => implode(', ', array_map(fn($t) => $this->lists->label($t), $limits['sports'])),
          '@a' => implode(', ', array_map(fn($t) => $this->lists->label($t), $limits['age_groups'])),
        ]);
      }
      $rows[] = [
        $user->getDisplayName(),
        $scope,
        [
          'data' => [
            '#type' => 'link',
            '#title' => $this->t('Edit limits<span class="visually-hidden"> for @name</span>', ['@name' => $user->getDisplayName()]),
            '#url' => Url::fromRoute('league_schedule.scorekeeper_edit', ['user' => $user->id()]),
          ],
        ],
      ];
    }
    return [
      'intro' => ['#markup' => '<p>' . $this->t('People with the "Parks & Rec scorekeeper" role. One set of limits covers leagues and tournaments. Add the role to a person on their account page.') . '</p>'],
      'table' => [
        '#type' => 'table',
        '#caption' => $this->t('Scorekeepers'),
        '#header' => [$this->t('Person'), $this->t('Can score'), $this->t('Action')],
        '#rows' => $rows,
        '#empty' => $this->t('Nobody has the scorekeeper role yet.'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Admin standings view.
   */
  public function standings(array $league_schedule_league): array {
    $league = $league_schedule_league;
    $build['standings'] = $this->renderer->build($league, [
      'display' => 'standings',
      'heading_level' => 'h2',
      'heading_text' => $this->t('Standings preview'),
    ], $league['status'] === 'draft');
    if ($this->access->canSeed()) {
      $build['seed'] = [
        '#type' => 'link',
        '#title' => $this->t('Make the bracket'),
        '#url' => Url::fromRoute('league_schedule.seed', ['league_schedule_league' => $league['id']]),
        '#attributes' => ['class' => ['usa-button', 'button', 'button--primary']],
      ];
    }
    $build['#attached']['library'][] = 'league_schedule/admin';
    $build['#cache'] = ['max-age' => 0];
    return $build;
  }

  /**
   * Change log.
   */
  public function log(array $league_schedule_league, Request $request): array {
    $league = $league_schedule_league;
    $types = [
      '' => $this->t('All changes'),
      'setup' => $this->t('League setup'),
      'teams' => $this->t('Teams'),
      'schedule' => $this->t('Schedule builds'),
      'game' => $this->t('Game changes'),
      'score' => $this->t('Scores'),
      'publish' => $this->t('Status'),
      'seeding' => $this->t('Playoff bracket'),
      'archive' => $this->t('Archive and restore'),
    ];
    $type = (string) $request->query->get('type', '');
    $type = isset($types[$type]) ? $type : '';
    $users = [];
    $rows = [];
    foreach ($this->storage->logRows($league['id'], ['type' => $type]) as $row) {
      $uid = (int) $row['uid'];
      if (!isset($users[$uid])) {
        $account = $this->entityTypeManager()->getStorage('user')->load($uid);
        $users[$uid] = $account ? $account->getDisplayName() : $this->t('Unknown');
      }
      $changes = array_map(fn($c) => $this->t('@label: @old → @new', [
        '@label' => $c['label'],
        '@old' => $c['old'] !== '' ? $c['old'] : $this->t('(none)'),
        '@new' => $c['new'] !== '' ? $c['new'] : $this->t('(none)'),
      ]), $row['changes']);
      $rows[] = [
        ApDate::dateTime((int) $row['created'], FALSE, date_default_timezone_get()),
        $users[$uid],
        $types[$row['type']] ?? $row['type'],
        [
          'data' => [
            '#markup' => '',
            'summary' => ['#plain_text' => $row['summary']],
            'list' => $changes ? ['#theme' => 'item_list', '#items' => $changes] : [],
          ],
        ],
      ];
    }
    $build['filter'] = [
      '#type' => 'html_tag',
      '#tag' => 'form',
      '#attributes' => ['method' => 'get', 'class' => ['ls-log-filter']],
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'label',
        '#value' => $this->t('Show'),
        '#attributes' => ['for' => 'ls-log-type'],
      ],
      'select' => [
        '#type' => 'html_tag',
        '#tag' => 'select',
        '#attributes' => ['id' => 'ls-log-type', 'name' => 'type', 'class' => ['form-select']],
      ],
      'submit' => [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#value' => $this->t('Filter'),
        '#attributes' => ['type' => 'submit', 'class' => ['usa-button', 'button']],
      ],
    ];
    foreach ($types as $key => $label) {
      $build['filter']['select'][$key] = [
        '#type' => 'html_tag',
        '#tag' => 'option',
        '#value' => $label,
        '#attributes' => ['value' => $key] + ($key === $type ? ['selected' => 'selected'] : []),
      ];
    }
    $build['table'] = [
      '#type' => 'table',
      '#caption' => $this->t('Change log for @league', ['@league' => $league['name']]),
      '#header' => [$this->t('When'), $this->t('Who'), $this->t('Type'), $this->t('What changed')],
      '#rows' => $rows,
      '#empty' => $this->t('No changes yet.'),
    ];
    $build['#attached']['library'][] = 'league_schedule/admin';
    $build['#cache'] = ['max-age' => 0];
    return $build;
  }

  /**
   * League autocomplete for the block form: "Name (ID)".
   */
  public function autocomplete(Request $request): JsonResponse {
    $typed = mb_strtolower(Tags::explode((string) $request->query->get('q'))[0] ?? '');
    $out = [];
    foreach ($this->storage->listLeagues() as $league) {
      if ($typed === '' || str_contains(mb_strtolower($league['name']), $typed)) {
        $label = $league['name'] . ' (' . $league['id'] . ')';
        $out[] = [
          'value' => $label,
          'label' => $label . ($league['status'] === 'draft' ? ' — ' . $this->t('draft') : ''),
        ];
      }
      if (count($out) >= 15) {
        break;
      }
    }
    return new JsonResponse($out);
  }

}
