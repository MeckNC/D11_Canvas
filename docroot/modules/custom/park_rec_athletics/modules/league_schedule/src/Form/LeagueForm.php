<?php

declare(strict_types=1);

namespace Drupal\league_schedule\Form;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\AnnounceCommand;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\league_schedule\GameOverlap;
use Drupal\league_schedule\LeagueStorage;
use Drupal\league_schedule\Standings;
use Drupal\park_rec_athletics\AthleticsLists;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * League setup: details, courts, standings rules and teams.
 */
class LeagueForm extends FormBase {

  public function __construct(
    protected LeagueStorage $storage,
    protected AthleticsLists $lists,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('league_schedule.storage'),
      $container->get('park_rec_athletics.lists'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'league_schedule_league_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?array $league_schedule_league = NULL, string $mode = 'details'): array {
    $league = $league_schedule_league;
    $form_state->set('league', $league);
    // 1.1.0 tabs: Details (league, courts, rules) and Teams are separate
    // pages on an existing league. Hidden parts keep their saved values.
    $mode = $league ? ($mode === 'teams' ? 'teams' : 'details') : 'all';
    $form_state->set('mode', $mode);
    $sports = $this->lists->options(AthleticsLists::SPORT, $league ? [$league['sport_tid']] : []);
    $sportTid = $league['sport_tid'] ?? (int) array_key_first($sports);
    $defaults = $this->lists->sportDefaults((int) $sportTid);
    $style = $league['standings_style'] ?? $defaults['standings_style'];

    $sportSettings = [];
    foreach (array_keys($sports) as $tid) {
      $d = $this->lists->sportDefaults((int) $tid);
      $sportSettings[$tid] = [
        'style' => $d['standings_style'],
        'ties' => $d['standings_style'] === 'points' || $d['ties_allowed'],
        'tiebreak' => Standings::ruleFromSport($d['standings_style'], $d['tiebreak']),
        'name' => $this->lists->label((int) $tid),
        'gameLength' => self::sportLength($d),
      ];
    }
    $form['#attached']['library'][] = 'league_schedule/admin';
    $form['#attached']['drupalSettings']['leagueSchedule']['sports'] = $sportSettings;
    $form['#attributes']['class'][] = 'ls-league-form';

    $form['details'] = ['#type' => 'fieldset', '#title' => $this->t('League')];
    $form['details']['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('League name'),
      '#required' => TRUE,
      '#maxlength' => 128,
      '#default_value' => $league['name'] ?? '',
      '#description' => $this->t("Shown as the heading on public pages, for example \"Fall 2026 Men's B\"."),
    ];
    $form['details']['sport_tid'] = [
      '#type' => 'select',
      '#title' => $this->t('Sport'),
      '#options' => $sports,
      '#required' => TRUE,
      '#default_value' => $sportTid ?: NULL,
      '#description' => $league ? $this->t('Changing the sport does not change the standings settings below.') : $this->t('Choosing a sport fills in its standings settings below. You can still change them.'),
      '#attributes' => ['data-ls-sport' => $league ? 'edit' : 'add'],
      // 1.1.1: picking a sport narrows the age group list. Only the age
      // group select is replaced, so focus stays on Sport.
      '#ajax' => [
        'callback' => '::ageGroupAjax',
        'event' => 'change',
        'progress' => ['type' => 'throbber', 'message' => NULL],
      ],
    ];
    $selectedSport = $this->selectedSport($form_state, $sports, (int) $sportTid);
    $ageOptions = $this->ageGroupChoices($form_state, $league, $selectedSport);
    $form['details']['age_group_tid'] = [
      '#type' => 'select',
      '#title' => $this->t('Age group'),
      '#options' => $ageOptions,
      '#required' => TRUE,
      '#default_value' => $league['age_group_tid'] ?? NULL,
      '#description' => $selectedSport
        ? $this->t('Age groups for @sport. Set an age group’s sports in Athletics settings.', ['@sport' => $this->lists->label($selectedSport)])
        : $this->t('Set an age group’s sports in Athletics settings.'),
      // A fixed ID, so the label and error links keep working after Ajax.
      '#id' => 'edit-age-group-tid',
      '#prefix' => '<div id="ls-age-group">',
      '#suffix' => '</div>',
    ];
    $form['details']['season_tid'] = [
      '#type' => 'select',
      '#title' => $this->t('Season'),
      '#options' => $this->lists->options(AthleticsLists::SEASON, $league ? [$league['season_tid']] : []),
      '#required' => TRUE,
      '#default_value' => $league['season_tid'] ?? NULL,
    ];
    $sportLength = self::sportLength($defaults);
    $form['details']['game_length'] = [
      '#type' => 'number',
      '#title' => $this->t('Game length (minutes)'),
      '#min' => GameOverlap::MIN_LENGTH,
      '#max' => GameOverlap::MAX_LENGTH,
      '#step' => 1,
      '#size' => 6,
      '#required' => TRUE,
      '#default_value' => !empty($league['game_length']) ? $league['game_length'] : $sportLength,
      '#description' => $this->t('How long each game holds its place. Games on the same court, field or facility that overlap are flagged as conflicts. Filled in from the sport (@sport: @n minutes); set on Park and Rec Athletics Settings.', [
        '@sport' => $sportTid ? $this->lists->label((int) $sportTid) : $this->t('no sport'),
        '@n' => $sportLength,
      ]),
      '#attributes' => ['data-ls-game-length' => ''],
    ];
    $form['details']['manage'] = $this->manageLinks();

    $regions = $league ? $this->lists->regionsFor($league['courts']) : [];
    $form['details']['region'] = [
      '#type' => 'item',
      '#title' => $this->t('Region'),
      '#markup' => $regions ? implode(', ', array_map('htmlspecialchars', $regions)) : (string) $this->t('Not set'),
      '#description' => $this->t('Set on the facility, under Athletics settings > Regions. It follows the places this league uses.'),
      '#weight' => 50,
    ];
    $form['courts'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Places'),
      '#description' => $this->t('Courts and fields this league can use. The schedule builder only places games on these.'),
      '#tree' => TRUE,
    ];
    // Each saved court is offered once, under the facility it belongs to.
    // Passing every saved court to each lookup made the shared "keep" rule
    // list courts as facilities and repeat them under every facility.
    $keptByFacility = $this->keptCourtsByFacility($league['courts'] ?? []);
    $kept = array_merge(...array_values($keptByFacility ?: [[]]));
    foreach ($this->lists->options(AthleticsLists::FACILITY, array_keys($keptByFacility)) as $fid => $facility) {
      $courts = $this->lists->courts((int) $fid, $keptByFacility[$fid] ?? []);
      if (!$courts || isset($courts[$fid])) {
        // No courts yet, or a "whole facility" choice saved before courts
        // were added: offer the facility itself, labeled as such.
        $courts[$fid] = (string) $this->t('@facility (whole facility)', ['@facility' => $facility]);
      }
      $form['courts']['f' . $fid] = [
        '#type' => 'checkboxes',
        '#title' => $facility,
        '#options' => $courts,
        '#default_value' => array_values(array_intersect(array_keys($courts), $kept)),
      ];
    }
    if (count($form['courts']) === 4) {
      $form['courts']['none'] = ['#markup' => '<p>' . $this->t('No facilities yet. Add them in Taxonomy first.') . '</p>'];
    }

    $form['rules'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Standings'),
    ];
    $form['rules']['status_msg'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => '',
      '#attributes' => ['class' => ['ls-live'], 'role' => 'status', 'aria-live' => 'polite', 'data-ls-live' => ''],
    ];
    $form['rules']['standings_style'] = [
      '#ls_required_group' => TRUE,
      '#type' => 'radios',
      '#title' => $this->t('Standings style'),
      '#options' => Standings::styles(),
      '#default_value' => $style,
      '#required' => TRUE,
    ];
    $form['rules']['ties_allowed'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Ties are allowed'),
      '#default_value' => $league['ties_allowed'] ?? ($style === 'points' || $defaults['ties_allowed']),
      '#description' => $this->t('Games back style: a tie counts as half a win and half a loss, and a T column is shown. Points style always allows ties.'),
    ];
    $form['rules']['tiebreak'] = [
      '#type' => 'select',
      '#title' => $this->t('Tiebreaker'),
      '#options' => Standings::tiebreakOptions(),
      '#default_value' => $league['tiebreak'] ?? Standings::ruleFromSport($style, $defaults['tiebreak']),
      '#description' => $this->t('How teams with the same record are ordered. The last step is alphabetical.'),
    ];

    $form['teams'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Teams'),
      '#description' => $this->t('One team per line, 2 to 40 teams. To rename a team, change its line; its games and results stay with it. A team with games cannot be removed.'),
      '#rows' => 10,
      '#required' => TRUE,
      '#default_value' => $league ? implode("\n", array_column($league['teams'], 'name')) : '',
    ];

    if ($mode === 'teams') {
      foreach (['details', 'courts', 'rules'] as $key) {
        $form[$key]['#access'] = FALSE;
      }
    }
    elseif ($mode === 'details') {
      $form['teams']['#access'] = FALSE;
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $mode === 'teams' ? $this->t('Save teams') : ($league ? $this->t('Save league') : $this->t('Create league')),
      '#button_type' => 'primary',
      '#attributes' => ['class' => ['usa-button']],
    ];
    $delete = $league ? Url::fromRoute('league_schedule.delete', ['league_schedule_league' => $league['id']]) : NULL;
    if ($delete?->access()) {
      // Away from Save, and closed.
      $form['remove'] = [
        '#type' => 'details',
        '#title' => $this->t('Delete this league'),
        '#weight' => 200,
        'help' => ['#markup' => '<p>' . $this->t('Its teams, games and scores are gone for good. To hide a league that is over, archive it instead.') . '</p>'],
        'delete' => [
          '#type' => 'link',
          '#title' => $this->t('Delete league'),
          '#url' => $delete,
          '#attributes' => ['class' => ['button', 'button--danger', 'usa-button', 'usa-button--secondary']],
        ],
      ];
    }
    return $form;
  }

  /**
   * A sport's default game length from its defaults (60 with older lists).
   */
  protected static function sportLength(array $defaults): int {
    return GameOverlap::resolve(isset($defaults['game_length']) ? (int) $defaults['game_length'] : NULL);
  }

  /**
   * Groups a league's saved court IDs by their current facility.
   *
   * A saved ID that is itself a facility (a "whole facility" choice) is
   * grouped under itself. Courts whose term was deleted are dropped.
   *
   * @param int[] $saved
   *   Court (or whole-facility) term IDs saved on the league.
   *
   * @return array<int, int[]>
   *   Term IDs keyed by facility term ID.
   */
  protected function keptCourtsByFacility(array $saved): array {
    $out = [];
    foreach ($this->lists->loadTerms($saved) as $tid => $term) {
      if ($term->bundle() !== AthleticsLists::FACILITY) {
        continue;
      }
      $parent = (int) ($term->get('parent')->target_id ?? 0);
      $fid = $parent ?: (int) $tid;
      $out[$fid][] = (int) $tid;
    }
    return $out;
  }

  /**
   * Builds "Manage in Taxonomy" links for people allowed to edit the lists.
   */
  protected function manageLinks(): array {
    $items = [];
    $labels = [
      AthleticsLists::SPORT => $this->t('Sports'),
      AthleticsLists::AGE_GROUP => $this->t('Age groups'),
      AthleticsLists::SEASON => $this->t('Seasons'),
      AthleticsLists::FACILITY => $this->t('Facilities, courts and fields'),
    ];
    foreach ($labels as $vid => $label) {
      $url = Url::fromRoute('entity.taxonomy_vocabulary.overview_form', ['taxonomy_vocabulary' => $vid]);
      if ($url->access()) {
        $items[] = [
          '#type' => 'link',
          '#title' => $this->t('Manage @list in Taxonomy', ['@list' => $label]),
          '#url' => $url,
        ];
      }
    }
    return $items ? ['#theme' => 'item_list', '#items' => $items, '#attributes' => ['class' => ['ls-manage-links']]] : [];
  }

  /**
   * Team names from the textarea.
   *
   * @return string[]
   *   Names.
   */
  protected static function teamLines(string $text): array {
    $lines = preg_split('/\R/u', $text) ?: [];
    return array_values(array_filter(array_map('trim', $lines), 'strlen'));
  }

  /**
   * The sport picked on this request (submitted value, else the saved one).
   */
  protected function selectedSport(FormStateInterface $form_state, array $sports, int $fallback): int {
    $input = $form_state->getUserInput();
    if (isset($input['sport_tid']) && isset($sports[(int) $input['sport_tid']])) {
      return (int) $input['sport_tid'];
    }
    return $fallback;
  }

  /**
   * Age group choices for a sport.
   *
   * Age groups with no sport set fit every sport. The league's saved age
   * group stays listed while its sport is picked. A submitted age group
   * that does not fit stays listed too, so validateForm() can explain the
   * problem instead of Drupal's generic "illegal choice" error.
   */
  protected function ageGroupChoices(FormStateInterface $form_state, ?array $league, int $sportTid): array {
    $keep = [];
    if ($league && (int) $league['sport_tid'] === $sportTid) {
      $keep[] = (int) $league['age_group_tid'];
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
    $element = $form['details']['age_group_tid'];
    // Leave out the empty "- Choose -" option that Drupal adds.
    $count = count(array_filter(array_keys($element['#options']), static fn($key) => $key !== ''));
    $sport = $this->lists->label((int) $form_state->getValue('sport_tid'));
    $response = new AjaxResponse();
    $response->addCommand(new ReplaceCommand('#ls-age-group', $element));
    $response->addCommand(new AnnounceCommand((string) $this->formatPlural($count,
      'Age group list updated: 1 age group for @sport.',
      'Age group list updated: @count age groups for @sport.',
      ['@sport' => $sport]), 'polite'));
    return $response;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->get('mode') !== 'teams') {
      $sport = (int) $form_state->getValue('sport_tid');
      $age = (int) $form_state->getValue('age_group_tid');
      $league = $form_state->get('league');
      $unchanged = $league && (int) $league['sport_tid'] === $sport && (int) $league['age_group_tid'] === $age;
      if ($sport && $age && !$unchanged && !$this->lists->ageGroupFitsSport($age, $sport)) {
        $form_state->setErrorByName('age_group_tid', $this->t('@age is not an age group for @sport. Choose an age group listed for @sport, or add @sport to the age group in Athletics settings.', [
          '@age' => $this->lists->label($age),
          '@sport' => $this->lists->label($sport),
        ]));
      }
    }
    $teams = $this->submittedTeams($form_state);
    if (count($teams) < 2 || count($teams) > 40) {
      $form_state->setErrorByName('teams', $this->t('Enter 2 to 40 teams, one per line.'));
    }
    $lower = array_map('mb_strtolower', $teams);
    $dupes = array_unique(array_diff_assoc($lower, array_unique($lower)));
    if ($dupes) {
      $form_state->setErrorByName('teams', $this->t('Each team name must be different. Repeated: @names.', ['@names' => implode(', ', $dupes)]));
    }
    foreach ($teams as $name) {
      if (mb_strlen($name) > 128) {
        $form_state->setErrorByName('teams', $this->t('Team names can be up to 128 characters.'));
        break;
      }
    }
    $league = $form_state->get('league');
    if ($league && ($blocked = $this->storage->blockedTeamRemovals($league, $teams))) {
      $form_state->setErrorByName('teams', $this->t('These teams have games and cannot be removed: @names. Delete or change their games first.', ['@names' => implode(', ', $blocked)]));
    }
    $length = (int) $form_state->getValue('game_length');
    if ($length < GameOverlap::MIN_LENGTH || $length > GameOverlap::MAX_LENGTH) {
      $form_state->setErrorByName('game_length', $this->t('Enter a game length from @min to @max minutes.', ['@min' => GameOverlap::MIN_LENGTH, '@max' => GameOverlap::MAX_LENGTH]));
    }
    $style = (string) $form_state->getValue('standings_style');
    $rule = (string) $form_state->getValue('tiebreak');
    if ($style === 'points' && $rule !== 'pts_h2h_gd') {
      $form_state->setErrorByName('tiebreak', $this->t('Points standings use the "Points (W3/T1/L0)" tiebreaker.'));
    }
    if ($style === 'games_back' && $rule === 'pts_h2h_gd') {
      $form_state->setErrorByName('tiebreak', $this->t('Games back standings use a "Win %" tiebreaker.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $league = $form_state->get('league');
    $courts = [];
    foreach ((array) $form_state->getValue('courts') as $group) {
      if (is_array($group)) {
        $courts = array_merge($courts, array_values(array_filter($group)));
      }
    }
    $style = (string) $form_state->getValue('standings_style');
    $values = [
      'name' => $form_state->getValue('name'),
      'sport_tid' => $form_state->getValue('sport_tid'),
      'age_group_tid' => $form_state->getValue('age_group_tid'),
      'season_tid' => $form_state->getValue('season_tid'),
      'courts' => $courts,
      'standings_style' => $style,
      'ties_allowed' => $style === 'points' || $form_state->getValue('ties_allowed'),
      'tiebreak' => $form_state->getValue('tiebreak'),
      'game_length' => (int) $form_state->getValue('game_length'),
    ];
    if ($form_state->get('mode') === 'teams') {
      // Details are not on this tab: keep them exactly as saved.
      $values = array_intersect_key($league, $values);
    }
    $id = $this->storage->save($values, $this->submittedTeams($form_state), $league['id'] ?? NULL);
    if ($league && $form_state->get('mode') === 'teams') {
      $this->messenger()->addStatus($this->t('Teams saved.'));
      $form_state->setRedirect('league_schedule.teams', ['league_schedule_league' => $id]);
    }
    elseif ($league) {
      $this->messenger()->addStatus($this->t('League saved.'));
      $form_state->setRedirect('league_schedule.schedule', ['league_schedule_league' => $id]);
    }
    else {
      $this->messenger()->addStatus($this->t('League created as a draft. Next, build the schedule.'));
      $form_state->setRedirect('league_schedule.build', ['league_schedule_league' => $id]);
    }
  }


  /**
   * Team names from the form, or the saved teams when not on this tab.
   */
  protected function submittedTeams(FormStateInterface $form_state): array {
    $league = $form_state->get('league');
    if ($league && $form_state->get('mode') === 'details') {
      return array_values(array_column($league['teams'], 'name'));
    }
    return self::teamLines((string) $form_state->getValue('teams'));
  }

}
