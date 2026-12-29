<?php

declare(strict_types=1);

namespace Drupal\league_schedule\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\league_schedule\LeagueStorage;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Archive or restore a league (and its tournaments).
 */
class LeagueArchiveForm extends ConfirmFormBase {

  /**
   * The league.
   */
  protected array $league = [];

  /**
   * 'archive' or 'restore'.
   */
  protected string $mode = 'archive';

  public function __construct(protected LeagueStorage $storage) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('league_schedule.storage'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'league_schedule_archive_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->mode === 'restore'
      ? $this->t('Restore %name?', ['%name' => $this->league['name']])
      : $this->t('Archive %name?', ['%name' => $this->league['name']]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    if ($this->mode === 'restore') {
      return $this->t('Shows this league and the playoffs archived with it to the public again. It goes back to its status before archiving: @status.', [
        '@status' => LeagueStorage::statusLabels()[$this->league['status']] ?? $this->league['status'],
      ]);
    }
    return $this->t('Hides this league and its playoffs from the public. Data is kept. You can restore it anytime.');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->mode === 'restore' ? $this->t('Restore league') : $this->t('Archive league');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return Url::fromRoute('league_schedule.list', [], $this->mode === 'restore' ? ['query' => ['view' => 'archived']] : []);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?array $league_schedule_league = NULL, string $mode = 'archive'): array {
    $this->league = $league_schedule_league;
    $this->mode = $mode === 'restore' ? 'restore' : 'archive';
    $form = parent::buildForm($form, $form_state);
    if (($this->mode === 'restore') !== (bool) $this->league['archived']) {
      $form['description'] = ['#markup' => '<p>' . ($this->mode === 'restore' ? $this->t('This league is not archived.') : $this->t('This league is already archived.')) . '</p>'];
      $form['actions']['submit']['#access'] = FALSE;
      return $form;
    }
    $items = [];
    foreach ($this->storage->leagueTournaments($this->league['id']) as $t) {
      $affected = $this->mode === 'restore' ? (int) $t['archived_with_league'] === 1 : !(int) $t['archived'];
      if ($affected) {
        $items[] = ['#plain_text' => $t['name']];
      }
    }
    $form['tournaments'] = [
      '#theme' => 'item_list',
      '#title' => $this->mode === 'restore' ? $this->t('Tournaments restored with it') : $this->t('Tournaments archived with it'),
      '#items' => $items,
      '#empty' => $this->t('None. This league has no playoffs.'),
      '#weight' => 5,
    ];
    $form['actions']['submit']['#attributes']['class'][] = 'usa-button';
    $form['actions']['cancel']['#attributes']['class'][] = 'usa-button';
    $form['actions']['cancel']['#attributes']['class'][] = 'usa-button--outline';
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if ($this->mode === 'restore') {
      $n = $this->storage->restore($this->league['id']);
      $this->messenger()->addStatus($this->formatPlural($n, 'Restored %name and 1 tournament. They are public again.', 'Restored %name and @count tournaments. They are public again.', ['%name' => $this->league['name']]));
      $form_state->setRedirect('league_schedule.list');
      return;
    }
    $n = $this->storage->archive($this->league['id']);
    $this->messenger()->addStatus($this->formatPlural($n, 'Archived %name and 1 tournament. They are hidden from the public.', 'Archived %name and @count tournaments. They are hidden from the public.', ['%name' => $this->league['name']]));
    $form_state->setRedirect('league_schedule.list', [], ['query' => ['view' => 'archived']]);
  }

}
