<?php

declare(strict_types=1);

namespace Drupal\league_schedule\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\league_schedule\LeagueStorage;
use Drupal\league_schedule\Scheduler;
use Drupal\park_rec_athletics\AthleticsLists;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Automatic round-robin schedule builder with a preview step.
 */
class BuildScheduleForm extends FormBase {

  public function __construct(
    protected LeagueStorage $storage,
    protected Scheduler $scheduler,
    protected AthleticsLists $lists,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('league_schedule.storage'),
      $container->get('league_schedule.scheduler'),
      $container->get('park_rec_athletics.lists'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'league_schedule_build_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?array $league_schedule_league = NULL): array {
    $league = $this->storage->load($league_schedule_league['id'], TRUE);
    $form_state->set('league_id', $league['id']);
    $s = $league['settings'];
    $season = $this->lists->seasonDates($league['season_tid']);
    $teamCount = count($league['teams']);
    $scored = count(array_filter($league['games'], [LeagueStorage::class, 'isScored']));
    $unscored = count($league['games']) - $scored;
    $form['#attached']['library'][] = 'league_schedule/admin';

    $form['intro'] = [
      '#markup' => '<p>' . $this->t('Every team plays every other team in turn (round robin). Teams play at most one game a day. Places booked by other leagues or playoffs are skipped. You will see a preview before anything is saved.') . '</p>',
    ];
    if ($teamCount < 2) {
      $form['intro']['#markup'] .= '<p>' . $this->t('Add at least 2 teams on the Teams tab first.') . '</p>';
      return $form;
    }
    if ($league['games']) {
      $form['existing'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $scored
          ? $this->t('This league has @u unscored and @s scored games. Saving a new schedule replaces the @u unscored games and keeps the @s scored games.', [
            '@u' => $unscored,
            '@s' => $scored,
          ])
          : $this->t('This league already has @u games. Saving a new schedule replaces them.', ['@u' => $unscored]),
        '#attributes' => ['class' => ['messages', 'messages--warning']],
      ];
    }

    $form['settings'] = ['#type' => 'container', '#tree' => FALSE];
    $form['settings']['games_per_team'] = [
      '#type' => 'number',
      '#title' => $this->t('Games per team'),
      '#min' => 1,
      '#max' => 60,
      '#required' => TRUE,
      '#default_value' => $s['games_per_team'] ?? ($teamCount - 1),
      '#description' => $this->t('@n teams: @once games each is a single round robin; @twice is a double round robin.', [
        '@n' => $teamCount,
        '@once' => $teamCount - 1,
        '@twice' => 2 * ($teamCount - 1),
      ]),
    ];
    $form['settings']['start_date'] = [
      '#type' => 'date',
      '#title' => $this->t('First game date'),
      '#required' => TRUE,
      '#default_value' => $s['start_date'] ?? ($season['start'] ?: NULL),
    ];
    $form['settings']['end_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Last possible game date'),
      '#default_value' => $s['end_date'] ?? ($season['end'] ?: NULL),
      '#description' => $this->t('Optional. Leave empty to schedule until every game is placed.'),
    ];
    $form['settings']['days'] = [
      '#ls_required_group' => TRUE,
      '#type' => 'checkboxes',
      '#title' => $this->t('Game days'),
      '#options' => Scheduler::days(),
      '#required' => TRUE,
      '#default_value' => $s['days'] ?? [2],
    ];
    $form['settings']['times'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Start times'),
      '#rows' => 4,
      '#required' => TRUE,
      '#default_value' => implode("\n", array_map([LeagueStorage::class, 'formatTime'], $s['times'] ?? [
        '18:00',
        '19:00',
        '20:00',
      ])),
      '#description' => $this->t('One per line, for example 6 p.m. or 6:30 p.m. Games in this league last @n minutes, so start times on one court should be at least @n minutes apart. Change the length on the Details tab.', ['@n' => $this->scheduler->gameLength($league)]),
    ];
    $courtOptions = [];
    foreach ($league['courts'] as $tid) {
      $courtOptions[$tid] = $this->lists->label($tid);
    }
    $form['settings']['courts'] = [
      '#ls_required_group' => TRUE,
      '#type' => 'checkboxes',
      '#title' => $this->t('Places'),
      '#options' => $courtOptions,
      '#required' => TRUE,
      '#default_value' => array_values(array_intersect($s['courts'] ?? array_keys($courtOptions), array_keys($courtOptions))),
      '#description' => $courtOptions ? '' : $this->t('This league has no places yet. Choose them on the Details tab.'),
    ];
    $form['settings']['skip'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Skip dates'),
      '#rows' => 4,
      '#default_value' => implode("\n", array_map(static fn($r) => $r['date'] . ($r['reason'] !== '' ? ' | ' . $r['reason'] : ''), $s['skip'] ?? [])),
      '#description' => $this->t('No games on these dates. One per line as YYYY-MM-DD, optionally followed by | and a reason, for example: 2026-11-26 | Thanksgiving'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['preview'] = [
      '#type' => 'submit',
      '#value' => $this->t('Preview schedule'),
      '#submit' => ['::previewSubmit'],
      '#attributes' => ['class' => ['usa-button']],
    ];

    $result = $form_state->get('result');
    if ($result) {
      $form['preview'] = $this->previewTable($league, $result);
      $form['preview']['#weight'] = 100;
      if (!$result['blocked']) {
        $form['save_actions'] = ['#type' => 'actions', '#weight' => 101];
        $form['save_actions']['save'] = [
          '#type' => 'submit',
          '#value' => $this->t('Save this schedule'),
          '#button_type' => 'primary',
          '#attributes' => ['class' => ['usa-button']],
        ];
      }
    }
    return $form;
  }

  /**
   * Preview of generated games with problems listed first.
   */
  protected function previewTable(array $league, array $result): array {
    $out = [
      '#type' => 'container',
      '#attributes' => ['class' => ['ls-preview'], 'id' => 'ls-preview', 'tabindex' => '-1'],
    ];
    $out['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('Preview: not saved yet')];
    $out['summary'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['role' => 'status'],
      '#value' => $this->t('@g games on @n game days, ending @end.', [
        '@g' => count($result['games']),
        '@n' => $result['nights'],
        '@end' => $result['last_date'] ? LeagueStorage::formatDate($result['last_date']) : '—',
      ]),
    ];
    $problems = $result['errors'];
    foreach ($result['conflicts'] as $c) {
      $problems[] = ($c['type'] === 'error' ? $this->t('Conflict: @message', ['@message' => $c['message']]) : $this->t('Check: @message', ['@message' => $c['message']]));
    }
    $out['problems'] = $problems ? [
      '#theme' => 'item_list',
      '#title' => $result['blocked'] ? $this->t('Fix these before saving') : $this->t('Please check'),
      '#items' => $problems,
      '#attributes' => ['class' => ['ls-conflicts']],
    ] : [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('No conflicts: no team or place is double-booked, and no game is on a skip date.'),
      '#attributes' => ['class' => ['ls-ok']],
    ];
    $rows = [];
    foreach ($result['games'] as $g) {
      $rows[] = [
        LeagueStorage::formatDate($g['game_date']),
        LeagueStorage::formatTime($g['game_time']),
        $this->lists->label($g['court_tid']),
        $this->storage->teamName($league, $g['home_team']),
        $this->storage->teamName($league, $g['away_team']),
      ];
    }
    $out['table'] = [
      '#type' => 'table',
      '#caption' => $this->t('New games'),
      '#header' => [$this->t('Date'), $this->t('Time'), $this->t('Place'), $this->t('Home'), $this->t('Away')],
      '#rows' => $rows,
    ];
    return $out;
  }

  /**
   * Parses the form values into builder settings.
   */
  protected function settings(FormStateInterface $form_state, array &$errors): array {
    $times = [];
    foreach (preg_split('/\R/u', (string) $form_state->getValue('times')) ?: [] as $line) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      $ts = strtotime('2000-01-01 ' . $line);
      if ($ts === FALSE) {
        $errors['times'] = $this->t('"@t" is not a time. Use a format like 6 p.m. or 6:30 p.m.', ['@t' => $line]);
        continue;
      }
      $times[] = date('H:i', $ts);
    }
    $times = array_values(array_unique($times));
    sort($times);
    $skip = [];
    foreach (preg_split('/\R/u', (string) $form_state->getValue('skip')) ?: [] as $line) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      [$date, $reason] = array_map('trim', explode('|', $line, 2) + [1 => '']);
      $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date) ?: \DateTimeImmutable::createFromFormat('!n/j/Y', $date);
      if (!$d) {
        $errors['skip'] = $this->t('"@d" is not a date. Use YYYY-MM-DD.', ['@d' => $date]);
        continue;
      }
      $skip[$d->format('Y-m-d')] = ['date' => $d->format('Y-m-d'), 'reason' => mb_substr($reason, 0, 100)];
    }
    ksort($skip);
    return [
      'games_per_team' => (int) $form_state->getValue('games_per_team'),
      'start_date' => (string) $form_state->getValue('start_date'),
      'end_date' => (string) $form_state->getValue('end_date'),
      'days' => array_values(array_map('intval', array_filter((array) $form_state->getValue('days')))),
      'times' => $times,
      'courts' => array_values(array_map('intval', array_filter((array) $form_state->getValue('courts')))),
      'skip' => array_values($skip),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $errors = [];
    $settings = $this->settings($form_state, $errors);
    foreach ($errors as $field => $message) {
      $form_state->setErrorByName($field, $message);
    }
    if ($settings['end_date'] !== '' && $settings['end_date'] < $settings['start_date']) {
      $form_state->setErrorByName('end_date', $this->t('The last possible game date must be on or after the first game date.'));
    }
    $form_state->set('settings', $settings);
  }

  /**
   * Builds the preview.
   */
  public function previewSubmit(array &$form, FormStateInterface $form_state): void {
    $form_state->set('result', $this->generate($form_state));
    $form_state->setRebuild();
  }

  /**
   * Generates games and checks them together with the scored games kept.
   */
  protected function generate(FormStateInterface $form_state): array {
    $league = $this->storage->load((int) $form_state->get('league_id'), TRUE);
    $settings = $form_state->get('settings');
    $result = $this->scheduler->generate($league, $settings);
    $kept = array_values(array_filter($league['games'], [LeagueStorage::class, 'isScored']));
    $check = $league;
    $check['settings']['skip'] = $settings['skip'];
    $all = $kept;
    foreach ($result['games'] as $i => $g) {
      // Negative IDs mark new games in the conflict list.
      $all[] = $g + ['id' => -1 - $i];
    }
    $conflicts = array_values(array_filter(
      $this->scheduler->conflicts($check, $all),
      static fn($c) => min($c['games']) < 0,
    ));
    $result['conflicts'] = $conflicts;
    $result['settings'] = $settings;
    $result['blocked'] = (bool) $result['errors'] || !$result['games']
      || (bool) array_filter($conflicts, static fn($c) => $c['type'] === 'error');
    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Regenerate so the saved schedule matches the current inputs exactly.
    $result = $this->generate($form_state);
    if ($result['blocked']) {
      $form_state->set('result', $result);
      $form_state->setRebuild();
      $this->messenger()->addError($this->t('The schedule was not saved. Fix the problems listed under the preview.'));
      return;
    }
    $id = (int) $form_state->get('league_id');
    $this->storage->saveSettings($id, $result['settings']);
    $this->storage->replaceSchedule($id, $result['games'], (string) $this->t('Schedule built: @g games, @gp per team, @from to @to.', [
      '@g' => count($result['games']),
      '@gp' => $result['settings']['games_per_team'],
      '@from' => LeagueStorage::formatDate($result['settings']['start_date']),
      '@to' => LeagueStorage::formatDate($result['last_date']),
    ]));
    $this->messenger()->addStatus($this->t('Schedule saved: @g games. You can change any game on this page.', ['@g' => count($result['games'])]));
    $form_state->setRedirect('league_schedule.schedule', ['league_schedule_league' => $id]);
  }

}
