<?php

declare(strict_types=1);

namespace Drupal\tournament_bracket\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Database\Query\TableSortExtender;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Link;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\park_rec_athletics\AthleticsLists;
use Drupal\tournament_bracket\Bracket;
use Drupal\tournament_bracket\BracketRenderer;
use Drupal\tournament_bracket\Icons;
use Drupal\tournament_bracket\TournamentAccess;
use Drupal\tournament_bracket\TournamentStorage;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Drupal\tournament_bracket\ApDate;

/**
 * Admin pages: tournament list, games overview, scorekeepers, autocomplete.
 */
class TournamentAdminController extends ControllerBase {

  /**
   * Tournaments per page in the admin list.
   */
  public const PER_PAGE = 50;

  public function __construct(
    protected TournamentStorage $storage,
    protected TournamentAccess $access,
    protected BracketRenderer $renderer,
    protected Connection $database,
    protected DateFormatterInterface $dateFormatter,
    protected AthleticsLists $lists,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('tournament_bracket.storage'),
      $container->get('tournament_bracket.access'),
      $container->get('tournament_bracket.renderer'),
      $container->get('database'),
      $container->get('date.formatter'),
      $container->get('park_rec_athletics.lists'),
    );
  }

  /**
   * Status labels.
   *
   * @return array<string, string>
   *   Status key => label.
   */
  public static function statusOptions(): array {
    return [
      'upcoming' => (string) t('Upcoming'),
      'in_progress' => (string) t('In progress'),
      'finished' => (string) t('Finished'),
    ];
  }

  /**
   * A status tag (text plus a dot, not color alone).
   */
  public static function statusTag(string $status): array {
    $labels = self::statusOptions() + [
      'archived' => t('Archived'),
      'archived_with_league' => t('Archived with league'),
    ];
    return [
      '#type' => 'html_tag',
      '#tag' => 'span',
      '#attributes' => ['class' => ['tb-tag', 'tb-tag--' . Html::getClass($status)]],
      '#value' => Html::escape($labels[$status] ?? $status),
    ];
  }

  /**
   * Archive or Restore links for one list row.
   *
   * League tournaments archive only with their league; stand-alone ones can
   * be archived once finished.
   */
  protected function archiveOps(object $row): array {
    if (!isset($row->archived)) {
      return [];
    }
    $p = ['tournament' => $row->id];
    if ((int) $row->league_id) {
      if ((int) $row->archived && \Drupal::service('router.route_provider')->getRoutesByNames(['league_schedule.restore'])) {
        return ['restore_league' => [
          'title' => $this->t('Restore its league'),
          'url' => Url::fromRoute('league_schedule.restore', ['league_schedule_league' => $row->league_id]),
        ]];
      }
      return [];
    }
    if ((int) $row->archived) {
      return ['restore' => ['title' => $this->t('Restore'), 'url' => Url::fromRoute('tournament_bracket.restore', $p)]];
    }
    if ($row->status === 'finished') {
      return ['archive' => ['title' => $this->t('Archive'), 'url' => Url::fromRoute('tournament_bracket.archive', $p)]];
    }
    return [];
  }

  /**
   * Loads a tournament or throws 404.
   */
  protected function loadOr404($id): array {
    $t = $this->storage->load((int) $id);
    if (!$t) {
      throw new NotFoundHttpException();
    }
    return $t;
  }

  /**
   * Access: games overview.
   */
  public function accessScore(AccountInterface $account, $tournament): AccessResultInterface {
    $t = $this->storage->load((int) $tournament);
    if (!$t) {
      return AccessResult::neutral();
    }
    return AccessResult::allowedIf($this->access->canScore($account, $t) || $this->access->canViewLog($account, $t))
      ->cachePerUser()
      ->addCacheTags(TournamentStorage::cacheTags($t['id']));
  }

  /**
   * Access: score one game.
   */
  public function accessGame(AccountInterface $account, $tournament, $game): AccessResultInterface {
    $t = $this->storage->load((int) $tournament);
    if (!$t || !isset($t['games'][(int) $game])) {
      return AccessResult::neutral();
    }
    return AccessResult::allowedIf($this->access->canScore($account, $t))
      ->cachePerUser()
      ->addCacheTags(TournamentStorage::cacheTags($t['id']));
  }

  /**
   * Access: change log.
   */
  public function accessLog(AccountInterface $account, $tournament): AccessResultInterface {
    $t = $this->storage->load((int) $tournament);
    if (!$t) {
      return AccessResult::neutral();
    }
    return AccessResult::allowedIf($this->access->canViewLog($account, $t))
      ->cachePerUser()
      ->addCacheTags(TournamentStorage::cacheTags($t['id']));
  }

  /**
   * Access: block autocomplete (people who can place blocks).
   */
  public function accessAutocomplete(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIfHasPermissions($account, [
      'administer tournaments',
      'administer blocks',
      'configure any layout',
      'configure editable bundle_type node layout overrides',
    ], 'OR');
  }

  /**
   * Title callback: games overview.
   */
  public function gamesTitle($tournament): string {
    $t = $this->storage->load((int) $tournament);
    return $t ? $t['name'] : '';
  }

  /**
   * Title callback: edit.
   */
  public function editTitle($tournament): string {
    $t = $this->storage->load((int) $tournament);
    return $t ? (string) $this->t('Edit @name', ['@name' => $t['name']]) : '';
  }

  /**
   * The admin tournament list with filters, search, sort and pager.
   */
  public function list(Request $request): array {
    $filters = [
      'q' => trim((string) $request->query->get('q', '')),
      'sport' => (int) $request->query->get('sport', 0),
      'age_group' => (int) $request->query->get('age_group', 0),
      'season' => (int) $request->query->get('season', 0),
      'status' => (string) $request->query->get('status', ''),
    ];
    $view = $request->query->get('view') === 'archived' ? 'archived' : 'active';
    $hasArchive = $this->storage->hasArchive();
    // Filter choices: published terms plus retired ones still on a record.
    $used = function (string $column): array {
      return array_map('intval', $this->database->select(TournamentStorage::T_TOURNAMENT, 't')
        ->fields('t', [$column])
        ->condition($column, 0, '>')
        ->distinct()
        ->execute()
        ->fetchCol());
    };
    $sports = $this->lists->options(AthleticsLists::SPORT, $used('sport_tid'));
    $ages = $this->lists->options(AthleticsLists::AGE_GROUP, $used('age_group_tid'));
    $seasons = $this->lists->options(AthleticsLists::SEASON, $used('season_tid'));

    $header = [
      'name' => ['data' => $this->t('Bracket'), 'field' => 't.name'],
      'sport' => ['data' => $this->t('Sport'), 'field' => 'sport_name'],
      'age_group' => ['data' => $this->t('Age group'), 'field' => 'age_group_name'],
      'season' => ['data' => $this->t('Season'), 'field' => 'season_name'],
      'league' => ['data' => $this->t('From league'), 'field' => 'league_name'],
      'status' => ['data' => $this->t('Status'), 'field' => 't.status'],
      'next' => ['data' => $this->t('Next game')],
      'changed' => ['data' => $this->t('Updated'), 'field' => 't.changed', 'sort' => 'desc'],
      'ops' => ['data' => $this->t('Actions')],
    ];

    $query = $this->database->select(TournamentStorage::T_TOURNAMENT, 't')
      ->extend(PagerSelectExtender::class)
      ->extend(TableSortExtender::class);
    $query->fields('t');
    // Join term names so the list can sort by them.
    foreach (['sport', 'age_group', 'season'] as $key) {
      $alias = $query->leftJoin('taxonomy_term_field_data', 'tf_' . $key, "[tf_$key].[tid] = [t].[{$key}_tid] AND [tf_$key].[default_langcode] = 1");
      $query->addField($alias, 'name', $key . '_name');
    }
    $counts = ['active' => 0, 'archived' => 0];
    $leagueJoin = $hasArchive && $this->database->schema()->tableExists('league_schedule_league');
    if ($leagueJoin) {
      $query->leftJoin('league_schedule_league', 'lg', '[lg].[id] = [t].[league_id]');
      $query->addField('lg', 'name', 'league_name');
    }
    if ($hasArchive) {
      $counts['archived'] = (int) $this->database->select(TournamentStorage::T_TOURNAMENT, 't')->condition('archived', 0, '>')->countQuery()->execute()->fetchField();
      $counts['active'] = (int) $this->database->select(TournamentStorage::T_TOURNAMENT, 't')->condition('archived', 0)->countQuery()->execute()->fetchField();
      $query->condition('t.archived', 0, $view === 'archived' ? '>' : '=');
    }
    if ($filters['q'] !== '') {
      $query->condition('t.name', '%' . $this->database->escapeLike($filters['q']) . '%', 'LIKE');
    }
    foreach (['sport', 'age_group', 'season'] as $key) {
      if ($filters[$key] > 0) {
        $query->condition('t.' . $key . '_tid', $filters[$key]);
      }
    }
    if ($filters['status'] !== '') {
      $query->condition('t.status', $filters['status']);
    }
    $query->orderByHeader($header)->limit(self::PER_PAGE);
    $rows = [];
    foreach ($query->execute() as $row) {
      $t = $this->storage->load((int) $row->id);
      $next = $t ? $this->storage->nextUp($t) : NULL;
      $nextText = $next
        ? trim($this->renderer->whenText(['court' => ''] + $next) . ' · ' . $this->t('Game @n', ['@n' => $next['number']]), ' ·')
        : ($row->status === 'finished' ? $this->t('None. Finished') : $this->t('Not set'));
      $name = Link::fromTextAndUrl($row->name, Url::fromRoute('tournament_bracket.games', ['tournament' => $row->id]))->toRenderable();
      $rows[] = [
        'data' => [
          'name' => [
            'data' => [
              'link' => $name,
              'sub' => [
                '#type' => 'html_tag',
                '#tag' => 'span',
                '#attributes' => ['class' => ['tb-sub']],
                '#value' => $this->t('@n teams · single elimination', ['@n' => $row->team_count]),
              ],
            ],
          ],
          'sport' => (string) $row->sport_name,
          'age_group' => (string) $row->age_group_name,
          'season' => (string) $row->season_name,
          'league' => !empty($row->league_id) && !empty($row->league_name)
            ? ['data' => Link::fromTextAndUrl($row->league_name, Url::fromRoute('league_schedule.tournaments', ['league_schedule_league' => $row->league_id]))->toRenderable()]
            : $this->t('Stand-alone'),
          'status' => ['data' => !empty($row->archived)
            ? self::statusTag(!empty($row->archived_with_league) ? 'archived_with_league' : 'archived')
            : self::statusTag((string) $row->status)],
          'next' => $nextText,
          'changed' => ApDate::date((int) $row->changed, FALSE, TRUE, date_default_timezone_get()),
          'ops' => [
            'data' => [
              '#type' => 'operations',
              '#links' => [
                'scores' => [
                  'title' => $this->t('Scores'),
                  'url' => Url::fromRoute('tournament_bracket.games', ['tournament' => $row->id]),
                ],
                'edit' => [
                  'title' => $this->t('Edit'),
                  'url' => Url::fromRoute('tournament_bracket.edit', ['tournament' => $row->id]),
                ],
                'log' => [
                  'title' => $this->t('Change log'),
                  'url' => Url::fromRoute('tournament_bracket.log', ['tournament' => $row->id]),
                ],
              ] + $this->archiveOps($row) + ($this->currentUser()->hasPermission('administer park and rec athletics') ? [
                'delete' => [
                  'title' => $this->t('Delete'),
                  'url' => Url::fromRoute('tournament_bracket.delete', ['tournament' => $row->id]),
                ],
              ] : []),
            ],
          ],
        ],
      ];
    }

    $build = [
      '#attached' => ['library' => ['tournament_bracket/admin']],
      '#cache' => [
        'tags' => ['tournament_bracket_list', 'taxonomy_term_list'],
        'contexts' => ['url.query_args', 'user.permissions'],
      ],
    ];
    $build['intro'] = [
      '#markup' => '<p>' . $this->t('Each bracket has its own teams, places and change log. Scorekeepers see only the sports and age groups they are allowed to score.') . '</p>',
    ];
    if ($hasArchive) {
      $tab = function (string $key, $label) use ($view, $counts) {
        $attrs = ['class' => ['tb-tab']];
        if ($key === $view) {
          $attrs['aria-current'] = 'page';
          $attrs['class'][] = 'is-active';
        }
        return [
          '#type' => 'link',
          '#title' => $this->t('@label (@n)', ['@label' => $label, '@n' => $counts[$key]]),
          '#url' => Url::fromRoute('tournament_bracket.list', [], $key === 'archived' ? ['query' => ['view' => 'archived']] : []),
          '#attributes' => $attrs,
        ];
      };
      $build['tabs'] = [
        '#type' => 'html_tag',
        '#tag' => 'nav',
        '#attributes' => ['class' => ['tb-tabs'], 'aria-label' => $this->t('Bracket lists')],
        'list' => ['#theme' => 'item_list', '#items' => [$tab('active', $this->t('Active')), $tab('archived', $this->t('Archived'))]],
        '#weight' => -10,
      ];
      $build['intro']['#markup'] .= '<p>' . ($view === 'archived'
        ? $this->t('Archived brackets are hidden from the public. Brackets from a league come back when you restore the league.')
        : $this->t('Brackets from a league are archived with their league. Other brackets can be archived when finished.')) . '</p>';
    }
    $build['filters'] = $this->filterForm($filters, $sports, $ages, $seasons);
    if ($view === 'archived') {
      $build['filters']['view'] = ['#type' => 'hidden', '#name' => 'view', '#value' => 'archived'];
    }
    if (!$leagueJoin) {
      unset($header['league']);
      foreach ($rows as &$r) {
        unset($r['data']['league']);
      }
      unset($r);
    }
    $caption = $view === 'archived' ? $this->t('Archived brackets') : $this->t('Playoff brackets');
    $build['table'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#caption' => $caption,
      '#empty' => $this->t('No brackets match. <a href=":add">Add a bracket</a>.', [':add' => Url::fromRoute('tournament_bracket.add')->toString()]),
      '#attributes' => ['class' => ['tb-admin-table', 'tb-rsp']],
      '#prefix' => self::scrollPrefix($caption),
      '#suffix' => '</div>',
    ];
    $build['pager'] = ['#type' => 'pager'];
    return $build;
  }

  /**
   * Opening tag of a keyboard-scrollable region around a wide table.
   *
   * Data tables may scroll sideways on phones (WCAG 1.4.10 exception for
   * two-dimensional content); the page itself does not.
   */
  public static function scrollPrefix(string|\Stringable $caption): string {
    $label = (string) t('@caption (scrolls sideways)', ['@caption' => $caption]);
    return '<div class="tb-table-scroll" role="region" tabindex="0" aria-label="' . Html::escape($label) . '">';
  }

  /**
   * A plain GET filter form (bookmarkable, no form API state needed).
   */
  protected function filterForm(array $filters, array $sports, array $ages, array $seasons): array {
    $select = function (string $name, $label, array $options, int $value): array {
      return [
        '#type' => 'select',
        '#title' => $label,
        '#options' => ['' => $this->t('- Any -')] + $options,
        '#value' => $value ?: '',
        '#name' => $name,
        '#id' => 'tb-f-' . $name,
      ];
    };
    $statusOptions = self::statusOptions();
    $form = [
      '#type' => 'html_tag',
      '#tag' => 'form',
      '#attributes' => [
        'method' => 'get',
        'action' => Url::fromRoute('<current>')->toString(),
        'class' => ['tb-filters'],
        'role' => 'search',
        'aria-label' => $this->t('Filter brackets'),
      ],
      'q' => [
        '#type' => 'search',
        '#title' => $this->t('Search by name'),
        '#value' => $filters['q'],
        '#name' => 'q',
        '#id' => 'tb-f-q',
        '#size' => 30,
        '#maxlength' => 128,
      ],
      'sport' => $select('sport', $this->t('Sport'), $sports, $filters['sport']),
      'age_group' => $select('age_group', $this->t('Age group'), $ages, $filters['age_group']),
      'season' => $select('season', $this->t('Season'), $seasons, $filters['season']),
      'status' => [
        '#type' => 'select',
        '#title' => $this->t('Status'),
        '#options' => ['' => $this->t('- Any -')] + $statusOptions,
        '#value' => $filters['status'],
        '#name' => 'status',
        '#id' => 'tb-f-status',
      ],
      'actions' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['tb-filters__actions']],
        'submit' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#attributes' => ['type' => 'submit', 'class' => ['button', 'button--primary']],
          '#value' => $this->t('Filter'),
        ],
        'reset' => Link::fromTextAndUrl($this->t('Reset'), Url::fromRoute('<current>'))->toRenderable() + ['#attributes' => ['class' => ['button']]],
      ],
    ];
    return $form;
  }

  /**
   * Games overview: every game by round, with Enter score / Correct links.
   */
  public function games($tournament): array {
    $t = $this->loadOr404($tournament);
    $account = $this->currentUser();
    $canScore = $this->access->canScore($account, $t);
    $nextUp = $this->storage->nextUp($t);
    $build = [
      '#attached' => ['library' => array_merge(['tournament_bracket/admin'], Icons::libraries())],
      '#cache' => ['tags' => TournamentStorage::cacheTags($t['id']), 'contexts' => ['user']],
    ];
    $build['meta'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['class' => ['tb-context']],
      '#value' => Html::escape(implode(' · ', array_filter([$t['sport'], $t['age_group'], $t['season'], $t['facility']]))) . ' · ',
      'status' => self::statusTag($t['status']),
    ];
    if (!$t['rounds']) {
      $build['empty'] = ['#markup' => '<p>' . $this->t('This bracket has no teams yet.') . '</p>'];
      return $build;
    }
    $canSchedule = $this->access->canSchedule($account, $t);
    $unset = count(array_filter($t['games'], static fn(array $g): bool => $g['outcome'] !== 'bye' && ($g['game_date'] === '' || $g['game_time'] === '')));
    if ($unset && $canSchedule) {
      $build['unset'] = ['#markup' => '<p><strong>' . $this->formatPlural($unset, '1 game has no day or time yet.', '@count games have no day or time yet.') . '</strong> ' . $this->t('Press "Set day and place" beside a game. You can do this before the teams are known.') . '</p>'];
    }
    for ($r = 1; $r <= $t['rounds']; $r++) {
      $items = [];
      foreach ($t['index'][$r] as $gid) {
        $items[] = $this->gameCard($t, $t['games'][$gid], $nextUp, $canScore, FALSE, '', $canSchedule);
      }
      $build['round_' . $r] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['tb-admin-round']],
        'title' => [
          '#type' => 'html_tag',
          '#tag' => 'h2',
          '#value' => Html::escape((string) Bracket::roundName($r, $t['rounds'])),
        ],
        'list' => [
          '#theme' => 'item_list',
          '#list_type' => 'ol',
          '#items' => $items,
          '#attributes' => ['class' => ['tb-gcards']],
        ],
      ];
    }
    $build['preview'] = [
      '#type' => 'details',
      '#title' => $this->t('Public bracket preview'),
      '#open' => FALSE,
      'bracket' => $this->renderer->build($t, ['id' => 'tb-preview']),
    ];
    return $build;
  }

  /**
   * One game row card (shared with the scorekeeper pages).
   */
  public function gameCard(array $t, array $g, ?array $nextUp, bool $canScore, bool $showTournament = FALSE, string $back = '', bool $canSchedule = FALSE): array {
    $a = $this->storage->teamName($t, $g['team1'], $this->renderer->slotPlaceholder($t, $g, 1));
    $b = $this->storage->teamName($t, $g['team2'], $this->renderer->slotPlaceholder($t, $g, 2));
    [$statusKey, $statusLabel] = $this->renderer->gameStatus($g, $nextUp);
    $played = in_array($g['outcome'], TournamentStorage::RESULT_OUTCOMES, TRUE);
    if ($g['outcome'] === 'score') {
      $matchup = $this->t('@a @sa – @b @sb', ['@a' => $a, '@sa' => $g['score1'], '@b' => $b, '@sb' => $g['score2']]);
    }
    elseif ($g['outcome'] === 'bye') {
      $matchup = $this->t('@a (bye)', ['@a' => $a]);
    }
    else {
      $matchup = $this->t('@a vs @b', ['@a' => $a, '@b' => $b]);
    }
    $sub = [$this->renderer->gameLabel($t, $g)];
    if ($showTournament) {
      $sub[] = $t['name'];
    }
    if ($played) {
      $next = $this->storage->nextGame($t, $g);
      $winner = $this->storage->teamName($t, $g['team' . $g['winner']]);
      $sub[] = $next ? $this->t('@w advances', ['@w' => $winner]) : $this->t('@w is the champion', ['@w' => $winner]);
    }
    $ready = $g['team1'] !== NULL && $g['team2'] !== NULL && $g['outcome'] !== 'bye';
    $button = [];
    if ($canScore && $ready) {
      $url = Url::fromRoute('tournament_bracket.score', ['tournament' => $t['id'], 'game' => $g['id']], $back !== '' ? ['query' => ['back' => $back]] : []);
      $label = $played
        ? $this->t('@icon Correct<span class="visually-hidden"> Game @n result</span>', [
          '@icon' => Icons::markup('pen'),
          '@n' => $g['number'],
        ])
        : $this->t('Enter score<span class="visually-hidden"> for Game @n, @a vs @b</span>', [
          '@n' => $g['number'],
          '@a' => $a,
          '@b' => $b,
        ]);
      $button = [
        '#type' => 'link',
        '#title' => $label,
        '#url' => $url,
        '#attributes' => ['class' => ['button', $played ? 'button--small' : 'button--primary', 'tb-gbtn']],
      ];
    }
    elseif ($canScore && $g['outcome'] !== 'bye') {
      $button = ['#markup' => '<span class="tb-sub">' . $this->t('Waiting for teams') . '</span>'];
    }
    $set = [];
    if ($canSchedule && $g['outcome'] !== 'bye' && !$played) {
      $new = $g['game_date'] === '' || $g['game_time'] === '';
      $set = [
        '#type' => 'link',
        '#title' => $new ? $this->t('Set day and place<span class="visually-hidden"> for Game @n</span>', ['@n' => $g['number']]) : $this->t('Change day or place<span class="visually-hidden"> for Game @n</span>', ['@n' => $g['number']]),
        '#url' => Url::fromRoute('tournament_bracket.score', ['tournament' => $t['id'], 'game' => $g['id']], ['query' => ['set' => 1]]),
        '#attributes' => ['class' => ['button', 'tb-gbtn']],
      ];
    }
    return [
      '#wrapper_attributes' => ['class' => ['tb-gcard', 'tb-gcard--' . $statusKey]],
      'when' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['tb-gcard__when']],
        '#value' => Html::escape($g['game_time'] !== '' ? TournamentStorage::formatTime($g['game_time']) : (string) $this->t('No time yet')),
        'sub' => [
          '#type' => 'html_tag',
          '#tag' => 'small',
          '#value' => Html::escape(implode(' · ', array_filter([
            BracketRenderer::formatDate($g['game_date']),
            $g['court'],
          ]))),
        ],
      ],
      'mu' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['tb-gcard__mu']],
        '#value' => Html::escape((string) $matchup),
        'sub' => [
          '#type' => 'html_tag',
          '#tag' => 'small',
          'tag' => [
            '#type' => 'html_tag',
            '#tag' => 'span',
            '#attributes' => ['class' => ['tb-st', 'tb-st--' . $statusKey]],
            '#value' => Html::escape($statusLabel),
          ],
          'text' => ['#plain_text' => ' ' . implode(' · ', array_map('strval', $sub))],
        ],
      ],
      'btn' => $set ? ['#type' => 'container', '#attributes' => ['class' => ['tb-gcard__buttons']], 'score' => $button, 'set' => $set] : $button,
    ];
  }

  /**
   * Scorekeepers overview.
   */
  public function scorekeepers(): array {
    $limits = $this->access->allLimits();
    $roleUids = [];
    $roles = array_keys(array_filter(
      $this->entityTypeManager()->getStorage('user_role')->loadMultiple(),
      static fn($role) => $role->id() !== 'anonymous' && $role->hasPermission('manage tournament scores') && !$role->isAdmin()
    ));
    if ($roles) {
      $roleUids = $this->entityTypeManager()->getStorage('user')->getQuery()
        ->accessCheck(FALSE)
        ->condition('roles', $roles, 'IN')
        ->range(0, 500)
        ->execute();
    }
    $uids = array_unique(array_merge(array_keys($limits), array_map('intval', $roleUids)));
    $users = $this->entityTypeManager()->getStorage('user')->loadMultiple($uids);
    uasort($users, static fn($x, $y) => strnatcasecmp($x->getDisplayName(), $y->getDisplayName()));
    $rows = [];
    foreach ($users as $user) {
      $l = $this->access->limits((int) $user->id());
      $none = $this->t('None (cannot score)');
      $rows[] = [
        Link::fromTextAndUrl($user->getDisplayName(), Url::fromRoute('tournament_bracket.user_access', ['user' => $user->id()])),
        $user->hasPermission('manage tournament scores') ? $this->t('Yes') : $this->t('No: needs the Parks & Rec scorekeeper role'),
        $l['all'] ? $this->t('All') : ($l['sports'] ? $this->access->names($l['sports']) : $none),
        $l['all'] ? $this->t('All') : ($l['age_groups'] ? $this->access->names($l['age_groups']) : $none),
        $l['changed'] ? ApDate::dateTime((int) $l['changed'], TRUE, date_default_timezone_get()) : $this->t('Never set'),
      ];
    }
    return [
      '#attached' => ['library' => ['tournament_bracket/admin']],
      'intro' => [
        '#markup' => '<p>' . $this->t('People with the score permission, and their limits. A person can score a tournament only when its sport is checked AND its age group is checked (or “All tournaments” is chosen). Change a person’s limits on their <em>Scorekeeper access</em> tab. The same role and limits are meant to be shared with Parks &amp; Rec league scoring later.') . '</p>',
      ],
      'table' => [
        '#type' => 'table',
        '#caption' => $this->t('Scorekeepers and their limits'),
        '#header' => [
          $this->t('Name'),
          $this->t('Has the score permission'),
          $this->t('Sports'),
          $this->t('Age groups'),
          $this->t('Last change'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No scorekeepers yet. Give people the Parks & Rec scorekeeper role, then set their limits.'),
        '#attributes' => ['class' => ['tb-admin-table', 'tb-rsp']],
        '#prefix' => self::scrollPrefix($this->t('Scorekeepers and their limits')),
        '#suffix' => '</div>',
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Autocomplete for the block form: "Name (id)".
   */
  public function autocomplete(Request $request): JsonResponse {
    $q = trim((string) $request->query->get('q', ''));
    $out = [];
    if ($q !== '') {
      $query = $this->database->select(TournamentStorage::T_TOURNAMENT, 't')
        ->fields('t', ['id', 'name', 'sport_tid', 'age_group_tid', 'season_tid', 'status'])
        ->orderBy('changed', 'DESC')
        ->range(0, 12);
      if (ctype_digit($q)) {
        $query->condition('id', (int) $q);
      }
      else {
        $query->condition('name', '%' . $this->database->escapeLike($q) . '%', 'LIKE');
      }
      $status = self::statusOptions();
      foreach ($query->execute() as $row) {
        $meta = implode(' · ', array_filter([
          $this->lists->label((int) $row->sport_tid),
          $this->lists->label((int) $row->age_group_tid),
          $this->lists->label((int) $row->season_tid),
          $status[$row->status] ?? '',
        ]));
        // Core autocomplete prints the label as HTML: escape everything.
        $out[] = [
          'value' => $row->name . ' (' . $row->id . ')',
          'label' => Html::escape($row->name) . ' <small>' . Html::escape($meta) . '</small>',
        ];
      }
    }
    return new JsonResponse($out);
  }

}
