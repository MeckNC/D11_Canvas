<?php

declare(strict_types=1);

namespace Drupal\league_schedule\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\league_schedule\LeagueAccess;
use Drupal\league_schedule\LeagueStorage;
use Drupal\league_schedule\Scheduler;
use Drupal\park_rec_athletics\AthleticsLists;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Manual builder: add or edit one game.
 *
 * League admins can change everything. Scorekeepers with "Edit league game
 * schedule" can move a game (date, time, court) but not change its teams.
 */
class GameForm extends FormBase {

  public function __construct(
    protected LeagueStorage $storage,
    protected Scheduler $scheduler,
    protected LeagueAccess $access,
    protected AthleticsLists $lists,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('league_schedule.storage'),
      $container->get('league_schedule.scheduler'),
      $container->get('league_schedule.access'),
      $container->get('park_rec_athletics.lists'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'league_schedule_game_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?array $league_schedule_league = NULL, $game = NULL): array {
    $league = $this->storage->load($league_schedule_league['id'], TRUE);
    $g = NULL;
    if ($game !== NULL) {
      $g = $league['games'][(int) $game] ?? NULL;
      if (!$g) {
        throw new NotFoundHttpException();
      }
    }
    $admin = $this->access->isAdmin();
    $form_state->set('league_id', $league['id']);
    $form_state->set('game_id', $g['id'] ?? NULL);
    $form_state->set('full', $admin);
    $form['#attached']['library'][] = 'league_schedule/admin';
    if ($g) {
      $form['#title'] = $this->t('Move or change game: @g', ['@g' => $this->storage->describeGame($league, $g)]);
    }

    // The conflict that brought a person here, in the same words.
    $problems = $g && !$form_state->getUserInput() ? array_filter($this->scheduler->conflicts($league, array_values($league['games']), (int) $g['id']), static fn(array $c): bool => $c['type'] === 'error') : [];
    if ($problems) {
      $form['problem'] = ['#type' => 'inline_template', '#template' => '<div class="pra-problem" role="note"><strong>{{ title }}</strong>{% for p in problems %}<p>{{ p }}</p>{% endfor %}<p>{{ help }}</p></div>', '#context' => ['title' => $this->t('This game has a conflict'), 'problems' => array_unique(array_column($problems, 'message')), 'help' => $this->t('Pick another date, time or place for this game.')]];
    }

    $teams = array_map(static fn($t) => $t['name'], $league['teams']);
    $courts = [];
    foreach (array_unique(array_merge($league['courts'], $g && $g['court_tid'] ? [$g['court_tid']] : [])) as $tid) {
      $courts[$tid] = $this->lists->place($tid);
    }
    if ($admin) {
      $form['home_team'] = [
        '#type' => 'select',
        '#title' => $this->t('Home team'),
        '#options' => $teams,
        '#required' => TRUE,
        '#default_value' => $g['home_team'] ?? NULL,
      ];
      $form['away_team'] = [
        '#type' => 'select',
        '#title' => $this->t('Away team'),
        '#options' => $teams,
        '#required' => TRUE,
        '#default_value' => $g['away_team'] ?? NULL,
      ];
    }
    else {
      $form['teams'] = [
        '#type' => 'item',
        '#title' => $this->t('Teams'),
        '#plain_text' => $this->storage->describeGame($league, $g),
      ];
    }
    $form['game_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Date'),
      '#required' => TRUE,
      '#default_value' => $g['game_date'] ?? NULL,
    ];
    $form['game_time'] = [
      '#type' => 'date',
      '#title' => $this->t('Start time'),
      '#attributes' => ['type' => 'time', 'step' => 300],
      '#required' => TRUE,
      '#default_value' => $g['game_time'] ?? NULL,
      '#description' => $this->t('Games in this league last @n minutes. A game that overlaps another at the same place is a conflict.', ['@n' => $this->scheduler->gameLength($league)]),
    ];
    $form['court_tid'] = [
      '#type' => 'select',
      '#title' => $this->t('Place'),
      '#options' => $courts,
      '#empty_option' => $this->t('- Not set -'),
      '#default_value' => $g['court_tid'] ?? NULL,
    ];
    if ($g && !LeagueStorage::isScored($g)) {
      $form['canceled'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('This game is canceled'),
        '#default_value' => $g['canceled'],
        '#description' => $this->t('Visitors see "Canceled". Turn this off when the game is on again.'),
      ];
    }
    if ($admin) {
      $form['note'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Note'),
        '#maxlength' => 255,
        '#default_value' => $g['note'] ?? '',
        '#description' => $this->t('Optional, shown with the game. For example "Moved from Nov. 3, 2026 (rain)".'),
      ];
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $g ? $this->t('Save game') : $this->t('Add game'),
      '#button_type' => 'primary',
      '#attributes' => ['class' => ['usa-button']],
    ];
    $form['actions']['back'] = [
      '#type' => 'link',
      // Not "Cancel": that word is for games here.
      '#title' => $this->t('Back to the league'),
      '#url' => Url::fromRoute('league_schedule.schedule', ['league_schedule_league' => $league['id']]),
      '#attributes' => ['class' => ['button']],
    ];
    if ($g && $admin) {
      // Away from Save, and closed: a game that is not played is canceled.
      $form['remove'] = [
        '#type' => 'details',
        '#title' => $this->t('Delete this game'),
        '#weight' => 200,
        'help' => ['#markup' => '<p>' . $this->t('Delete a game only when it was added by mistake. It disappears from the website. For rain or a closed gym, check "This game is canceled" above, so that visitors know.') . '</p>'],
      ];
      $form['remove']['delete'] = [
        '#type' => 'submit',
        '#value' => $this->t('Delete game'),
        '#submit' => ['::deleteSubmit'],
        '#limit_validation_errors' => [],
        '#attributes' => ['class' => ['button--danger', 'usa-button', 'usa-button--secondary']],
      ];
    }
    return $form;
  }

  /**
   * The edited game's values.
   */
  protected function values(FormStateInterface $form_state): array {
    $values = [
      'game_date' => (string) $form_state->getValue('game_date'),
      'game_time' => substr((string) $form_state->getValue('game_time'), 0, 5),
      'court_tid' => (int) $form_state->getValue('court_tid'),
    ];
    if ($form_state->hasValue('canceled')) {
      $values['canceled'] = (bool) $form_state->getValue('canceled');
    }
    if ($form_state->get('full')) {
      $values += [
        'home_team' => (int) $form_state->getValue('home_team'),
        'away_team' => (int) $form_state->getValue('away_team'),
        'note' => (string) $form_state->getValue('note'),
      ];
    }
    return $values;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->getTriggeringElement()['#value'] == $this->t('Delete game')) {
      return;
    }
    $values = $this->values($form_state);
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $values['game_time'])) {
      $form_state->setErrorByName('game_time', $this->t('Enter a start time.'));
      return;
    }
    if (isset($values['home_team']) && $values['home_team'] === $values['away_team']) {
      $form_state->setErrorByName('away_team', $this->t('Choose two different teams.'));
      return;
    }
    $league = $this->storage->load((int) $form_state->get('league_id'), TRUE);
    $gameId = $form_state->get('game_id');
    $games = $league['games'];
    $current = $gameId ? $games[$gameId] : ['id' => 0, 'home_score' => NULL, 'away_score' => NULL];
    $games[$gameId ?: 0] = array_merge($current, $values);
    $conflicts = $this->scheduler->conflicts($league, array_values($games), (int) ($gameId ?: 0));
    $warnings = [];
    foreach ($conflicts as $c) {
      if ($c['type'] === 'error') {
        $form_state->setErrorByName('game_time', $this->t('Conflict: @m Choose another date, time or place.', ['@m' => $c['message']]));
      }
      else {
        $warnings[] = $c['message'];
      }
    }
    $form_state->set('warnings', $warnings);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $leagueId = (int) $form_state->get('league_id');
    $gameId = $form_state->get('game_id');
    if ($gameId) {
      $changes = $this->storage->updateGame($leagueId, (int) $gameId, $this->values($form_state));
      $this->messenger()->addStatus($changes ? $this->t('Game saved.') : $this->t('No changes.'));
    }
    else {
      $this->storage->addGame($leagueId, $this->values($form_state));
      $this->messenger()->addStatus($this->t('Game added.'));
    }
    foreach ($form_state->get('warnings') ?? [] as $warning) {
      $this->messenger()->addWarning($this->t('Please check: @m', ['@m' => $warning]));
    }
    $form_state->setRedirect('league_schedule.schedule', ['league_schedule_league' => $leagueId]);
  }

  /**
   * Deletes the game.
   */
  public function deleteSubmit(array &$form, FormStateInterface $form_state): void {
    $leagueId = (int) $form_state->get('league_id');
    $this->storage->deleteGame($leagueId, (int) $form_state->get('game_id'));
    $this->messenger()->addStatus($this->t('Game deleted.'));
    $form_state->setRedirect('league_schedule.schedule', ['league_schedule_league' => $leagueId]);
  }

}
