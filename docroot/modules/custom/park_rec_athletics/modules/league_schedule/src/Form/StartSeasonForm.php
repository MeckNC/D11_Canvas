<?php

declare(strict_types=1);

namespace Drupal\league_schedule\Form;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\Core\Ajax\InvokeCommand;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\league_schedule\LeagueStorage;
use Drupal\league_schedule\Scheduler;
use Drupal\league_schedule\Season;
use Drupal\park_rec_athletics\AthleticsLists;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Start a season: copies a league, with new teams and new dates.
 *
 * Sport, age group, rules, courts, days and times come from the old league.
 * The new one is a draft with a schedule; a person looks at it and publishes.
 */
class StartSeasonForm extends FormBase {

  use AutowireTrait;

  public function __construct(
    #[Autowire(service: 'league_schedule.storage')]
    protected LeagueStorage $storage,
    #[Autowire(service: 'league_schedule.scheduler')]
    protected Scheduler $scheduler,
    #[Autowire(service: 'park_rec_athletics.lists')]
    protected AthleticsLists $lists,
    protected EntityTypeManagerInterface $terms,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'league_schedule_start_season';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attributes']['class'][] = 'pra-simple';
    $form['#attached']['library'][] = 'park_rec_athletics/home';
    $id = (int) $this->getRequest()->query->get('league', 0);
    $league = $id ? $this->storage->load($id, TRUE) : NULL;
    if (!$league) {
      return $this->chooseLeague($form);
    }
    $form_state->set('from', $id);
    $old = self::oldSeason($league, $this->lists->label($league['season_tid']));
    // 52 weeks keeps the day of the week.
    $first = $old['first'] !== '' ? (new \DateTimeImmutable($old['first']))->modify('+364 days')->format('Y-m-d') : '';
    $new = self::suggest($league, $old, $first);
    $form['intro'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Copying @league. The rules, places, days and times stay the same. Change what is different.', ['@league' => $league['name']])];
    $form['start_date'] = [
      '#type' => 'date',
      '#title' => $this->t('First day of games'),
      '#description' => $this->t('The season, the league name and the days with no games follow this day.'),
      '#required' => TRUE,
      '#default_value' => $first ?: NULL,
      '#ajax' => ['callback' => '::follow', 'event' => 'change', 'progress' => ['type' => 'none'], 'disable-refocus' => TRUE],
      '#limit_validation_errors' => [],
    ];
    // What was filled in by the site. A field that a person changed stays.
    $form['filled'] = ['#type' => 'hidden', '#default_value' => json_encode($new), '#attributes' => ['data-pra-filled' => '']];
    $form['live'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => '', '#attributes' => ['role' => 'status', 'class' => ['pra-live']]];
    $form['season'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Season'),
      '#required' => TRUE,
      '#maxlength' => 100,
      '#default_value' => $new['season'],
    ];
    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('League name'),
      '#description' => $this->t('Visitors see this name.'),
      '#required' => TRUE,
      '#maxlength' => 255,
      '#default_value' => $new['name'],
    ];
    $form['teams'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Teams'),
      '#description' => $this->t('One team on each line. You can paste a list. These are the teams of the old season.'),
      '#required' => TRUE,
      '#rows' => max(6, min(16, count($league['teams']) + 1)),
      '#default_value' => implode("\n", array_column($league['teams'], 'name')),
    ];
    $form['when'] = ['#type' => 'item', '#title' => $this->t('Days, times and places'), '#markup' => $this->summary($league)];
    $form['skip'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Days with no games'),
      '#description' => $this->t('Holidays, for example. Check these days, and empty what you do not need.'),
      '#tree' => TRUE,
      '#attributes' => ['class' => ['pra-skip']],
    ];
    $rows = max(count($new['skip']), count($league['settings']['skip'] ?? [])) + 2;
    for ($i = 0; $i < $rows; $i++) {
      $form['skip'][$i] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['pra-row']],
        'date' => ['#type' => 'date', '#title' => $this->t('Day'), '#default_value' => $new['skip'][$i]['date'] ?? NULL],
        'reason' => ['#type' => 'textfield', '#title' => $this->t('Why'), '#size' => 24, '#maxlength' => 100, '#default_value' => $new['skip'][$i]['reason'] ?? ''],
      ];
    }
    $form['go'] = [
      '#type' => 'submit',
      '#value' => $this->t('Make the schedule'),
      '#button_type' => 'primary',
      '#attributes' => ['class' => ['pra-go']],
      '#suffix' => '<p>' . $this->t('Visitors see nothing until you publish the league on the next screen.') . '</p>',
    ];
    return $form;
  }

  /**
   * The old season: its name, its first day and how many days it lasted.
   */
  protected static function oldSeason(array $league, string $label): array {
    $dates = array_filter(array_column($league['games'], 'game_date'));
    $first = (string) ($dates ? min($dates) : ($league['settings']['start_date'] ?? ''));
    $length = $dates ? (int) (new \DateTimeImmutable(min($dates)))->diff(new \DateTimeImmutable(max($dates)))->format('%a') : 120;
    return ['label' => $label, 'first' => $first, 'length' => $length];
  }

  /**
   * The season, name and days off that go with a first day.
   */
  protected static function suggest(array $league, array $old, string $first): array {
    if ($first === '') {
      return ['season' => '', 'name' => $league['name'], 'skip' => []];
    }
    $season = Season::label($old['label'], $old['first'], $first);
    return [
      'season' => $season,
      'name' => Season::name($league['name'], $old['label'], $season),
      'skip' => Season::skip($league['settings']['skip'] ?? [], $first, $old['length']),
    ];
  }

  /**
   * Fills in the season, the name and the days off for a new first day.
   */
  public function follow(array &$form, FormStateInterface $form_state): AjaxResponse {
    $response = new AjaxResponse();
    $input = $form_state->getUserInput();
    $first = (string) ($input['start_date'] ?? '');
    $league = $this->storage->load((int) $form_state->get('from'), TRUE);
    // While a year is typed, the browser sends days like 0002-12-29.
    if (!$league || !\DateTimeImmutable::createFromFormat('!Y-m-d', $first) || $first < '2000') {
      return $response;
    }
    $was = json_decode((string) ($input['filled'] ?? ''), TRUE) ?: [];
    $new = self::suggest($league, self::oldSeason($league, $this->lists->label($league['season_tid'])), $first);
    foreach (['season', 'name'] as $key) {
      if (trim((string) ($input[$key] ?? '')) === ($was[$key] ?? '')) {
        $response->addCommand(new InvokeCommand('[name="' . $key . '"]', 'val', [$new[$key]]));
      }
    }
    $mine = array_values(array_filter((array) ($input['skip'] ?? []), static fn($r): bool => !empty($r['date']) || !empty($r['reason'])));
    if ($mine == ($was['skip'] ?? [])) {
      foreach (array_keys((array) ($input['skip'] ?? [])) as $i) {
        foreach (['date', 'reason'] as $key) {
          $response->addCommand(new InvokeCommand('[name="skip[' . (int) $i . '][' . $key . ']"]', 'val', [$new['skip'][$i][$key] ?? '']));
        }
      }
    }
    else {
      $new['skip'] = $was['skip'] ?? [];
    }
    $response->addCommand(new InvokeCommand('[data-pra-filled]', 'val', [json_encode($new)]));
    $response->addCommand(new HtmlCommand('.pra-live', $this->t('Season: @season. Check the days with no games below.', ['@season' => $new['season']])));
    return $response;
  }

  /**
   * First: which league is copied.
   */
  protected function chooseLeague(array $form): array {
    $groups = [];
    foreach ($this->storage->listLeagues(['status' => ['published', 'completed'], 'archived' => 'all']) as $row) {
      $groups[$this->lists->label($row['season_tid']) ?: (string) $this->t('No season')][$row['id']] = $row['name'];
    }
    foreach ($groups as &$group) {
      natcasesort($group);
    }
    unset($group);
    $new = Url::fromRoute('league_schedule.add');
    if ($groups) {
      $form['league'] = [
        '#type' => 'select',
        '#title' => $this->t('Which league do you want to run again?'),
        '#options' => $groups,
        '#empty_option' => $this->t('Pick a league'),
        '#required' => TRUE,
      ];
      $form['next'] = [
        '#type' => 'submit',
        '#value' => $this->t('Next'),
        '#button_type' => 'primary',
        '#submit' => ['::next'],
        '#attributes' => ['class' => ['pra-go']],
      ];
    }
    $form['new'] = ['#type' => 'inline_template', '#template' => '<p>{{ text }} <a href="{{ url }}">{{ link }}</a></p>', '#context' => [
      'text' => $this->t('Is it a league that never played before?'),
      'url' => $new,
      'link' => $this->t('Set up a new league'),
    ]];
    return $form;
  }

  /**
   * Opens the second step.
   */
  public function next(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('league_schedule.start_season', [], ['query' => ['league' => (int) $form_state->getValue('league')]]);
  }

  /**
   * "Tuesdays and Thursdays. 5:30 p.m. and 6:30 p.m. ..." in plain words.
   */
  protected function summary(array $league): string {
    $s = $league['settings'];
    $and = function (array $items): string {
      $last = array_pop($items);
      return $items ? implode(', ', $items) . ' ' . $this->t('and') . ' ' . $last : (string) $last;
    };
    $lines = [];
    if (!empty($s['days'])) {
      $days = Scheduler::days();
      $lines[] = $and(array_map(static fn($d): string => (string) ($days[$d] ?? ''), $s['days']));
    }
    if (!empty($s['times'])) {
      $lines[] = $and(array_map([LeagueStorage::class, 'formatTime'], $s['times']));
    }
    $courts = $s['courts'] ?? $league['courts'];
    if ($courts) {
      $lines[] = implode('; ', array_map(fn($c): string => $this->lists->place((int) $c), $courts));
    }
    if (!empty($s['games_per_team'])) {
      $lines[] = (string) $this->formatPlural((int) $s['games_per_team'], '1 game for each team', '@count games for each team');
    }
    return implode('<br>', array_map(static fn(string $l): string => htmlspecialchars($l), $lines ?: [(string) $this->t('Not set. You pick them on the next screen.')]));
  }

  /**
   * The team names, one per line.
   *
   * @return string[]
   *   Names.
   */
  protected static function teams(FormStateInterface $form_state): array {
    return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $form_state->getValue('teams')) ?: []), 'strlen'));
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!$form_state->get('from')) {
      return;
    }
    $teams = self::teams($form_state);
    if (count($teams) < 2) {
      $form_state->setErrorByName('teams', $this->t('Enter at least two teams, one on each line.'));
    }
    $twice = array_unique(array_diff_assoc(array_map('mb_strtolower', $teams), array_unique(array_map('mb_strtolower', $teams))));
    if ($twice) {
      $form_state->setErrorByName('teams', $this->t('This team is listed twice: @team.', ['@team' => $teams[array_key_first($twice)]]));
    }
    foreach ($teams as $team) {
      if (mb_strlen($team) > 128) {
        $form_state->setErrorByName('teams', $this->t('A team name is too long: @team.', ['@team' => mb_strimwidth($team, 0, 60, '…')]));
      }
    }
    $first = (string) $form_state->getValue('start_date');
    $season = trim((string) $form_state->getValue('season'));
    if (!Season::fits($season, $first)) {
      $form_state->setErrorByName('season', $this->t('The season is @season, but the first day is @day. Change one of them.', ['@season' => $season, '@day' => LeagueStorage::formatDate($first)]));
    }
    $far = $first !== '' ? (new \DateTimeImmutable($first))->modify('+1 year')->format('Y-m-d') : '';
    foreach ((array) $form_state->getValue('skip') as $i => $row) {
      if ($first !== '' && !empty($row['date']) && ($row['date'] < $first || $row['date'] > $far)) {
        $form_state->setErrorByName("skip][$i][date", $this->t('@day is not in this season. Change it or empty it.', ['@day' => LeagueStorage::formatDate($row['date'])]));
      }
    }
    $name = trim((string) $form_state->getValue('name'));
    foreach ($this->storage->listLeagues(['archived' => 'all']) as $row) {
      if (mb_strtolower($row['name']) === mb_strtolower($name)) {
        $form_state->setErrorByName('name', $this->t('There is already a league with this name. Change the season or the name.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $old = $this->storage->load((int) $form_state->get('from'), TRUE);
    $teams = self::teams($form_state);
    $id = $this->storage->save(['name' => (string) $form_state->getValue('name'), 'season_tid' => $this->season((string) $form_state->getValue('season'))] + $old, $teams);
    $skip = [];
    foreach ((array) $form_state->getValue('skip') as $row) {
      if (!empty($row['date'])) {
        $skip[$row['date']] = ['date' => $row['date'], 'reason' => trim((string) $row['reason'])];
      }
    }
    ksort($skip);
    $settings = ['start_date' => (string) $form_state->getValue('start_date'), 'end_date' => '', 'skip' => array_values($skip)] + $old['settings'];
    // As many rounds as before, also with another number of teams.
    $was = count($old['teams']) - 1;
    if (!empty($settings['games_per_team']) && $was > 0 && $settings['games_per_team'] % $was === 0) {
      $settings['games_per_team'] = min(60, intdiv((int) $settings['games_per_team'], $was) * (count($teams) - 1));
    }
    $this->storage->saveSettings($id, $settings);
    $here = ['league_schedule_league' => $id];
    if (empty($settings['days']) || empty($settings['times']) || empty($settings['courts']) || empty($settings['games_per_team'])) {
      $this->messenger()->addStatus($this->t('The league is copied. Now pick the days and times.'));
      $form_state->setRedirect('league_schedule.build', $here);
      return;
    }
    $league = $this->storage->load($id, TRUE);
    $result = $this->scheduler->generate($league, $settings);
    $games = [];
    foreach ($result['games'] as $i => $g) {
      $games[] = $g + ['id' => -1 - $i];
    }
    $errors = array_merge($result['errors'], array_column(array_filter($this->scheduler->conflicts($league, $games), static fn(array $c): bool => $c['type'] === 'error'), 'message'));
    if ($errors || !$games) {
      $this->messenger()->addWarning($this->t('The league is copied, but there is no schedule yet: @why Change the days, times or places and try again.', ['@why' => implode(' ', array_slice(array_map('strval', $errors), 0, 3))]));
      $form_state->setRedirect('league_schedule.build', $here);
      return;
    }
    $this->storage->replaceSchedule($id, $result['games'], (string) $this->t('Schedule built from @league: @n games.', ['@league' => $old['name'], '@n' => count($games)]));
    $this->messenger()->addStatus($this->t('The schedule is ready: @n games, from @from to @to. Look it over, then press "Publish this league".', [
      '@n' => count($games),
      '@from' => LeagueStorage::formatDate(min(array_column($games, 'game_date'))),
      '@to' => LeagueStorage::formatDate(max(array_column($games, 'game_date'))),
    ]));
    $form_state->setRedirect('league_schedule.schedule', $here);
  }

  /**
   * The season with this name; made when it is new.
   */
  protected function season(string $name): int {
    $storage = $this->terms->getStorage('taxonomy_term');
    $name = trim($name);
    $found = $storage->loadByProperties(['vid' => AthleticsLists::SEASON, 'name' => $name]);
    if ($found) {
      return (int) reset($found)->id();
    }
    $term = $storage->create(['vid' => AthleticsLists::SEASON, 'name' => $name]);
    $term->save();
    return (int) $term->id();
  }

}
