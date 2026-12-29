<?php

declare(strict_types=1);

namespace Drupal\tournament_bracket\Form;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\AnnounceCommand;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\park_rec_athletics\AthleticsLists;
use Drupal\tournament_bracket\Bracket;
use Drupal\tournament_bracket\BracketRenderer;
use Drupal\tournament_bracket\TournamentAccess;
use Drupal\tournament_bracket\TournamentStorage;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Add or edit a tournament: details, courts, teams and seeds.
 */
class TournamentForm extends FormBase {

  /**
   * Rows shown on a new tournament.
   */
  public const START_ROWS = 8;

  public function __construct(
    protected TournamentStorage $storage,
    protected TournamentAccess $access,
    protected BracketRenderer $renderer,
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
      $container->get('park_rec_athletics.lists'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'tournament_bracket_tournament_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $tournament = NULL): array {
    $t = NULL;
    if ($tournament !== NULL) {
      $t = $this->storage->load((int) $tournament);
      if (!$t) {
        throw new NotFoundHttpException();
      }
    }
    $form_state->set('tid', $t['id'] ?? NULL);
    $form_state->set('saved_pair', $t ? [(int) $t['sport_tid'], (int) $t['age_group_tid']] : NULL);
    $locked = $t && $this->storage->isLocked($t['id']);
    $form_state->set('locked', $locked);
    $canManageLists = $this->currentUser()->hasPermission('administer park and rec athletics');
    $listsLink = $canManageLists
      ? ' ' . $this->t('Manage the lists on <a href=":url">Park and Rec Athletics Settings</a>.', [':url' => Url::fromRoute('park_rec_athletics.settings')->toString()])
      : '';
    $currentSeason = (int) $this->config('park_rec_athletics.settings')->get('current_season');
    $keep = static fn(string $key): array => $t && $t[$key . '_tid'] ? [$t[$key . '_tid']] : [];

    if ($form_state->get('rows') === NULL) {
      $rows = $t ? array_values(array_map(static fn($m) => $m['name'], $t['teams'])) : array_fill(0, self::START_ROWS, '');
      $form_state->set('rows', $rows);
    }
    $rows = $form_state->get('rows');

    $form['#attributes']['class'][] = 'tb-tform';
    $form['#attached']['library'][] = 'tournament_bracket/admin';

    $form['main'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['tb-tform__main']],
    ];
    $form['side'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['tb-tform__side']],
    ];

    $form['main']['basics'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Basics'),
      '#attributes' => ['class' => ['tb-panel']],
    ];
    $form['main']['basics']['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Bracket name'),
      '#required' => TRUE,
      '#maxlength' => 255,
      '#default_value' => $t['name'] ?? '',
      '#parents' => ['name'],
    ];
    $form['main']['basics']['sport_tid'] = [
      '#type' => 'select',
      '#title' => $this->t('Sport'),
      '#required' => TRUE,
      '#options' => $this->lists->options(AthleticsLists::SPORT, $keep('sport')),
      '#empty_option' => $this->t('- Choose -'),
      '#default_value' => $t['sport_tid'] ?? '',
      '#parents' => ['sport_tid'],
      '#description' => $this->t('Sports, age groups, seasons and facilities are shared Park and Rec lists.') . $listsLink,
      '#ajax' => [
        'callback' => '::ageGroupAjax',
        'event' => 'change',
        'progress' => ['type' => 'throbber', 'message' => NULL],
      ],
    ];
    $sports = $this->lists->options(AthleticsLists::SPORT, $keep('sport'));
    $selectedSport = $this->selectedSport($form_state, $sports, (int) ($t['sport_tid'] ?? 0));
    $form['main']['basics']['age_group_tid'] = [
      '#type' => 'select',
      '#title' => $this->t('Age group'),
      '#required' => TRUE,
      '#options' => $this->ageGroupChoices($form_state, $t, $selectedSport),
      '#empty_option' => $this->t('- Choose -'),
      '#default_value' => $t['age_group_tid'] ?? '',
      '#parents' => ['age_group_tid'],
      '#description' => $selectedSport
        ? $this->t('Age groups for @sport. Set an age group’s sports in Athletics settings.', ['@sport' => $this->lists->label($selectedSport)])
        : $this->t('Choose a sport to see its age groups. Set an age group’s sports in Athletics settings.'),
      // A fixed ID, so the label and error links keep working after Ajax.
      '#id' => 'edit-age-group-tid',
      '#prefix' => '<div id="tb-age-group">',
      '#suffix' => '</div>',
    ];
    $seasons = $this->lists->options(AthleticsLists::SEASON, $keep('season'));
    $form['main']['basics']['season_tid'] = [
      '#type' => 'select',
      '#title' => $this->t('Season'),
      '#options' => $seasons,
      '#empty_option' => $this->t('- None -'),
      '#empty_value' => 0,
      '#default_value' => $t ? $t['season_tid'] : (isset($seasons[$currentSeason]) ? $currentSeason : 0),
      '#parents' => ['season_tid'],
    ];
    $form['main']['basics']['format'] = [
      '#type' => 'item',
      '#title' => $this->t('Format'),
      '#markup' => $this->t('Single elimination'),
      '#description' => $this->t('Lose once and you are out. The winner moves on by itself.'),
    ];

    $form['main']['place'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Facility and places'),
      '#attributes' => ['class' => ['tb-panel']],
    ];
    $form['main']['place']['facility_tid'] = [
      '#type' => 'select',
      '#title' => $this->t('Facility'),
      '#options' => $this->lists->options(AthleticsLists::FACILITY, $keep('facility')),
      '#empty_option' => $this->t('- None -'),
      '#empty_value' => 0,
      '#default_value' => $t['facility_tid'] ?? 0,
      '#parents' => ['facility_tid'],
      '#description' => $this->t('The facility’s address is used for the Google Maps “Directions” link. Scorekeepers pick a court from the facility’s courts.') . $listsLink,
    ];
    if ($t && $t['facility_tid']) {
      $form['main']['place']['courts'] = [
        '#type' => 'item',
        '#title' => $this->t('Places at @facility', ['@facility' => $t['facility']]),
        '#plain_text' => $t['court_list'] ? implode(', ', $t['court_list']) : (string) $this->t('None yet. Add courts as child terms of the facility.'),
      ];
      if ($t['address'] !== '') {
        $form['main']['place']['address'] = [
          '#type' => 'item',
          '#title' => $this->t('Address for maps'),
          '#plain_text' => $t['address'],
        ];
      }
    }

    $form['main']['teams_wrap'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Teams and seeds'),
      '#attributes' => ['class' => ['tb-panel'], 'id' => 'tb-teams-wrap'],
    ];
    $wrap = &$form['main']['teams_wrap'];
    $wrap['help'] = [
      '#markup' => '<p class="tb-help">' . ($locked
        ? $this->t('Scores have been entered, so seeds and the number of teams are locked. You can still fix a team name.')
        : $this->t('Drag a row, or choose “Show row weights” and type a seed number. Seed 1 is the top team. Empty rows are ignored. Between @min and @max teams.', [
          '@min' => Bracket::MIN_TEAMS,
          '@max' => Bracket::MAX_TEAMS,
        ])) . '</p>',
    ];
    $wrap['teams'] = [
      '#type' => 'table',
      '#header' => $locked
        ? [$this->t('Seed'), $this->t('Team name')]
        : [$this->t('Team name'), $this->t('Seed'), $this->t('Remove')],
      '#tree' => TRUE,
      '#parents' => ['teams'],
      '#attributes' => ['class' => ['tb-teams-table']],
      '#tabledrag' => $locked ? [] : [[
        'action' => 'order',
        'relationship' => 'sibling',
        'group' => 'tb-seed-weight',
      ],
      ],
    ];
    foreach ($rows as $i => $name) {
      $seed = $i + 1;
      $row = [];
      if ($locked) {
        $row['seed'] = ['#markup' => (string) $seed];
      }
      else {
        $row['#attributes']['class'][] = 'draggable';
      }
      $row['name'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Team name, seed @s', ['@s' => $seed]),
        '#title_display' => 'invisible',
        '#default_value' => $name,
        '#maxlength' => 128,
        '#size' => 32,
        '#required' => $locked,
      ];
      if (!$locked) {
        $row['weight'] = [
          '#type' => 'number',
          '#title' => $this->t('Seed for row @s', ['@s' => $seed]),
          '#title_display' => 'invisible',
          '#default_value' => $seed,
          '#min' => 1,
          '#max' => 99,
          '#size' => 3,
          '#attributes' => ['class' => ['tb-seed-weight']],
        ];
        $row['remove'] = [
          '#type' => 'submit',
          '#value' => $this->t('Remove'),
          '#name' => 'tb_remove_' . $i,
          '#tb_row' => $i,
          '#submit' => ['::removeRow'],
          '#limit_validation_errors' => [],
          '#attributes' => [
            'class' => ['button--small', 'link'],
            'aria-label' => $this->t('Remove row @s', ['@s' => $seed]),
          ],
          '#ajax' => ['callback' => '::teamsAjax', 'wrapper' => 'tb-teams-wrap'],
        ];
      }
      $wrap['teams'][$i] = $row;
    }
    if (!$locked) {
      $wrap['add'] = [
        '#type' => 'submit',
        '#value' => $this->t('Add team'),
        '#name' => 'tb_add',
        '#submit' => ['::addRow'],
        '#limit_validation_errors' => [],
        '#ajax' => ['callback' => '::teamsAjax', 'wrapper' => 'tb-teams-wrap', 'focus' => 'last'],
        '#access' => count($rows) < Bracket::MAX_TEAMS,
      ];
      $wrap['paste'] = [
        '#type' => 'details',
        '#title' => $this->t('Paste a list of names'),
        'list' => [
          '#type' => 'textarea',
          '#title' => $this->t('Team names in seed order, one per line'),
          '#rows' => 6,
          '#parents' => ['paste_list'],
        ],
        'use' => [
          '#type' => 'submit',
          '#value' => $this->t('Use this list'),
          '#name' => 'tb_paste',
          '#submit' => ['::pasteRows'],
          '#limit_validation_errors' => [['paste_list']],
          '#ajax' => ['callback' => '::teamsAjax', 'wrapper' => 'tb-teams-wrap'],
        ],
      ];
    }
    unset($wrap);

    // Side: bracket preview and who can keep score.
    $form['side']['preview'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['tb-panel']],
      'h' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Bracket preview'),
      ],
    ];
    if ($t && $t['rounds']) {
      $size = Bracket::size($t['team_count']);
      $byes = $size - $t['team_count'];
      if ($byes) {
        $form['side']['preview']['byes'] = [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#attributes' => ['class' => ['tb-note']],
          '#value' => $this->formatPlural($byes, '@teams teams fill a @size-team bracket, so 1 bye. Seed 1 skips round 1.', '@teams teams fill a @size-team bracket, so @count byes. Seeds 1–@count skip round 1.', [
            '@teams' => $t['team_count'],
            '@size' => $size,
          ]),
        ];
      }
      $form['side']['preview']['bracket'] = $this->renderer->build($t, [
        'id' => 'tb-edit-preview',
        'show' => ['next_up' => FALSE, 'legend' => FALSE, 'maps' => FALSE, 'updated' => FALSE],
      ]);
      $form['side']['preview']['note'] = [
        '#markup' => '<p class="tb-help">' . $this->t('The preview shows the saved bracket. Save to see seed changes. Game days and places are set on the Games and scores tab.') . '</p>',
      ];
    }
    else {
      $form['side']['preview']['empty'] = [
        '#markup' => '<p>' . $this->t('The bracket appears here after you save. Top seeds get the byes when the team count is not a power of two.') . '</p>',
      ];
    }
    if ($t) {
      $count = 0;
      foreach ($this->access->allLimits() as $limits) {
        if ($this->access->limitsAllow($limits, $t)) {
          $count++;
        }
      }
      $form['side']['who'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['tb-panel']],
        'h' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('Who can keep score')],
        'p' => [
          '#markup' => '<p>' . $this->t('Tournament admins, plus scorekeepers whose limits include <strong>@sport</strong> and <strong>@age</strong>: @count right now. <a href=":url">See scorekeepers</a>.', [
            '@sport' => $t['sport'],
            '@age' => $t['age_group'],
            '@count' => $count,
            ':url' => Url::fromRoute('tournament_bracket.scorekeepers')->toString(),
          ]) . '</p>',
        ],
      ];
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save bracket'),
      '#button_type' => 'primary',
    ];
    $form['actions']['games'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save and set game times'),
      '#name' => 'tb_save_games',
    ];
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancel'),
      '#url' => $t ? Url::fromRoute('tournament_bracket.games', ['tournament' => $t['id']]) : Url::fromRoute('tournament_bracket.list'),
      '#attributes' => ['class' => ['button']],
    ];
    return $form;
  }

  /**
   * Current row names from the submitted input, in seed order.
   */
  protected function inputRows(FormStateInterface $form_state, bool $sort = TRUE): array {
    $input = $form_state->getUserInput()['teams'] ?? [];
    $rows = [];
    foreach ((array) $input as $i => $row) {
      $rows[] = [
        'name' => trim((string) ($row['name'] ?? '')),
        'weight' => is_numeric($row['weight'] ?? NULL) ? (float) $row['weight'] : 1000 + (int) $i,
        'i' => (int) $i,
      ];
    }
    if ($sort) {
      usort($rows, static fn($a, $b) => [$a['weight'], $a['i']] <=> [$b['weight'], $b['i']]);
    }
    return array_column($rows, 'name');
  }

  /**
   * Resets row input so the rebuilt rows show the new order.
   */
  protected function setRows(FormStateInterface $form_state, array $rows): void {
    $form_state->set('rows', array_values($rows));
    $input = $form_state->getUserInput();
    unset($input['teams']);
    $form_state->setUserInput($input);
    $form_state->setRebuild();
  }

  /**
   * Submit: add a row.
   */
  public function addRow(array &$form, FormStateInterface $form_state): void {
    $rows = $this->inputRows($form_state);
    if (count($rows) < Bracket::MAX_TEAMS) {
      $rows[] = '';
    }
    $this->setRows($form_state, $rows);
  }

  /**
   * Submit: remove a row.
   */
  public function removeRow(array &$form, FormStateInterface $form_state): void {
    $index = (int) $form_state->getTriggeringElement()['#tb_row'];
    $rows = $this->inputRows($form_state, FALSE);
    unset($rows[$index]);
    $this->setRows($form_state, $rows);
  }

  /**
   * Submit: use a pasted list.
   */
  public function pasteRows(array &$form, FormStateInterface $form_state): void {
    $names = array_slice(TournamentStorage::splitLines((string) $form_state->getValue('paste_list')), 0, Bracket::MAX_TEAMS);
    if ($names) {
      $this->setRows($form_state, $names);
    }
    $input = $form_state->getUserInput();
    unset($input['paste_list']);
    $form_state->setUserInput($input);
    $form_state->setRebuild();
  }

  /**
   * The sport picked in the form, or the saved one.
   */
  protected function selectedSport(FormStateInterface $form_state, array $sports, int $fallback): int {
    $input = $form_state->getUserInput();
    if (array_key_exists('sport_tid', $input)) {
      $picked = (int) $input['sport_tid'];
      return isset($sports[$picked]) ? $picked : 0;
    }
    return $fallback;
  }

  /**
   * Age group choices for a sport.
   *
   * Age groups with no sport set fit every sport. The tournament's saved age
   * group stays listed while its sport is picked. A submitted age group that
   * does not fit stays listed too, so validateForm() can explain the problem
   * instead of Drupal's generic "illegal choice" error.
   */
  protected function ageGroupChoices(FormStateInterface $form_state, ?array $t, int $sportTid): array {
    $keep = [];
    if ($t && !empty($t['age_group_tid']) && (int) $t['sport_tid'] === $sportTid) {
      $keep[] = (int) $t['age_group_tid'];
    }
    $choices = $this->lists->ageGroupOptions($sportTid, $keep);
    $input = $form_state->getUserInput();
    $submitted = (int) ($input['age_group_tid'] ?? 0);
    $trigger = (string) ($input['_triggering_element_name'] ?? '');
    if ($submitted && !isset($choices[$submitted]) && $trigger !== 'sport_tid') {
      $all = $this->lists->options(AthleticsLists::AGE_GROUP, [$submitted]);
      if (isset($all[$submitted])) {
        $choices[$submitted] = $all[$submitted];
      }
    }
    return $choices;
  }

  /**
   * Ajax callback: new age group list for the picked sport.
   */
  public function ageGroupAjax(array &$form, FormStateInterface $form_state): AjaxResponse {
    $element = $form['main']['basics']['age_group_tid'];
    // Leave out the empty "- Choose -" option that Drupal adds.
    $count = count(array_filter(array_keys($element['#options']), static fn($key) => $key !== ''));
    $sportTid = (int) $form_state->getValue('sport_tid');
    $response = new AjaxResponse();
    $response->addCommand(new ReplaceCommand('#tb-age-group', $element));
    $message = $sportTid
      ? $this->formatPlural($count,
        'Age group list updated: 1 age group for @sport.',
        'Age group list updated: @count age groups for @sport.',
        ['@sport' => $this->lists->label($sportTid)])
      : $this->formatPlural($count,
        'Age group list updated: 1 age group.',
        'Age group list updated: @count age groups.');
    $response->addCommand(new AnnounceCommand((string) $message, 'polite'));
    return $response;
  }

  /**
   * AJAX: returns the teams fieldset.
   */
  public function teamsAjax(array &$form, FormStateInterface $form_state): array {
    return $form['main']['teams_wrap'];
  }

  /**
   * Team names in seed order from the submitted values.
   */
  protected function submittedTeams(FormStateInterface $form_state): array {
    $values = (array) $form_state->getValue('teams', []);
    $rows = [];
    foreach ($values as $i => $row) {
      $rows[] = [
        'name' => trim((string) ($row['name'] ?? '')),
        'weight' => isset($row['weight']) && is_numeric($row['weight']) ? (float) $row['weight'] : (float) $i,
        'i' => (int) $i,
      ];
    }
    usort($rows, static fn($a, $b) => [$a['weight'], $a['i']] <=> [$b['weight'], $b['i']]);
    if ($form_state->get('locked')) {
      return array_column($rows, 'name');
    }
    return array_values(array_filter(array_column($rows, 'name'), 'strlen'));
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $sport = (int) $form_state->getValue('sport_tid');
    $age = (int) $form_state->getValue('age_group_tid');
    $saved = $form_state->get('saved_pair');
    $unchanged = $saved && $saved[0] === $sport && $saved[1] === $age;
    if ($sport && $age && !$unchanged && !$this->lists->ageGroupFitsSport($age, $sport)) {
      $form_state->setErrorByName('age_group_tid', $this->t('@age is not an age group for @sport. Choose an age group listed for @sport, or add @sport to the age group in Athletics settings.', [
        '@age' => $this->lists->label($age),
        '@sport' => $this->lists->label($sport),
      ]));
    }
    $teams = $this->submittedTeams($form_state);
    $count = count($teams);
    if ($count < Bracket::MIN_TEAMS || $count > Bracket::MAX_TEAMS) {
      $form_state->setErrorByName('teams', $this->t('Enter between @min and @max team names. You entered @n.', [
        '@min' => Bracket::MIN_TEAMS,
        '@max' => Bracket::MAX_TEAMS,
        '@n' => $count,
      ]));
    }
    $seen = [];
    foreach ($teams as $name) {
      $key = mb_strtolower($name);
      if (isset($seen[$key])) {
        $form_state->setErrorByName('teams', $this->t('Each team name must be different. “@name” is used twice.', ['@name' => $name]));
        break;
      }
      $seen[$key] = TRUE;
    }
    if ($form_state->get('locked')) {
      $t = $this->storage->load((int) $form_state->get('tid'));
      if ($t && $count !== $t['team_count']) {
        $form_state->setErrorByName('teams', $this->t('Seeds are locked because scores have been entered.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $tid = $form_state->get('tid');
    $values = [];
    $values['name'] = (string) $form_state->getValue('name');
    foreach (['sport_tid', 'age_group_tid', 'season_tid', 'facility_tid'] as $key) {
      $values[$key] = (int) $form_state->getValue($key);
    }
    $id = $this->storage->save($values, $this->submittedTeams($form_state), $tid ? (int) $tid : NULL);
    $this->messenger()->addStatus($tid
      ? $this->t('Saved %name.', ['%name' => $values['name']])
      : $this->t('Created %name. The bracket is ready.', ['%name' => $values['name']]));
    $trigger = $form_state->getTriggeringElement()['#name'] ?? '';
    $form_state->setRedirect($trigger === 'tb_save_games' || !$tid ? 'tournament_bracket.games' : 'tournament_bracket.edit', ['tournament' => $id]);
  }

}
