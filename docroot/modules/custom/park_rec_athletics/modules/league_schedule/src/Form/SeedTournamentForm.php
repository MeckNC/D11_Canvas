<?php

declare(strict_types=1);

namespace Drupal\league_schedule\Form;

use Drupal\Core\Database\Connection;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\league_schedule\LeagueAccess;
use Drupal\league_schedule\LeagueStorage;
use Drupal\league_schedule\Standings;
use Drupal\park_rec_athletics\AthleticsLists;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Seeds a tournament from the league standings.
 *
 * Only shown when the tournament_bracket module is enabled; uses its public
 * seedFromStandings() service method. Re-seeding is allowed until a
 * tournament game has a score (the tournament module enforces this).
 */
class SeedTournamentForm extends FormBase {

  public function __construct(
    protected LeagueStorage $storage,
    protected Standings $standings,
    protected LeagueAccess $access,
    protected Connection $database,
    protected ?object $tournamentStorage,
    protected AthleticsLists $lists,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('league_schedule.storage'),
      $container->get('league_schedule.standings'),
      $container->get('league_schedule.access'),
      $container->get('database'),
      $container->has('tournament_bracket.storage') ? $container->get('tournament_bracket.storage') : NULL,
      $container->get('park_rec_athletics.lists'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'league_schedule_seed_form';
  }

  /**
   * The tournament storage service.
   */
  protected function tournaments(): object {
    return $this->tournamentStorage;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?array $league_schedule_league = NULL): array {
    $league = $this->storage->load($league_schedule_league['id'], TRUE);
    $form_state->set('league_id', $league['id']);
    $form['#attached']['library'][] = 'league_schedule/admin';
    if (!$this->access->seedingAvailable() || !$this->tournamentStorage) {
      $form['off'] = ['#markup' => '<p>' . $this->t('Turn on the Tournament Bracket module to make brackets.') . '</p>'];
      return $form;
    }
    if (!empty($league['archived'])) {
      $form['archived'] = ['#markup' => '<p>' . $this->t('This league is archived. Restore it to make a bracket.') . '</p>'];
      return $form;
    }
    $rows = $this->standings->compute($league);
    $count = count($rows);
    if ($count < 2) {
      $form['few'] = ['#markup' => '<p>' . $this->t('A league needs at least two teams for a bracket.') . '</p>'];
      return $form;
    }
    $played = count(array_filter($league['games'], [LeagueStorage::class, 'isScored']));
    $remaining = count(array_filter($league['games'], static fn(array $g): bool => !$g['canceled'])) - $played;
    $form['intro'] = [
      '#markup' => '<p>' . $this->t('The standings become the bracket: first place is seed 1. You can make it again until a playoff game has a score.') . '</p>'
        . ($remaining ? '<p class="messages messages--warning">' . $this->formatPlural($remaining, '1 league game has no score yet. The standings may still change.', '@count league games have no score yet. The standings may still change.') . '</p>' : ''),
    ];

    $options = ['new' => $this->t('Make a new bracket')];
    $locked = [];
    $q = $this->database->select('tournament_bracket_tournament', 't')
      ->fields('t', ['id', 'name', 'status'])
      ->condition('sport_tid', $league['sport_tid'])
      ->condition('age_group_tid', $league['age_group_tid'])
      ->condition('status', 'finished', '<>')
      ->orderBy('name');
    // 1.1.0: never offer archived tournaments or another league's tournaments.
    $schema = $this->database->schema();
    if ($schema->fieldExists('tournament_bracket_tournament', 'archived')) {
      $q->condition('archived', 0);
    }
    if ($schema->fieldExists('tournament_bracket_tournament', 'league_id')) {
      $q->condition('league_id', [0, $league['id']], 'IN');
    }
    foreach ($q->execute() as $t) {
      $isLocked = $this->tournaments()->isLocked((int) $t->id);
      $options[(int) $t->id] = $isLocked
        ? $this->t('@name (locked: a game has a score)', ['@name' => $t->name])
        : $this->t('@name (replace its teams)', ['@name' => $t->name]);
      if ($isLocked) {
        $locked[] = (int) $t->id;
      }
    }
    $form['target'] = [
      '#type' => 'radios',
      '#title' => $this->t('Bracket'),
      '#options' => $options,
      '#default_value' => 'new',
      '#description' => $this->t('To use a bracket you already have, pick it here.'),
    ];
    foreach ($locked as $id) {
      $form['target'][$id]['#disabled'] = TRUE;
    }
    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#maxlength' => 128,
      '#default_value' => $this->t('@league Playoffs', ['@league' => $league['name']]),
      '#states' => ['visible' => [':input[name="target"]' => ['value' => 'new']]],
    ];
    $sizes = [];
    for ($n = 2; $n <= min(32, $count); $n++) {
      $sizes[$n] = $n === $count ? $this->t('All @n teams', ['@n' => $n]) : $this->t('Top @n teams', ['@n' => $n]);
    }
    $form['size'] = [
      '#type' => 'select',
      '#title' => $this->t('Teams in the playoffs'),
      '#options' => $sizes,
      '#default_value' => min(8, $count, 32),
    ];
    $preview = [];
    foreach (array_slice($rows, 0, 32) as $i => $r) {
      $preview[] = [$i + 1, $r['name'], $r['record']];
    }
    $form['preview'] = [
      '#type' => 'table',
      '#caption' => $this->t('Seed order from the current standings'),
      '#header' => [$this->t('Seed'), $this->t('Team'), $this->t('Record')],
      '#rows' => $preview,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Make the bracket'),
      '#button_type' => 'primary',
      '#attributes' => ['class' => ['usa-button']],
    ];
    return $form;
  }

  /**
   * The facility where the league plays most of its games, or 0.
   */
  protected function facility(array $league): int {
    $count = [];
    foreach ($league['games'] as $g) {
      if ($tid = $g['court_tid'] ? $this->lists->facilityOf($g['court_tid']) : 0) {
        $count[$tid] = ($count[$tid] ?? 0) + 1;
      }
    }
    arsort($count);
    return (int) (array_key_first($count) ?? 0);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->getValue('target') === 'new' && trim((string) $form_state->getValue('name')) === '') {
      $form_state->setErrorByName('name', $this->t('Enter a name for the bracket.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $league = $this->storage->load((int) $form_state->get('league_id'), TRUE);
    $size = (int) $form_state->getValue('size');
    $seeds = array_map(
      static fn($r) => ['name' => $r['name'], 'record' => $r['record']],
      array_slice($this->standings->compute($league), 0, $size),
    );
    $target = $form_state->getValue('target');
    $exceptionClass = '\Drupal\tournament_bracket\SeedingException';
    try {
      if ($target === 'new') {
        $id = $this->tournaments()->save([
          'name' => trim((string) $form_state->getValue('name')),
          'sport_tid' => $league['sport_tid'],
          'age_group_tid' => $league['age_group_tid'],
          'season_tid' => $league['season_tid'],
          // Where the league plays, so that games can be put on its courts.
          'facility_tid' => $this->facility($league),
        ], array_column($seeds, 'name'));
      }
      else {
        $id = (int) $target;
      }
      $this->tournaments()->seedFromStandings($id, $seeds, $league['name']);
      // 1.1.0: remember which league the tournament came from, so it is
      // archived and restored with the league.
      if (method_exists($this->tournaments(), 'setLeague')) {
        $this->tournaments()->setLeague($id, (int) $league['id']);
      }
    }
    catch (\Exception $e) {
      if (!($e instanceof $exceptionClass)) {
        throw $e;
      }
      $messages = [
        1 => $this->t('You cannot make brackets.'),
        2 => $this->t('That bracket no longer exists.'),
        3 => $this->t('Seeds are locked because a playoff game has a score.'),
        4 => $this->t('The standings must list two to 32 teams with different names.'),
      ];
      $this->messenger()->addError($messages[$e->getCode()] ?? $this->t('The bracket could not be made.'));
      $form_state->setRebuild();
      return;
    }
    $t = $this->tournaments()->load($id, TRUE);
    $this->storage->log($league['id'], NULL, 'seeding', (string) $this->t('Made the bracket "@t" with the top @n teams.', [
      '@t' => $t['name'] ?? '',
      '@n' => count($seeds),
    ]), array_map(
      fn($i, $s) => [
        'label' => (string) $this->t('Seed @n', ['@n' => $i + 1]),
        'old' => '',
        'new' => $s['name'] . ' (' . $s['record'] . ')',
      ],
      array_keys($seeds),
      $seeds,
    ));
    $this->messenger()->addStatus($this->t('"@t" is ready with @n teams. Now set the day, time and place of each game.', [
      '@t' => $t['name'] ?? '',
      '@n' => count($seeds),
    ]));
    $url = Url::fromRoute('tournament_bracket.games', ['tournament' => $id]);
    $form_state->setRedirectUrl($url->access() ? $url : Url::fromRoute('league_schedule.standings_admin', ['league_schedule_league' => $league['id']]));
  }

}
