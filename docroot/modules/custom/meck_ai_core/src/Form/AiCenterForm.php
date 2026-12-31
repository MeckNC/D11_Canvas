<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\meck_ai_core\Agents;
use Drupal\meck_ai_core\AllSites;
use Drupal\meck_ai_core\Gate;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The County AI Center: agents, budgets, stop switch, findings, audit log.
 */
final class AiCenterForm extends FormBase {

  public function __construct(
    private readonly Gate $gate,
    private readonly AllSites $allSites,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_ai_core.gate'), $container->get('meck_ai_core.all_sites'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'meck_ai_center';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('meck_ai_core.settings');
    $admin = $this->currentUser()->hasPermission('administer meck ai');
    $enabled = $config->get('enabled') ?? [];
    $budgets = $config->get('budgets') ?? [];
    $totals = $this->gate->monthTotals();

    $form['intro'] = [
      '#markup' => '<p>' . $this->t('Every AI action on this site passes one gate: the agent must be turned on, the tool must be one of its tools, and model calls must fit its monthly budget. AI drafts and checks; people publish. Agents follow the County Enterprise AI Web Platform requirements (v3.1, chapters 4 and 5).') . '</p>',
    ];
    $form['all_sites'] = $this->allSites($admin);
    // On means AI may work: the setting itself, stop_all, is the opposite.
    $form['ai_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable AI Features'),
      '#description' => $this->t('For this site. Press Save after changing it. When this is off, every AI call is refused, whatever the settings below. AI buttons and links stay, grayed out. Checks by fixed rules (accessibility, broken links, dates and times) go on, and a page can be published without the AI review.'),
      '#default_value' => !$config->get('stop_all'),
      '#disabled' => !$admin,
      '#attributes' => ['role' => 'switch', 'class' => ['meck-ai-switch-box']],
      '#attached' => ['library' => ['meck_ai_core/switch']],
    ];
    $form['unassigned'] = [
      '#type' => 'select',
      '#title' => $this->t('AI calls that belong to no agent'),
      '#options' => [
        'log' => $this->t('Allow and log them (proof of concept)'),
        'deny' => $this->t('Refuse them (v3.1 default)'),
      ],
      '#default_value' => $config->get('unassigned') === 'deny' ? 'deny' : 'log',
      '#disabled' => !$admin,
    ];

    $form['agents'] = [
      '#type' => 'table',
      '#caption' => $this->t('Agents (spend this month is an estimate from token counts)'),
      '#header' => [
        $this->t('On'),
        $this->t('Agent'),
        $this->t('Priority'),
        $this->t('Highest tier'),
        $this->t('Tools'),
        $this->t('Calls / refused this month'),
        $this->t('Spent (cents)'),
        $this->t('Budget (cents a month)'),
      ],
      '#sticky' => TRUE,
    ];
    foreach (Agents::CATALOG as $id => $agent) {
      $tiers = array_values($agent['tools']);
      usort($tiers, static fn($a, $b) => strcmp($b, $a));
      $t = $totals[$id] ?? ['calls' => 0, 'denied' => 0, 'cost' => 0.0];
      $form['agents'][$id]['on'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Turn on @id', ['@id' => $id]),
        '#title_display' => 'invisible',
        '#default_value' => !empty($enabled[$id]),
        '#disabled' => !$admin || !$agent['built'],
      ];
      $form['agents'][$id]['label'] = [
        '#markup' => '<strong>' . $id . '</strong> ' . htmlspecialchars($agent['label']) . '<br><small>' . htmlspecialchars($agent['owner'] . ' · ' . $agent['mode']) . ($agent['built'] ? '' : ' · ' . $this->t('not built yet')) . '</small>',
      ];
      $form['agents'][$id]['priority'] = ['#markup' => $agent['priority']];
      $form['agents'][$id]['tier'] = ['#markup' => $tiers ? $tiers[0] . ' ' . Agents::TIERS[$tiers[0]] : '—'];
      $form['agents'][$id]['tools'] = [
        '#markup' => $agent['tools'] ? implode(', ', array_map(static fn($tool, $tier) => "$tool ($tier)", array_keys($agent['tools']), $agent['tools'])) : '—',
      ];
      $form['agents'][$id]['calls'] = ['#markup' => $t['calls'] . ' / ' . $t['denied']];
      $form['agents'][$id]['spent'] = ['#markup' => number_format($t['cost'], 2)];
      $form['agents'][$id]['budget'] = [
        '#type' => 'number',
        '#title' => $this->t('Budget for @id', ['@id' => $id]),
        '#title_display' => 'invisible',
        '#min' => 0,
        '#step' => 1,
        '#size' => 6,
        '#default_value' => (int) ($budgets[$id] ?? 0),
        '#disabled' => !$admin || !$agent['built'],
      ];
    }

    if ($admin) {
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save')];
    }

    $form['findings'] = [
      '#type' => 'details',
      '#title' => $this->t('Open findings (newest 50)'),
      '#open' => TRUE,
      'table' => $this->findingsTable(),
    ];
    $form['audit'] = [
      '#type' => 'details',
      '#title' => $this->t('Audit log (newest 50)'),
      'table' => $this->auditTable(),
    ];
    $form['#cache']['max-age'] = 0;
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer meck ai')) {
      return;
    }
    $config = $this->configFactory()->getEditable('meck_ai_core.settings');
    $before = $config->get('enabled') ?? [];
    $enabled = [];
    $budgets = [];
    foreach ((array) $form_state->getValue('agents') as $id => $row) {
      if (!isset(Agents::CATALOG[$id])) {
        continue;
      }
      if (!empty($row['on']) && Agents::CATALOG[$id]['built']) {
        $enabled[$id] = TRUE;
      }
      $budgets[$id] = max(0, (int) ($row['budget'] ?? 0));
    }
    $stop = !$form_state->getValue('ai_on');
    $config
      ->set('enabled', $enabled)
      ->set('budgets', $budgets)
      ->set('stop_all', $stop)
      ->set('unassigned', $form_state->getValue('unassigned') === 'deny' ? 'deny' : 'log')
      ->save();
    foreach (array_keys(Agents::CATALOG) as $id) {
      if (!empty($before[$id]) !== !empty($enabled[$id])) {
        $this->gate->record($id, 'settings', empty($enabled[$id]) ? 'turned off' : 'turned on');
      }
    }
    $this->messenger()->addStatus($this->gate->stopped() ? $this->t('Saved. All AI is stopped.') : $this->t('Saved.'));
  }

  /**
   * The switch for all sites: an on/off switch on the parent, a note on the others.
   */
  private function allSites(bool $admin): array {
    $stopped = $this->allSites->stopped();
    if (!$this->allSites->isParent()) {
      return $stopped ? [
        '#weight' => -8,
        '#markup' => '<p><strong>' . $this->t('AI is stopped on all County sites, from the parent site (@url).', ['@url' => $this->allSites->parentUrl()]) . '</strong> ' . $this->t('It is turned back on there.') . '</p>',
      ] : [];
    }
    $build = [
      '#type' => 'fieldset',
      '#title' => $this->t('AI on all County sites'),
      '#weight' => -8,
    ];
    if ($admin) {
      // The name stays the same: screen readers say on or off themselves.
      $build['switch'] = [
        '#type' => 'link',
        '#title' => [
          'name' => ['#type' => 'html_tag', '#tag' => 'span', '#value' => $this->t('AI on all County sites'), '#attributes' => ['class' => ['visually-hidden']]],
          'track' => ['#type' => 'html_tag', '#tag' => 'span', '#attributes' => ['class' => ['meck-ai-switch__track'], 'aria-hidden' => 'true']],
          'state' => ['#type' => 'html_tag', '#tag' => 'span', '#value' => $stopped ? $this->t('Off') : $this->t('On'), '#attributes' => ['aria-hidden' => 'true']],
        ],
        '#url' => Url::fromRoute('meck_ai_core.all_sites', ['action' => $stopped ? 'start' : 'stop']),
        '#attributes' => ['class' => ['meck-ai-switch'], 'role' => 'switch', 'aria-checked' => $stopped ? 'false' : 'true'],
        '#attached' => ['library' => ['meck_ai_core/switch']],
      ];
    }
    $build['status'] = [
      '#markup' => '<p>' . ($stopped
        ? '<strong>' . $this->t('AI is stopped on all County sites.') . '</strong>'
        : $this->t('AI is on. Each site also has its own setting.')) . '</p>',
    ];
    return $build;
  }

  /**
   * Newest open findings.
   */
  private function findingsTable(): array {
    $rows = [];
    try {
      $result = \Drupal::database()->select('meck_ai_finding', 'f')
        ->fields('f')
        ->condition('status', ['open', 'fixed_draft'], 'IN')
        ->orderBy('last_seen', 'DESC')
        ->range(0, 50)
        ->execute();
      foreach ($result as $r) {
        $rows[] = [
          $r->agent,
          $r->rule,
          $r->severity,
          ['data' => ['#type' => 'link', '#title' => $r->page_url, '#url' => Url::fromUri(str_starts_with($r->page_url, 'http') ? $r->page_url : 'internal:' . $r->page_url)]],
          mb_strimwidth((string) $r->target, 0, 80, '…'),
          $r->status === 'fixed_draft' ? $this->t('Fixed in a draft') : $this->t('Open'),
          date('M j, g:i a', (int) $r->last_seen),
        ];
      }
    }
    catch (\Throwable) {
    }
    return [
      '#type' => 'table',
      '#header' => [$this->t('Agent'), $this->t('Rule'), $this->t('Severity'), $this->t('Page'), $this->t('Target'), $this->t('Status'), $this->t('Last seen')],
      '#rows' => $rows,
      '#empty' => $this->t('No open findings. Run drush meck-ai:scan.'),
    ];
  }

  /**
   * Newest audit rows.
   */
  private function auditTable(): array {
    $rows = [];
    try {
      $result = \Drupal::database()->select('meck_ai_audit', 'a')
        ->fields('a')
        ->orderBy('id', 'DESC')
        ->range(0, 50)
        ->execute();
      foreach ($result as $r) {
        $rows[] = [
          date('M j, g:i:s a', (int) $r->created),
          $r->agent,
          $r->tool,
          $r->outcome,
          $r->uid,
          trim($r->entity_type . ' ' . $r->entity_id . ($r->revision_id !== '' ? ' rev ' . $r->revision_id : '')),
          trim($r->provider . ' ' . $r->model),
          $r->tokens ?: '',
          mb_strimwidth((string) $r->detail, 0, 120, '…'),
        ];
      }
    }
    catch (\Throwable) {
    }
    return [
      '#type' => 'table',
      '#header' => [$this->t('When'), $this->t('Agent'), $this->t('Tool'), $this->t('Outcome'), $this->t('User'), $this->t('Content'), $this->t('Model'), $this->t('Tokens'), $this->t('Detail')],
      '#rows' => $rows,
      '#empty' => $this->t('Nothing logged yet.'),
    ];
  }

}
