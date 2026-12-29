<?php

declare(strict_types=1);

namespace Drupal\league_schedule\Form;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\league_schedule\LeagueAccess;
use Drupal\league_schedule\LeagueStorage;
use Drupal\league_schedule\Scheduler;
use Drupal\park_rec_athletics\AthleticsLists;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Rainout or change: cancel, move or bring back a day of games.
 *
 * Three questions on one page, for someone who is not technical: where, what
 * happens, and which games. The website changes right away, and the last
 * change can be undone. Coaches and teams are told in another system.
 */
class ChangeDayForm extends FormBase {

  use AutowireTrait;

  public function __construct(
    #[Autowire(service: 'league_schedule.storage')]
    protected LeagueStorage $storage,
    #[Autowire(service: 'league_schedule.scheduler')]
    protected Scheduler $scheduler,
    #[Autowire(service: 'league_schedule.access')]
    protected LeagueAccess $access,
    #[Autowire(service: 'park_rec_athletics.lists')]
    protected AthleticsLists $lists,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'league_schedule_change_day';
  }

  /**
   * The games of a day without a score that this person may change.
   *
   * @return array<int, array>
   *   Games by ID, with "league", "place" (facility ID), "teams" and "where".
   */
  protected function games(string $date, int $only = 0): array {
    $out = [];
    foreach ($this->storage->listLeagues(['status' => ['draft', 'published']]) as $row) {
      if (($only && $row['id'] !== $only) || !$this->access->canEditSchedule($row)) {
        continue;
      }
      $league = $this->storage->load($row['id']);
      foreach ($league['games'] as $id => $g) {
        if ($g['game_date'] === $date && !LeagueStorage::isScored($g)) {
          $out[$id] = $g + [
            'league' => $row['name'],
            'place' => $this->lists->facilityOf($g['court_tid']),
            'teams' => $this->storage->teamName($league, $g['home_team']) . ' vs. ' . $this->storage->teamName($league, $g['away_team']),
            'where' => $g['court_tid'] ? $this->lists->place($g['court_tid']) : (string) $this->t('No place yet'),
          ];
        }
      }
    }
    uasort($out, fn(array $a, array $b): int => [$this->lists->label($a['place']), $a['game_time'], $a['court_tid']] <=> [$this->lists->label($b['place']), $b['game_time'], $b['court_tid']]);
    return $out;
  }

  /**
   * The coming days with games, today included.
   *
   * @return array<string, array{on: int, canceled: int}>
   *   Number of games without a score, by day.
   */
  protected function days(int $only): array {
    $out = [];
    $today = date('Y-m-d');
    foreach ($this->storage->listLeagues(['status' => ['draft', 'published']]) as $row) {
      if (($only && (int) $row['id'] !== $only) || !$this->access->canEditSchedule($row)) {
        continue;
      }
      foreach ($this->storage->load((int) $row['id'])['games'] as $g) {
        if ($g['game_date'] >= $today && !LeagueStorage::isScored($g)) {
          $out[$g['game_date']] ??= ['on' => 0, 'canceled' => 0];
          $out[$g['game_date']][$g['canceled'] ? 'canceled' : 'on']++;
        }
      }
    }
    ksort($out);
    return $out;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attributes']['class'][] = 'pra-simple';
    $form['#attached']['library'][] = 'league_schedule/change_day';
    if ($form_state->get('done')) {
      return $this->done($form, $form_state);
    }
    $query = $this->getRequest()->query;
    $date = (string) $query->get('date', '');
    $only = (int) $query->get('league', 0);
    $days = $this->days($only);
    // Opens on the next day with games, which is today on a game day.
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $date) && strlen($date) === 10 ? $date : (string) (array_key_first(array_filter($days, static fn(array $n): bool => $n['on'] > 0)) ?? array_key_first($days) ?? date('Y-m-d'));
    $games = $this->games($date, $only);
    $form_state->set('date', $date);
    $form['day'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['pra-row']],
      'date' => ['#type' => 'date', '#title' => $this->t('Day'), '#default_value' => $date],
      'show' => ['#type' => 'submit', '#value' => $this->t('Show this day'), '#name' => 'show', '#submit' => ['::showDay'], '#limit_validation_errors' => [['date']]],
    ];
    $form_state->set('only', $only);
    if ($days) {
      $links = [];
      foreach ($days as $day => $n) {
        $links[] = [
          'url' => Url::fromRoute('league_schedule.change_day', [], ['query' => array_filter(['date' => $day, 'league' => $only])]),
          'day' => LeagueStorage::formatDate($day),
          'games' => $n['on'] ? $this->formatPlural($n['on'], '1 game', '@count games') : $this->t('canceled'),
          'here' => $day === $date,
        ];
      }
      $form['days'] = ['#type' => 'inline_template', '#template' => '<nav class="pra-days" aria-label="{{ title }}"><strong>{{ title }}</strong>{% set first = links|length > 12 ? 6 : 12 %}{% macro day(l) %}<li><a href="{{ l.url }}"{% if l.here %} aria-current="date"{% endif %}>{{ l.day }} <span>({{ l.games }})</span></a></li>{% endmacro %}{% import _self as m %}<ul>{% for l in links|slice(0, first) %}{{ m.day(l) }}{% endfor %}</ul>{% if links|length > first %}<details><summary>{{ more }}</summary><ul>{% for l in links|slice(first) %}{{ m.day(l) }}{% endfor %}</ul></details>{% endif %}</nav>', '#context' => ['title' => $this->t('Days with games'), 'more' => $this->t('Show @count later days', ['@count' => count($links) - 6]), 'links' => $links]];
    }
    $form['which'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('@day. @games', [
      '@day' => LeagueStorage::formatDate($date),
      '@games' => $games ? $this->formatPlural(count($games), '1 game without a score.', '@count games without a score.') : $this->t('No games to change. Pick another day.'),
    ])];
    if (!$games) {
      return $form;
    }

    $places = [];
    foreach ($games as $g) {
      $places[$g['place']] = ($places[$g['place']] ?? 0) + 1;
    }
    $fields = [];
    foreach ($games as $g) {
      if (preg_match('/\b(field|pitch|diamond)\b/i', $this->lists->label($g['court_tid']))) {
        $fields[$g['place']] = TRUE;
      }
    }
    $one = $only || count($places) === 1;
    $form['places_title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('1. Where?')];
    if ($fields && count($places) > 1) {
      $form['fields'] = ['#type' => 'html_tag', '#tag' => 'button', '#value' => $this->t('Pick all outdoor fields'), '#attributes' => ['type' => 'button', 'class' => ['button'], 'data-pra-fields' => implode(' ', array_keys($fields)), 'hidden' => 'hidden']];
    }
    $form['places'] = ['#type' => 'container', '#tree' => TRUE, '#attributes' => ['class' => ['pra-choices'], 'role' => 'group', 'aria-label' => $this->t('Where?')]];
    foreach ($places as $tid => $count) {
      $form['places'][$tid] = [
        '#type' => 'checkbox',
        '#title' => $tid ? $this->lists->label($tid) : $this->t('No place yet'),
        '#description' => $this->formatPlural($count, '1 game', '@count games'),
        '#default_value' => $one,
        '#attributes' => ['data-pra-pick' => $tid],
      ];
    }

    $canceled = array_filter($games, static fn(array $g): bool => $g['canceled']);
    $what = ['cancel' => [$this->t('Cancel them'), $this->t('You can pick a new day later')], 'move' => [$this->t('Move them to another day'), $this->t('Same times, same places')]];
    if ($canceled) {
      $what['restore'] = [$this->t('Put canceled games back on'), $this->t('Same day, same times')];
    }
    $form['what_title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('2. What happens to the games?')];
    $form['what'] = ['#type' => 'container', '#attributes' => ['class' => ['pra-choices'], 'role' => 'radiogroup', 'aria-label' => $this->t('What happens to the games?')]];
    foreach ($what as $key => [$title, $help]) {
      $form['what'][$key] = ['#type' => 'radio', '#title' => $title, '#description' => $help, '#return_value' => $key, '#default_value' => count($canceled) === count($games) ? 'restore' : 'cancel', '#parents' => ['what']];
    }
    $form['new_date'] = [
      '#type' => 'date',
      '#title' => $this->t('New day'),
      '#states' => ['visible' => [':input[name="what"]' => ['value' => 'move']]],
    ];

    $form['games_title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('3. Check the games')];
    $form['games_help'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Uncheck a game that stays as it is.')];
    $form['pick'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Pick a place first.'), '#attributes' => ['data-pra-empty' => '', 'hidden' => 'hidden']];
    $form['games'] = ['#type' => 'container', '#tree' => TRUE, '#attributes' => ['class' => ['pra-games'], 'role' => 'group', 'aria-label' => $this->t('Games')]];
    foreach ($games as $id => $g) {
      $form['games'][$id] = [
        '#type' => 'checkbox',
        '#title' => LeagueStorage::formatTime($g['game_time']) . ' ' . $g['teams'] . ($g['canceled'] ? ' (' . $this->t('canceled') . ')' : ''),
        '#description' => $g['where'] . '. ' . $g['league'],
        '#default_value' => TRUE,
        '#prefix' => '<div data-pra-place="' . $g['place'] . '" data-pra-canceled="' . (int) $g['canceled'] . '">',
        '#suffix' => '</div>',
      ];
    }
    // Not "actions": the button stays under the games, where people look.
    $form['go'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save the change'),
      '#name' => 'go',
      '#button_type' => 'primary',
      '#attributes' => ['class' => ['pra-go'], 'data-pra-go' => '', 'aria-describedby' => 'pra-now'],
      // Read before the button is pressed, and with it by a screen reader.
      '#prefix' => '<p class="pra-now" id="pra-now"><strong>' . $this->t('This changes the website right away.') . '</strong> ' . $this->t('Visitors see it as soon as you press the button. You can undo it on the next screen.') . '</p>',
    ];
    return $form;
  }

  /**
   * What was changed, what visitors see, and Undo.
   */
  protected function done(array $form, FormStateInterface $form_state): array {
    $done = $form_state->get('done');
    $form['message'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $done['message'], '#attributes' => ['class' => ['pra-done'], 'role' => 'status', 'tabindex' => '-1', 'data-pra-done' => '']];
    if ($done['items']) {
      $form['seen_title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('What visitors see now')];
      $form['seen'] = ['#type' => 'inline_template', '#template' => '<ul class="pra-seen">{% for i in items %}<li><span><strong>{{ i.teams }}</strong><br>{{ i.when }}. {{ i.where }}</span>{% if i.badge %}<strong class="{{ badge }}">{{ i.badge }}</strong>{% endif %}</li>{% endfor %}</ul>', '#context' => ['items' => $done['items'], 'badge' => $done['what'] === 'cancel' ? 'pra-canceled' : '']];
    }
    $form['row'] = ['#type' => 'container', '#attributes' => ['class' => ['pra-row']]];
    $home = Url::fromRoute('park_rec_athletics.athletics');
    if (count($done['leagues']) === 1) {
      $form['row']['league'] = ['#type' => 'link', '#title' => $this->t('Back to @league', ['@league' => reset($done['leagues'])]), '#url' => Url::fromRoute('league_schedule.schedule', ['league_schedule_league' => array_key_first($done['leagues'])]), '#attributes' => ['class' => ['button', 'button--primary']]];
    }
    $form['row']['home'] = ['#type' => 'link', '#title' => count($done['leagues']) === 1 ? $this->t('Athletics main page') : $this->t('Done'), '#url' => $home, '#attributes' => ['class' => count($done['leagues']) === 1 ? ['button'] : ['button', 'button--primary']]];
    if ($done['before']) {
      $form['row']['undo'] = ['#type' => 'submit', '#value' => $this->t('Undo'), '#name' => 'undo', '#submit' => ['::undo'], '#limit_validation_errors' => []];
    }
    return $form;
  }

  /**
   * The checked games at the checked places.
   */
  protected function chosen(FormStateInterface $form_state): array {
    $places = array_filter((array) $form_state->getValue('places'));
    $checked = array_filter((array) $form_state->getValue('games'));
    $restore = $form_state->getValue('what') === 'restore';
    $cancel = $form_state->getValue('what') === 'cancel';
    return array_filter(
      $this->games((string) $form_state->get('date'), (int) $form_state->get('only')),
      static fn(array $g): bool => isset($places[$g['place']], $checked[$g['id']]) && (!$restore || $g['canceled']) && (!$cancel || !$g['canceled']),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (($form_state->getTriggeringElement()['#name'] ?? '') !== 'go') {
      return;
    }
    if (!array_filter((array) $form_state->getValue('places'))) {
      $form_state->setErrorByName('places', $this->t('Pick at least one place.'));
      return;
    }
    $games = $this->chosen($form_state);
    if (!$games) {
      $form_state->setErrorByName('games', $this->t('No games are left to change. Check at least one game.'));
      return;
    }
    $what = (string) $form_state->getValue('what');
    $date = (string) $form_state->getValue('new_date');
    if ($what === 'move') {
      if ($date === '') {
        $form_state->setErrorByName('new_date', $this->t('Pick the new day.'));
        return;
      }
      if ($date < date('Y-m-d') || $date === $form_state->get('date')) {
        $form_state->setErrorByName('new_date', $this->t('Pick a later day.'));
        return;
      }
    }
    if ($what === 'cancel') {
      return;
    }
    $day = $what === 'move' ? $date : (string) $form_state->get('date');
    $problems = $this->problems($games, $day);
    if (!$problems) {
      return;
    }
    $names = implode('; ', array_map(static fn(array $g): string => $g['teams'], array_slice(array_intersect_key($games, $problems), 0, 4, TRUE)));
    $text = $this->formatPlural(count($problems), 'Nothing was changed yet. 1 game does not fit on @day, because a team or the place is already busy then: @names.', 'Nothing was changed yet. @count games do not fit on @day, because a team or the place is already busy then: @names.', [
      '@day' => LeagueStorage::formatDate($day),
      '@names' => $names . (count($problems) > 4 ? '; ' . $this->t('and more') : ''),
    ]);
    if ($what === 'move') {
      $free = $this->freeDay($games, $day);
      $text .= ' ' . ($free ? $this->t('All of them fit on @day.', ['@day' => LeagueStorage::formatDate($free)]) : $this->t('Pick another day, or move fewer games at a time.'));
    }
    $form_state->setErrorByName($what === 'move' ? 'new_date' : 'games', $text);
  }

  /**
   * The games that do not fit on a day.
   *
   * @return array<int, string>
   *   Why, by game ID.
   */
  protected function problems(array $games, string $day): array {
    $out = [];
    foreach (array_unique(array_column($games, 'league_id')) as $id) {
      $league = $this->storage->load((int) $id);
      $all = $league['games'];
      foreach ($games as $gid => $g) {
        if (isset($all[$gid])) {
          $all[$gid]['canceled'] = FALSE;
          $all[$gid]['game_date'] = $day;
        }
      }
      // Only that day matters, and it is much faster.
      $all = array_filter($all, static fn(array $g): bool => $g['game_date'] === $day);
      foreach ($this->scheduler->conflicts($league, array_values($all)) as $c) {
        foreach ($c['type'] === 'error' ? array_intersect($c['games'], array_keys($games)) : [] as $gid) {
          $out[$gid] = $c['message'];
        }
      }
    }
    return $out;
  }

  /**
   * The first day after a day on which all of these games fit, or ''.
   */
  protected function freeDay(array $games, string $day): string {
    $try = new \DateTimeImmutable($day);
    for ($i = 0; $i < 21; $i++) {
      $try = $try->modify('+1 day');
      if (!$this->problems($games, $try->format('Y-m-d'))) {
        return $try->format('Y-m-d');
      }
    }
    return '';
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $games = $this->chosen($form_state);
    $what = (string) $form_state->getValue('what');
    $date = (string) $form_state->getValue('new_date');
    $before = $items = [];
    foreach ($games as $id => $g) {
      $before[$id] = ['league_id' => $g['league_id'], 'game_date' => $g['game_date'], 'canceled' => $g['canceled'], 'note' => $g['note']];
      $values = match ($what) {
        'move' => ['game_date' => $date, 'canceled' => FALSE, 'note' => (string) $this->t('Moved from @day', ['@day' => LeagueStorage::formatDate($g['game_date'], 'M j')])],
        'restore' => ['canceled' => FALSE],
        default => ['canceled' => TRUE],
      };
      $this->storage->updateGame((int) $g['league_id'], (int) $id, $values);
      $items[] = [
        'teams' => $g['teams'],
        'when' => trim(LeagueStorage::formatTime($g['game_time']) . ' ' . LeagueStorage::formatDate($what === 'move' ? $date : $g['game_date'])),
        'where' => $g['where'],
        'badge' => match ($what) {
          'move' => $values['note'],
          'restore' => '',
          default => $this->t('Canceled'),
        },
      ];
    }
    $n = count($games);
    $message = match ($what) {
      'move' => $this->formatPlural($n, '1 game is moved to @day.', '@count games are moved to @day.', ['@day' => LeagueStorage::formatDate($date)]),
      'restore' => $this->formatPlural($n, '1 game is back on.', '@count games are back on.'),
      default => $this->formatPlural($n, '1 game is canceled.', '@count games are canceled.'),
    };
    $form_state->set('done', ['what' => $what, 'message' => (string) $message, 'items' => $items, 'before' => $before, 'leagues' => array_column($games, 'league', 'league_id')]);
    $form_state->setRebuild();
  }

  /**
   * Puts the games back as they were.
   */
  public function undo(array &$form, FormStateInterface $form_state): void {
    $done = $form_state->get('done');
    foreach ($done['before'] as $id => $values) {
      $this->storage->updateGame((int) $values['league_id'], (int) $id, array_diff_key($values, ['league_id' => 0]));
    }
    $form_state->set('done', ['what' => 'undo', 'message' => (string) $this->formatPlural(count($done['before']), 'Undone. 1 game is as it was.', 'Undone. @count games are as they were.'), 'items' => [], 'before' => [], 'leagues' => $done['leagues']]);
    $form_state->setRebuild();
  }

  /**
   * Opens another day.
   */
  public function showDay(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('league_schedule.change_day', [], ['query' => array_filter(['date' => (string) $form_state->getValue('date'), 'league' => (int) $form_state->get('only')])]);
  }

}
