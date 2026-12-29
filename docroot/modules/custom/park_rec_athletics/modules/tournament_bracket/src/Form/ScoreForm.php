<?php

declare(strict_types=1);

namespace Drupal\tournament_bracket\Form;

use Drupal\Core\Form\BaseFormIdInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\tournament_bracket\Bracket;
use Drupal\tournament_bracket\BracketRenderer;
use Drupal\tournament_bracket\Icons;
use Drupal\tournament_bracket\TournamentAccess;
use Drupal\tournament_bracket\TournamentStorage;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Enter or correct one game's result (mobile first), and its schedule.
 */
class ScoreForm extends FormBase implements BaseFormIdInterface {

  /**
   * Game ID when embedded on Athletics > Schedules & results, else 0.
   */
  protected int $inlineGame = 0;

  /**
   * Highest score that can be typed.
   */
  public const MAX_SCORE = 999;

  public function __construct(
    protected TournamentStorage $storage,
    protected TournamentAccess $access,
    protected BracketRenderer $renderer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('tournament_bracket.storage'),
      $container->get('tournament_bracket.access'),
      $container->get('tournament_bracket.renderer'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return $this->inlineGame ? 'tournament_bracket_score_form_' . $this->inlineGame : 'tournament_bracket_score_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getBaseFormId(): string {
    return 'tournament_bracket_score_form';
  }

  /**
   * Embeds this form for one game: one Save per game, stays on the page,
   * and date, time and court changes stay on the full score page.
   */
  public function setInline(int $game_id): static {
    $this->inlineGame = $game_id;
    return $this;
  }

  /**
   * Title callback.
   */
  public function title($tournament, $game): string {
    $t = $this->storage->load((int) $tournament);
    $g = $t['games'][(int) $game] ?? NULL;
    if (!$g) {
      return '';
    }
    $played = in_array($g['outcome'], TournamentStorage::RESULT_OUTCOMES, TRUE);
    if (!$played && $this->getRequest()->query->get('set')) {
      return (string) $this->t('Day, time and place: Game @n', ['@n' => $g['number']]);
    }
    return $played
      ? (string) $this->t('Correct result: Game @n', ['@n' => $g['number']])
      : (string) $this->t('Enter score: Game @n', ['@n' => $g['number']]);
  }

  /**
   * Short name for a game: "Semifinal 1", "Final" or "Game 9".
   */
  protected function shortName(array $t, array $g): string {
    if (Bracket::gamesInRound($g['round'], $t['rounds']) <= 4) {
      return (string) Bracket::stageName($g['round'], $g['position'], $t['rounds']);
    }
    return (string) $this->t('Game @n', ['@n' => $g['number']]);
  }

  /**
   * Plain-language warning for a new winner slot (0 = clear), or ''.
   */
  public function effectText(array $t, array $g, int $winner): string {
    $current = in_array($g['outcome'], TournamentStorage::RESULT_OUTCOMES, TRUE) ? $g['winner'] : 0;
    if ($winner === $current) {
      return '';
    }
    $plan = $this->storage->plan($t, $g['id'], $winner);
    $parts = [];
    $cleared = [];
    foreach ($plan['effects'] as $i => $e) {
      $ng = $t['games'][$e['game']];
      if ($i === 0) {
        $new = $this->storage->teamName($t, $e['new_team']);
        $old = $this->storage->teamName($t, $e['old_team']);
        $where = $this->shortName($t, $ng);
        if ($e['new_team'] !== NULL && $e['old_team'] !== NULL) {
          $parts[] = (string) $this->t('Saving will make @new advance to @where instead of @old', [
            '@new' => $new,
            '@old' => $old,
            '@where' => $where,
          ]);
        }
        elseif ($e['new_team'] !== NULL) {
          $parts[] = (string) $this->t('Saving will move @new into @where', ['@new' => $new, '@where' => $where]);
        }
        else {
          $parts[] = (string) $this->t('Saving will clear this result and take @old out of @where', [
            '@old' => $old,
            '@where' => $where,
          ]);
        }
      }
      if ($e['cleared']) {
        $cleared[] = $this->shortName($t, $ng);
      }
    }
    if (!$parts) {
      if ($winner === 0) {
        return (string) $this->t('Saving will clear this result.');
      }
      return '';
    }
    $text = $parts[0];
    if ($cleared) {
      $text .= (string) $this->formatPlural(count($cleared), ' and clear the @games score', ' and clear the scores for @games', ['@games' => implode(', ', $cleared)]);
    }
    return $text . '. ' . (string) $this->t('Both changes go in the change log.');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $tournament = NULL, $game = NULL): array {
    $t = $this->storage->load((int) $tournament);
    $g = $t['games'][(int) $game] ?? NULL;
    if (!$t || !$g) {
      throw new NotFoundHttpException();
    }
    $form_state->set('tid', $t['id']);
    $form_state->set('gid', $g['id']);
    $played = in_array($g['outcome'], TournamentStorage::RESULT_OUTCOMES, TRUE);
    $form_state->set('played', $played);
    $ready = $g['team1'] !== NULL && $g['team2'] !== NULL && $g['outcome'] !== 'bye' && !(!$this->inlineGame && !$played && $this->getRequest()->query->get('set'));
    $a = $this->storage->teamName($t, $g['team1'], $this->renderer->slotPlaceholder($t, $g, 1));
    $b = $this->storage->teamName($t, $g['team2'], $this->renderer->slotPlaceholder($t, $g, 2));
    $seedA = $t['teams'][$g['team1']]['seed'] ?? NULL;
    $seedB = $t['teams'][$g['team2']]['seed'] ?? NULL;

    // Opened from "Set day and place": only the day, time and place.
    $set = !$this->inlineGame && !$played && $this->getRequest()->query->get('set');
    $form['#attributes']['class'][] = 'tb-score';
    $form['#attached']['library'][] = 'tournament_bracket/score';
    foreach (Icons::libraries() as $library) {
      $form['#attached']['library'][] = $library;
    }
    $form['#cache']['tags'] = TournamentStorage::cacheTags($t['id']);

    $context = [$this->renderer->gameLabel($t, $g), $t['name']];
    $when = $this->renderer->whenText($g);
    if ($when !== '') {
      $context[] = $when;
    }
    $form['context'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['class' => ['tb-context']],
      'text' => ['#plain_text' => implode(' · ', $context)],
      // Inline cards on Schedules & results already show this line.
      '#access' => !$this->inlineGame,
    ];
    if ($played) {
      $form['current'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['class' => ['tb-current']],
        'text' => ['#plain_text' => (string) $this->t('Saved result: @r', ['@r' => $this->storage->describeResult($t, $g)])],
      ];
    }

    if (!$ready && !$set) {
      $form['not_ready'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['class' => ['messages', 'messages--warning']],
        'text' => ['#plain_text' => $g['outcome'] === 'bye'
            ? (string) $this->t('This is a bye. The team moves on by itself, so there is no score to enter.')
            : (string) $this->t('This game is waiting for both teams: @a vs @b. Enter the earlier games first.', [
              '@a' => $a,
              '@b' => $b,
            ]),
        ],
      ];
    }

    // The live, polite warning. Text is filled in by score.js from the
    // data attributes, which hold the server-computed effects for each
    // possible winner.
    $form['warn'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => ['tb-warn'],
        'id' => 'tb-warn',
        'role' => 'status',
        'aria-live' => 'polite',
        'data-tb-effect-0' => $ready ? $this->effectText($t, $g, 0) : '',
        'data-tb-effect-1' => $ready ? $this->effectText($t, $g, 1) : '',
        'data-tb-effect-2' => $ready ? $this->effectText($t, $g, 2) : '',
        'data-tb-current' => $played ? (string) $g['winner'] : '0',
      ],
      '#value' => '',
      '#access' => $ready,
    ];

    $form['scores'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Final score (@label)', ['@label' => $t['score_label']]),
      '#attributes' => ['class' => ['tb-scores']],
      '#access' => $ready,
    ];
    foreach ([1 => [$a, $seedA], 2 => [$b, $seedB]] as $slot => [$name, $seed]) {
      $form['scores']['score' . $slot] = [
        '#type' => 'number',
        '#title' => $name,
        '#description' => $seed ? $this->t('Seed @s', ['@s' => $seed]) : NULL,
        '#min' => 0,
        '#max' => self::MAX_SCORE,
        '#step' => 1,
        '#default_value' => $g['score' . $slot],
        '#attributes' => [
          'class' => ['tb-score__input'],
          'inputmode' => 'numeric',
          'pattern' => '[0-9]*',
          'data-tb-score' => (string) $slot,
          'data-tb-team' => $name,
        ],
        '#wrapper_attributes' => ['class' => ['tb-score__team']],
      ];
    }

    $options = [
      'score' => $this->t('By score <span class="tb-byscore" data-tb-byscore>(the higher score wins)</span>'),
      'ff2' => $this->t('Forfeit: @b forfeited, @a wins', ['@a' => $a, '@b' => $b]),
      'ff1' => $this->t('Forfeit: @a forfeited, @b wins', ['@a' => $a, '@b' => $b]),
    ];
    if ($played) {
      $options['clear'] = $this->t('Clear the result (the game has not been played)');
    }
    $default = 'score';
    if ($g['outcome'] === 'forfeit') {
      $default = $g['winner'] === 1 ? 'ff2' : 'ff1';
    }
    $form['result'] = [
      '#type' => 'radios',
      '#title' => $this->t('Winner'),
      '#options' => $options,
      '#default_value' => $default,
      '#attributes' => ['class' => ['tb-winner']],
      '#access' => $ready,
    ];

    if (!$this->inlineGame && $this->access->canSchedule($this->currentUser(), $t) && $g['outcome'] !== 'bye') {
      // Courts of the tournament's facility (published), plus this game's
      // current court even if it was retired or belongs elsewhere.
      $courts = $t['court_list'];
      if ($g['court_tid'] && !isset($courts[$g['court_tid']]) && $g['court'] !== '') {
        $courts[$g['court_tid']] = $g['court'];
      }
      $form['schedule'] = [
        '#type' => 'details',
        '#title' => $this->t('Day, time and place'),
        '#open' => $set || (!$played && $g['game_date'] === ''),
        '#weight' => $set ? -10 : 0,
        '#tree' => TRUE,
        'game_date' => [
          '#type' => 'date',
          '#title' => $this->t('Date'),
          '#default_value' => $g['game_date'],
        ],
        'game_time' => [
          '#type' => 'date',
          '#title' => $this->t('Time'),
          '#default_value' => $g['game_time'],
          '#attributes' => ['type' => 'time', 'step' => 300],
        ],
        'court_tid' => [
          '#type' => 'select',
          '#title' => $this->t('Place'),
          '#options' => $courts,
          '#empty_option' => $this->t('- Not set -'),
          '#empty_value' => 0,
          '#default_value' => $g['court_tid'] ?: 0,
          '#description' => $courts ? NULL : $this->t('This bracket has no facility yet. Pick one on the Edit tab.'),
        ],
        'help' => [
          '#markup' => '<p class="tb-help">' . $this->t('Changes show on the public bracket right away and are logged.') . '</p>',
        ],
      ];
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $ready ? ($played ? $this->t('Save correction') : $this->t('Save score')) : $this->t('Save day, time and place'),
      '#button_type' => 'primary',
      '#access' => $ready || isset($form['schedule']),
    ];
    if ($this->inlineGame) {
      $form['actions']['submit']['#attributes']['aria-label'] = $form['actions']['submit']['#value'] . ': ' . $this->t('Game @n, @a vs @b', ['@n' => $g['number'], '@a' => $a, '@b' => $b]);
      $form['actions']['submit']['#attributes']['class'][] = 'usa-button';
      return $form;
    }
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancel'),
      '#url' => $this->returnUrl($t),
      '#attributes' => ['class' => ['button']],
    ];
    return $form;
  }

  /**
   * Whether an unplayed game was saved "by score" with both scores empty.
   */
  protected function scoresLeftEmpty(FormStateInterface $form_state): bool {
    return !$form_state->get('played')
      && (string) $form_state->getValue('result') === 'score'
      && (string) $form_state->getValue('score1') === ''
      && (string) $form_state->getValue('score2') === '';
  }

  /**
   * Where to go after saving or cancelling.
   */
  protected function returnUrl(array $t): Url {
    $destination = $this->getRequest()->query->get('back');
    if ($destination === 'today') {
      return Url::fromRoute('tournament_bracket.today');
    }
    if ($destination === 'mine') {
      return Url::fromRoute('tournament_bracket.mine');
    }
    return Url::fromRoute('tournament_bracket.games', ['tournament' => $t['id']]);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (empty($form['result']['#access'])) {
      return;
    }
    $choice = (string) $form_state->getValue('result');
    if ($this->scoresLeftEmpty($form_state)) {
      // Unplayed game, no scores typed: only the date, time or court is saved.
      $choice = 'none';
    }
    if ($choice === 'score') {
      $s1 = $form_state->getValue('score1');
      $s2 = $form_state->getValue('score2');
      foreach (['score1' => $s1, 'score2' => $s2] as $key => $value) {
        if ($value === '' || $value === NULL || !preg_match('/^\d+$/', (string) $value)) {
          $form_state->setErrorByName($key, $this->t('Enter a whole number for %team.', ['%team' => $form['scores'][$key]['#title']]));
        }
      }
      if (is_numeric($s1) && is_numeric($s2) && (int) $s1 === (int) $s2) {
        $form_state->setErrorByName('score2', $this->t('A game cannot end in a tie. Single elimination games need a winner. If a team forfeited, choose a forfeit option.'));
      }
    }
    if (!in_array($choice, ['score', 'ff1', 'ff2', 'clear', 'none'], TRUE)) {
      $form_state->setErrorByName('result', $this->t('Choose how the game was won.'));
    }
    $time = (string) ($form_state->getValue(['schedule', 'game_time']) ?? '');
    if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
      $form_state->setErrorByName('schedule][game_time', $this->t('Enter the time like 10:15 a.m.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $tid = (int) $form_state->get('tid');
    $gid = (int) $form_state->get('gid');
    $result = NULL;
    if (!empty($form['result']['#access']) && !$this->scoresLeftEmpty($form_state)) {
      $choice = (string) $form_state->getValue('result');
      $s1 = (int) $form_state->getValue('score1');
      $s2 = (int) $form_state->getValue('score2');
      $result = match ($choice) {
        'score' => ['outcome' => 'score', 'score1' => $s1, 'score2' => $s2, 'winner' => $s1 > $s2 ? 1 : 2],
        'ff2' => ['outcome' => 'forfeit', 'winner' => 1],
        'ff1' => ['outcome' => 'forfeit', 'winner' => 2],
        default => ['outcome' => ''],
      };
    }
    $schedule = isset($form['schedule']) ? (array) $form_state->getValue('schedule') : NULL;
    $report = $this->storage->saveGame($tid, $gid, $result, $schedule);
    $t = $report['t'];
    $g = $t['games'][$gid];

    if (!$report['result_changed'] && !$report['schedule_changed']) {
      $this->messenger()->addStatus($this->t('No changes to save.'));
    }
    if ($report['result_changed']) {
      $this->messenger()->addStatus($this->resultMessage($t, $g, $report));
    }
    if ($report['schedule_changed']) {
      $this->messenger()->addStatus($this->t('Game @n is now set for @when. The public bracket is updated.', [
        '@n' => $g['number'],
        '@when' => rtrim($this->renderer->whenText($g, TRUE), '.') ?: $this->t('no date or time'),
      ]));
    }
    if (!$this->inlineGame) {
      $form_state->setRedirectUrl($this->returnUrl($t));
    }
  }

  /**
   * The status message after a result is saved.
   */
  protected function resultMessage(array $t, array $g, array $report): TranslatableMarkup {
    $log = Url::fromRoute('tournament_bracket.log', ['tournament' => $t['id']])->toString();
    if ($report['type'] === 'cleared') {
      $text = (string) $this->t('Cleared the Game @n result.', ['@n' => $g['number']]);
    }
    else {
      $winner = $this->storage->teamName($t, $g['team' . $g['winner']]);
      $next = $this->storage->nextGame($t, $g);
      if ($next) {
        $when = $this->renderer->whenText($next);
        $text = $when !== ''
          ? (string) $this->t('Saved. @w advances to @where — next game @when.', [
            '@w' => $winner,
            '@where' => $this->shortName($t, $next),
            '@when' => $when,
          ])
          : (string) $this->t('Saved. @w advances to @where.', [
            '@w' => $winner,
            '@where' => $this->shortName($t, $next),
          ]);
      }
      else {
        $text = (string) $this->t('Saved. @w is the champion.', ['@w' => $winner]);
      }
      $text .= ' ' . (string) $this->t('Game @n: @r.', [
        '@n' => $g['number'],
        '@r' => $this->storage->describeResult($t, $g),
      ]);
    }
    $cleared = [];
    foreach ($report['effects'] as $e) {
      if ($e['cleared']) {
        $cleared[] = $this->shortName($t, $t['games'][$e['game']]);
      }
    }
    if ($cleared) {
      $text .= ' ' . (string) $this->formatPlural(count($cleared), 'The @games score was cleared and needs to be entered again.', 'The scores for @games were cleared and need to be entered again.', ['@games' => implode(', ', $cleared)]);
    }
    elseif ($report['effects'] && $report['type'] === 'correction') {
      $text .= ' ' . (string) $this->t('The next game now shows the new team.');
    }
    // Plain text, then a log link. Escaped by the placeholder.
    return $this->t('@text The public bracket is updated. <a href=":log">View change log</a>', [
      '@text' => $text,
      ':log' => $log,
    ]);
  }

}
