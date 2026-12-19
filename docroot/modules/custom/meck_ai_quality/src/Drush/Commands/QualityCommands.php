<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality\Drush\Commands;

use Drupal\meck_ai_quality\OptimizeSync;
use Drupal\meck_ai_quality\SaveCheck;
use Drupal\meck_ai_quality\Scanner;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * A10 and A05 scans.
 */
final class QualityCommands extends DrushCommands {

  public function __construct(
    private readonly Scanner $scanner,
    private readonly OptimizeSync $optimizeSync,
    private readonly SaveCheck $saveCheck,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_ai_quality.scanner'), $container->get('meck_ai_quality.optimize_sync'), $container->get('meck_ai_quality.save_check'));
  }

  /**
   * Scans published pages for broken links (A10) and accessibility (A05).
   *
   * Findings go to the County AI Center. With --fix, evidence-backed link
   * replacements are saved as draft revisions (a person publishes). With
   * --ticket, each problem link gets one Monday.com item. The agents must be
   * turned on (drush meck-ai:enable A05,A10).
   */
  #[CLI\Command(name: 'meck-ai:scan')]
  #[CLI\Option(name: 'links', description: 'Check links (A10).')]
  #[CLI\Option(name: 'a11y', description: 'Run the accessibility checks (A05).')]
  #[CLI\Option(name: 'fix', description: 'Save evidence-backed link replacements as drafts (A10).')]
  #[CLI\Option(name: 'ticket', description: 'Create Monday.com items (needs the token in the secrets file).')]
  #[CLI\Option(name: 'nids', description: 'Only these node IDs, comma separated.')]
  #[CLI\Option(name: 'types', description: 'Only these content types, comma separated.')]
  #[CLI\Option(name: 'limit', description: 'At most this many pages (most recently changed first).')]
  #[CLI\Usage(name: 'drush meck-ai:scan --links --a11y --limit=20', description: 'Report only.')]
  #[CLI\Usage(name: 'drush meck-ai:scan --links --fix --ticket', description: 'Fix in drafts and ticket.')]
  public function scan(array $options = ['links' => FALSE, 'a11y' => FALSE, 'fix' => FALSE, 'ticket' => FALSE, 'nids' => '', 'types' => '', 'limit' => 0]): int {
    if (!$options['links'] && !$options['a11y']) {
      $options['links'] = $options['a11y'] = TRUE;
    }
    if (($options['fix'] || $options['ticket']) && !$options['links']) {
      $this->logger()->error('--fix and --ticket go with --links.');
      return self::EXIT_FAILURE;
    }
    $list = static fn(string $v) => array_values(array_filter(array_map('trim', explode(',', $v))));
    $nids = $this->scanner->nids(array_map('intval', $list((string) $options['nids'])), $list((string) $options['types']), (int) $options['limit']);
    $this->output()->writeln(count($nids) . ' published page(s) to scan.');
    $totals = [];
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    foreach (array_chunk($nids, 20) as $chunk) {
      foreach ($storage->loadMultiple($chunk) as $node) {
        try {
          $r = $this->scanner->page($node, $options, fn(string $line) => $this->output()->writeln($line));
          foreach ($r['counts'] as $k => $v) {
            $totals[$k] = ($totals[$k] ?? 0) + $v;
          }
        }
        catch (\Throwable $e) {
          $this->output()->writeln(sprintf('node %d: skipped (%s)', $node->id(), $e->getMessage()));
        }
      }
      $storage->resetCache($chunk);
    }
    $this->output()->writeln(sprintf('Done: %d accessibility findings, %d broken, %d redirecting, %d errors, %d fixed in drafts, %d ticket(s). See /admin/config/meck-ai.',
      $totals['a11y'] ?? 0, $totals['broken'] ?? 0, $totals['redirect'] ?? 0, $totals['error'] ?? 0, $totals['fixed'] ?? 0, $totals['tickets'] ?? 0));
    return self::EXIT_SUCCESS;
  }

  /**
   * Acquia Optimize broken links and accessibility errors to Monday.com.
   *
   * Runs on its own the first Sunday of each month (cron). One item per page
   * and kind; unchanged pages get nothing, changed pages get an update.
   * Without --ticket, only reports what it would do.
   */
  #[CLI\Command(name: 'meck-ai:optimize')]
  #[CLI\Option(name: 'ticket', description: 'Write the Monday.com items (otherwise report only).')]
  #[CLI\Usage(name: 'drush meck-ai:optimize', description: 'What would be ticketed.')]
  public function optimize(array $options = ['ticket' => FALSE]): int {
    $this->optimizeSync->run((bool) $options['ticket'], fn(string $l) => $this->output()->writeln($l));
    return self::EXIT_SUCCESS;
  }

  /**
   * The page check (accessibility and links) for one page, as on save.
   */
  #[CLI\Command(name: 'meck-ai:check-page')]
  #[CLI\Argument(name: 'nid', description: 'Node ID (the latest revision is checked).')]
  public function checkPage(int $nid): int {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $vid = $storage->getLatestRevisionId($nid);
    $node = $vid ? $storage->loadRevision($vid) : NULL;
    if (!$node) {
      $this->logger()->error("No node $nid.");
      return self::EXIT_FAILURE;
    }
    $r = $this->saveCheck->run($node, TRUE);
    $this->saveCheck->store($node, $r);
    $c = SaveCheck::counts($r);
    $this->output()->writeln(sprintf('%s: %d error(s), %d warning(s), %d broken link(s), %d outdated.', $node->label(), $c['errors'], $c['warnings'], $c['broken'], $c['redirect']));
    foreach ($r['a11y'] ?? [] as $f) {
      $this->output()->writeln(sprintf('  %-8s %-20s %s', in_array($f['severity'], ['critical', 'serious'], TRUE) ? 'ERROR' : 'warning', $f['rule'], $f['evidence']));
    }
    foreach ($r['links'] ?? [] as $l) {
      $this->output()->writeln(sprintf('  %-8s %s%s', strtoupper($l['status']), $l['url'], $l['replacement'] ? ' -> ' . $l['replacement'] : ''));
    }
    return self::EXIT_SUCCESS;
  }

}
