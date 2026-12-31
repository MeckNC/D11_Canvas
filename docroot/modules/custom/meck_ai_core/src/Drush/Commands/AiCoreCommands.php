<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core\Drush\Commands;

use Drupal\meck_ai_core\Agents;
use Drupal\meck_ai_core\Gate;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * County AI Center commands.
 */
final class AiCoreCommands extends DrushCommands {

  public function __construct(
    private readonly Gate $gate,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_ai_core.gate'));
  }

  /**
   * Lists the agents: on or off, built or not, spend this month.
   */
  #[CLI\Command(name: 'meck-ai:agents')]
  public function agents(): int {
    $config = \Drupal::config('meck_ai_core.settings');
    $enabled = $config->get('enabled') ?? [];
    $budgets = $config->get('budgets') ?? [];
    $totals = $this->gate->monthTotals();
    if ($this->gate->stopped()) {
      $this->output()->writeln($config->get('stop_all') ? 'ALL AI IS STOPPED (drush meck-ai:resume to undo).' : 'ALL AI IS STOPPED ON ALL COUNTY SITES (turn it on in the AI Center of the parent site).');
    }
    foreach (Agents::CATALOG as $id => $a) {
      $t = $totals[$id] ?? ['calls' => 0, 'denied' => 0, 'cost' => 0.0];
      $this->output()->writeln(sprintf('%s  %-3s %-4s %-46s %s  %d calls, %d refused, %.2f of %d cents',
        $id,
        !empty($enabled[$id]) ? 'ON' : 'off',
        $a['priority'],
        mb_strimwidth($a['label'], 0, 46),
        $a['built'] ? 'built' : 'not built',
        $t['calls'], $t['denied'], $t['cost'], (int) ($budgets[$id] ?? 0)));
    }
    return self::EXIT_SUCCESS;
  }

  /**
   * Turns agents on, for example: drush meck-ai:enable A05,A10.
   */
  #[CLI\Command(name: 'meck-ai:enable')]
  #[CLI\Argument(name: 'agents', description: 'Agent IDs, comma separated (A01,A02,...).')]
  public function enable(string $agents): int {
    return $this->toggle($agents, TRUE);
  }

  /**
   * Turns agents off.
   */
  #[CLI\Command(name: 'meck-ai:disable')]
  #[CLI\Argument(name: 'agents', description: 'Agent IDs, comma separated.')]
  public function disable(string $agents): int {
    return $this->toggle($agents, FALSE);
  }

  /**
   * Stops all AI on the site at once.
   */
  #[CLI\Command(name: 'meck-ai:stop')]
  public function stop(): int {
    $this->gate->setStopAll(TRUE);
    $this->output()->writeln('All AI stopped.');
    return self::EXIT_SUCCESS;
  }

  /**
   * Undoes meck-ai:stop.
   */
  #[CLI\Command(name: 'meck-ai:resume')]
  public function resume(): int {
    $this->gate->setStopAll(FALSE);
    $this->output()->writeln($this->gate->stopped() ? 'This site is on, but AI is still stopped on all County sites (AI Center of the parent site).' : 'AI resumed (agents that are turned on may run).');
    return self::EXIT_SUCCESS;
  }

  /**
   * Shared code for enable/disable.
   */
  private function toggle(string $list, bool $on): int {
    $ids = array_filter(array_map(static fn($v) => strtoupper(trim($v)), explode(',', $list)));
    $status = self::EXIT_SUCCESS;
    foreach ($ids as $id) {
      if (!isset(Agents::CATALOG[$id])) {
        $this->logger()->error("No agent $id.");
        $status = self::EXIT_FAILURE;
        continue;
      }
      if ($on && !Agents::CATALOG[$id]['built']) {
        $this->logger()->error("$id is not built on this site yet.");
        $status = self::EXIT_FAILURE;
        continue;
      }
      $this->gate->setEnabled($id, $on);
      $this->output()->writeln("$id " . ($on ? 'on' : 'off') . ': ' . Agents::CATALOG[$id]['label']);
    }
    return $status;
  }

}
