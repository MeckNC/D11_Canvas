<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Session\AccountProxyInterface;

/**
 * The one gate every AI action passes (v3.1 chapter 4).
 *
 * Deny by default: the agent must be in the catalog and turned on, the tool
 * must be one of the agent's tools at a tier below A4, AI must not be
 * stopped, and model calls must fit the agent's monthly budget. Every
 * decision is written to the audit log. The model never decides any of
 * this.
 */
final class Gate {

  /**
   * Checks by fixed rules: they ask no model, so "Stop all AI" leaves them on.
   */
  private const RULES = ['site.read', 'links.check'];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly Connection $database,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly AllSites $allSites,
  ) {}

  /**
   * Whether an agent may use a tool now.
   *
   * @param array $context
   *   Optional: entity_type, entity_id, revision_id, detail (string).
   *
   * @return array{0: bool, 1: string}
   *   Allowed, and the reason (written to the audit log when refused).
   */
  public function check(string $agent, string $tool, array $context = []): array {
    $config = $this->configFactory->get('meck_ai_core.settings');
    if (str_starts_with($tool, 'model.')) {
      $this->allSites->refresh();
    }
    $definition = Agents::CATALOG[$agent] ?? NULL;
    $reason = match (TRUE) {
      $this->stopped() && !in_array($tool, self::RULES, TRUE) => 'all AI is stopped',
      $definition === NULL => "unknown agent $agent",
      !$definition['built'] => "$agent is not built on this site",
      empty(($config->get('enabled') ?? [])[$agent]) => "$agent is turned off",
      !isset($definition['tools'][$tool]) => "$agent may not use $tool",
      $definition['tools'][$tool] === 'A4' => "$tool is for people only (A4)",
      default => '',
    };
    if ($reason === '' && str_starts_with($tool, 'model.')) {
      $budget = (float) (($config->get('budgets') ?? [])[$agent] ?? 0);
      $spent = $this->spent($agent);
      if ($spent >= $budget) {
        $reason = sprintf('%s monthly budget used (%.1f of %.1f cents)', $agent, $spent, $budget);
      }
    }
    if ($reason !== '') {
      $this->record($agent, $tool, 'denied', ['detail' => $reason] + $context);
      return [FALSE, $reason];
    }
    return [TRUE, ''];
  }

  /**
   * Like check(), but throws when refused.
   *
   * @throws \Drupal\meck_ai_core\GateDeniedException
   */
  public function require(string $agent, string $tool, array $context = []): void {
    [$ok, $reason] = $this->check($agent, $tool, $context);
    if (!$ok) {
      throw new GateDeniedException($reason);
    }
  }

  /**
   * Writes one audit row.
   *
   * @param array $context
   *   entity_type, entity_id, revision_id, provider, model, tokens, rate
   *   (how much more than usual a token costs), detail (string or array, stored as JSON).
   */
  public function record(string $agent, string $tool, string $outcome, array $context = []): void {
    $tokens = (int) ($context['tokens'] ?? 0);
    $rate = (float) ($this->configFactory->get('meck_ai_core.settings')->get('cents_per_1k_tokens') ?? 0) * (float) ($context['rate'] ?? 1);
    $detail = $context['detail'] ?? NULL;
    try {
      $this->database->insert('meck_ai_audit')->fields([
        'created' => $this->time->getCurrentTime(),
        'agent' => substr($agent, 0, 16),
        'tool' => substr($tool, 0, 64),
        'outcome' => substr($outcome, 0, 32),
        'uid' => (int) $this->currentUser->id(),
        'entity_type' => substr((string) ($context['entity_type'] ?? ''), 0, 32),
        'entity_id' => substr((string) ($context['entity_id'] ?? ''), 0, 64),
        'revision_id' => substr((string) ($context['revision_id'] ?? ''), 0, 64),
        'provider' => substr((string) ($context['provider'] ?? ''), 0, 64),
        'model' => substr((string) ($context['model'] ?? ''), 0, 128),
        'tokens' => $tokens,
        'cost' => round($tokens / 1000 * $rate, 4),
        'detail' => $detail === NULL ? NULL : (is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
      ])->execute();
    }
    catch (\Throwable $e) {
      // The audit table is missing (module being installed): log instead.
      $this->loggerFactory->get('meck_ai_core')->warning('Audit not written (@a @t @o): @m', [
        '@a' => $agent, '@t' => $tool, '@o' => $outcome, '@m' => $e->getMessage(),
      ]);
    }
  }

  /**
   * US cents an agent has used this calendar month (estimate).
   */
  public function spent(string $agent): float {
    $start = strtotime(date('Y-m-01 00:00:00', $this->time->getCurrentTime()));
    try {
      $query = $this->database->select('meck_ai_audit', 'a')
        ->condition('agent', $agent)
        ->condition('created', $start, '>=');
      $query->addExpression('COALESCE(SUM(cost), 0)', 'total');
      return (float) $query->execute()->fetchField();
    }
    catch (\Throwable) {
      return 0.0;
    }
  }

  /**
   * Calls and spend this month, by agent.
   *
   * @return array<string, array{calls: int, denied: int, cost: float}>
   */
  public function monthTotals(): array {
    $start = strtotime(date('Y-m-01 00:00:00', $this->time->getCurrentTime()));
    $out = [];
    try {
      $query = $this->database->select('meck_ai_audit', 'a')
        ->fields('a', ['agent', 'outcome'])
        ->condition('created', $start, '>=');
      $query->addExpression('COUNT(*)', 'n');
      $query->addExpression('COALESCE(SUM(cost), 0)', 'cost');
      $query->groupBy('agent')->groupBy('outcome');
      foreach ($query->execute() as $row) {
        $out[$row->agent] ??= ['calls' => 0, 'denied' => 0, 'cost' => 0.0];
        if ($row->outcome === 'denied') {
          $out[$row->agent]['denied'] += (int) $row->n;
        }
        else {
          $out[$row->agent]['calls'] += (int) $row->n;
        }
        $out[$row->agent]['cost'] += (float) $row->cost;
      }
    }
    catch (\Throwable) {
    }
    return $out;
  }

  /**
   * Turns an agent on or off (also used by the County AI Center form).
   */
  public function setEnabled(string $agent, bool $on): void {
    $config = $this->configFactory->getEditable('meck_ai_core.settings');
    $enabled = $config->get('enabled') ?? [];
    if ($on) {
      $enabled[$agent] = TRUE;
    }
    else {
      unset($enabled[$agent]);
    }
    ksort($enabled);
    $config->set('enabled', $enabled)->save();
    $this->record($agent, 'settings', $on ? 'turned on' : 'turned off');
  }

  /**
   * Stops or resumes all AI.
   */
  public function setStopAll(bool $stop): void {
    $this->configFactory->getEditable('meck_ai_core.settings')->set('stop_all', $stop)->save();
    $this->record('*', 'settings', $stop ? 'stopped all' : 'resumed');
  }

  /**
   * What to do with AI calls no agent claims: 'log' or 'deny'.
   */
  public function unassignedPolicy(): string {
    return $this->configFactory->get('meck_ai_core.settings')->get('unassigned') === 'deny' ? 'deny' : 'log';
  }

  /**
   * Whether an agent's buttons are shown, also while all AI is stopped.
   *
   * They are grayed out then (js/off.js), and the gate refuses the call.
   */
  public function offered(string $agent): bool {
    return !empty(($this->configFactory->get('meck_ai_core.settings')->get('enabled') ?? [])[$agent]);
  }

  /**
   * Whether all AI is stopped, by this site's switch or for all sites.
   */
  public function stopped(): bool {
    return $this->configFactory->get('meck_ai_core.settings')->get('stop_all') || $this->allSites->stopped();
  }

  /**
   * Whether an agent is turned on and AI is not stopped (writes no audit row).
   */
  public function running(string $agent): bool {
    return $this->offered($agent) && !$this->stopped();
  }

  /**
   * Stops AI on every County site, or turns it on (parent site only).
   *
   * Turning it on also clears this site's own switch. The other sites keep
   * theirs.
   */
  public function setStopAllSites(bool $stop): void {
    $this->allSites->set($stop);
    if (!$stop && $this->configFactory->get('meck_ai_core.settings')->get('stop_all')) {
      $this->configFactory->getEditable('meck_ai_core.settings')->set('stop_all', FALSE)->save();
    }
    $this->record('*', 'settings', $stop ? 'stopped on all sites' : 'turned on for all sites');
  }

}
