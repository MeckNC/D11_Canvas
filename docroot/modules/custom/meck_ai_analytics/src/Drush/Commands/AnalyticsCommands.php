<?php

declare(strict_types=1);

namespace Drupal\meck_ai_analytics\Drush\Commands;

use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for A11.
 */
final class AnalyticsCommands extends DrushCommands {

  /**
   * Makes a month's analytics brief (last month by default).
   */
  #[CLI\Command(name: 'meck-ai:brief')]
  #[CLI\Option(name: 'month', description: 'The month, such as 2026-11.')]
  public function brief(array $options = ['month' => '']): int {
    $month = (string) $options['month'];
    if ($month !== '' && !preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month)) {
      $this->logger()->error('Write the month like this: 2026-11.');
      return self::EXIT_FAILURE;
    }
    try {
      $b = \Drupal::service('meck_ai_analytics.brief')->make($month);
    }
    catch (\RuntimeException $e) {
      $this->logger()->error('Not made: ' . $e->getMessage());
      return self::EXIT_FAILURE;
    }
    $out = $this->output();
    $out->writeln($b['google'] === '' ? 'Google Analytics: read for ' . $b['host'] : 'Google Analytics: NOT read. ' . $b['google']);
    foreach ($b['tasks'] as $t) {
      $out->writeln(sprintf('Task  %s: %s started, %s clicked through', $t['label'], number_format($t['starts']['month']), number_format($t['finishes']['month'])));
    }
    foreach ($b['departments'] as $department => $pages) {
      $out->writeln($department);
      foreach ($pages as $p) {
        $out->writeln('  ' . $p['title'] . ' (' . $p['path'] . ')');
        foreach ($p['facts'] as $fact) {
          $out->writeln('    - ' . $fact);
        }
        $out->writeln('    Try: ' . $p['try']);
      }
    }
    if (!$b['departments']) {
      $out->writeln('No page showed two or more signs of trouble.');
    }
    $out->writeln('Comments: ' . $b['comments'] . ', themes: ' . count($b['said']) . '. Read it at /admin/reports/analytics-brief');
    return self::EXIT_SUCCESS;
  }

}
