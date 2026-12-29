<?php

declare(strict_types=1);

namespace Drupal\league_schedule\Form;

use Drupal\Core\Form\BaseFormIdInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\league_schedule\LeagueStorage;
use Drupal\park_rec_athletics\AthleticsLists;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Score entry and correction for one game.
 */
class ScoreForm extends FormBase implements BaseFormIdInterface {

  /**
   * Game ID when embedded on Athletics > Schedules & results, else 0.
   */
  protected int $inlineGame = 0;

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
    return $this->inlineGame ? 'league_schedule_score_form_' . $this->inlineGame : 'league_schedule_score_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getBaseFormId(): string {
    return 'league_schedule_score_form';
  }

  /**
   * Embeds this form for one game (one Save per game, stays on the page).
   */
  public function setInline(int $game_id): static {
    $this->inlineGame = $game_id;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?array $league_schedule_league = NULL, $game = NULL): array {
    $league = $this->storage->load($league_schedule_league['id'], TRUE);
    $g = $league['games'][(int) $game] ?? NULL;
    if (!$g) {
      throw new NotFoundHttpException();
    }
    $form_state->set('league_id', $league['id']);
    $form_state->set('game_id', $g['id']);
    $form_state->set('ties', $league['ties_allowed']);
    $label = $this->lists->sportDefaults($league['sport_tid'])['score_label'];
    $home = $this->storage->teamName($league, $g['home_team']);
    $away = $this->storage->teamName($league, $g['away_team']);
    $form_state->set('label', $home . ' vs. ' . $away);
    if (!$this->inlineGame) {
      $form['#title'] = $this->t('Score: @home vs. @away', ['@home' => $home, '@away' => $away]);
    }
    $form['#attached']['library'][] = 'league_schedule/admin';
    $form['#attributes']['class'][] = 'ls-score-form';

    $form['game'] = [
      '#access' => !$this->inlineGame,
      '#type' => 'item',
      '#title' => $this->t('Game'),
      '#plain_text' => implode(' · ', array_filter([
        LeagueStorage::formatDate($g['game_date']),
        LeagueStorage::formatTime($g['game_time']),
        $g['court_tid'] ? $this->lists->place($g['court_tid']) : '',
      ])),
    ];
    if (LeagueStorage::isScored($g)) {
      $form['current'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Current score: @home @h, @away @a. Saving a different score corrects it; the change is logged.', [
          '@home' => $home,
          '@h' => $g['home_score'],
          '@away' => $away,
          '@a' => $g['away_score'],
        ]),
      ];
    }
    $form['scores'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Final score (@label)', ['@label' => $label]),
      '#attributes' => ['class' => ['ls-score-fields']],
    ];
    foreach (['home' => $home, 'away' => $away] as $side => $name) {
      $form['scores'][$side . '_score'] = [
        '#type' => 'number',
        '#title' => $this->t('@team (@side) @label', [
          '@team' => $name,
          '@side' => $side === 'home' ? $this->t('home') : $this->t('away'),
          '@label' => mb_strtolower($label),
        ]),
        '#min' => 0,
        '#max' => 9999,
        '#step' => 1,
        '#default_value' => $g[$side . '_score'],
        '#attributes' => ['inputmode' => 'numeric'],
      ];
    }
    $form['scores']['rule'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $league['ties_allowed'] ? $this->t('Ties are allowed in this league.') : $this->t('Ties are not allowed in this league.'),
      '#attributes' => ['class' => ['description']],
    ];
    // Many small forms on one page: each keeps its own button.
    $row = $this->inlineGame ? 'save_row' : 'actions';
    $form[$row] = ['#type' => $this->inlineGame ? 'container' : 'actions'];
    $form[$row]['submit'] = [
      '#type' => 'submit',
      '#value' => LeagueStorage::isScored($g) ? $this->t('Save corrected score') : $this->t('Save score'),
      '#button_type' => 'primary',
      '#attributes' => ['class' => ['usa-button']] + ($this->inlineGame ? ['aria-label' => (LeagueStorage::isScored($g) ? $this->t('Save corrected score') : $this->t('Save score')) . ': ' . $home . ' vs. ' . $away] : []),
    ];
    if (!$this->inlineGame) {
      $form['actions']['back'] = [
        '#type' => 'link',
        // Not "Cancel": that word is for games here.
        '#title' => $this->t('Back to the league'),
        '#url' => Url::fromRoute('league_schedule.schedule', ['league_schedule_league' => $league['id']]),
        '#attributes' => ['class' => ['button']],
      ];
    }
    if (LeagueStorage::isScored($g)) {
      // Away from Save, and closed: it is for mistakes only.
      $form['remove'] = [
        '#type' => 'details',
        '#title' => $this->t('Entered on the wrong game?'),
        '#weight' => 200,
      ];
      $form['remove']['clear'] = [
        '#type' => 'submit',
        '#name' => 'clear',
        '#value' => $this->t('Remove this score'),
        '#submit' => ['::clearSubmit'],
        '#limit_validation_errors' => [],
        '#attributes' => ['class' => ['usa-button', 'usa-button--outline']] + ($this->inlineGame ? ['aria-label' => $this->t('Remove this score') . ': ' . $home . ' vs. ' . $away] : []),
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $h = $form_state->getValue('home_score');
    $a = $form_state->getValue('away_score');
    if ($h === '' || $h === NULL) {
      $form_state->setErrorByName('home_score', $this->t('Enter both scores.'));
    }
    if ($a === '' || $a === NULL) {
      $form_state->setErrorByName('away_score', $this->t('Enter both scores.'));
    }
    if ($h !== '' && $a !== '' && $h !== NULL && $a !== NULL && (int) $h === (int) $a && !$form_state->get('ties')) {
      $form_state->setErrorByName('home_score', $this->t('Ties are not allowed in this league. Check the scores.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $leagueId = (int) $form_state->get('league_id');
    $changed = $this->storage->saveScore($leagueId, (int) $form_state->get('game_id'), (int) $form_state->getValue('home_score'), (int) $form_state->getValue('away_score'));
    if ($this->inlineGame) {
      // Stay on Schedules & results (Drupal returns to the current URL).
      $this->messenger()->addStatus($changed ? $this->t('Score saved: @game. Standings are updated.', ['@game' => $form_state->get('label')]) : $this->t('No changes: @game.', ['@game' => $form_state->get('label')]));
      return;
    }
    $this->messenger()->addStatus($changed ? $this->t('Score saved. Standings are updated.') : $this->t('No changes.'));
    $form_state->setRedirect('league_schedule.schedule', ['league_schedule_league' => $leagueId]);
  }

  /**
   * Clears the score.
   */
  public function clearSubmit(array &$form, FormStateInterface $form_state): void {
    $leagueId = (int) $form_state->get('league_id');
    $this->storage->saveScore($leagueId, (int) $form_state->get('game_id'), NULL, NULL);
    if ($this->inlineGame) {
      $this->messenger()->addStatus($this->t('Score cleared: @game. Standings are updated.', ['@game' => $form_state->get('label')]));
      return;
    }
    $this->messenger()->addStatus($this->t('Score cleared. Standings are updated.'));
    $form_state->setRedirect('league_schedule.schedule', ['league_schedule_league' => $leagueId]);
  }

}
