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

  /**
   * A09: lists what people searched for (last month by default).
   */
  #[CLI\Command(name: 'meck-ai:searches')]
  #[CLI\Option(name: 'month', description: 'The month, such as 2026-11.')]
  public function searches(array $options = ['month' => '']): int {
    $month = (string) $options['month'] ?: \Drupal::service('meck_ai_analytics.brief')->lastMonth();
    try {
      $data = \Drupal::service('meck_ai_analytics.terms')->make($month);
    }
    catch (\RuntimeException $e) {
      $this->logger()->error('Not made: ' . $e->getMessage());
      return self::EXIT_FAILURE;
    }
    $out = $this->output();
    $out->writeln(sprintf('%s: %s searches for %s different things. Site search %s.', $month, number_format($data['searches']), number_format($data['different']), $data['checked'] ? 'was checked' : 'was not checked'));
    foreach (array_slice($data['terms'], 0, 25, TRUE) as $term => $t) {
      $out->writeln(sprintf('  %5d  %s%s%s', $t['month'], $term, ($t['found'] ?? NULL) === 0 ? '  [finds nothing]' : '', isset($t['other']) ? ' try "' . $t['other']['words'] . '"' : ''));
    }
    foreach ($data['topics'] as $t) {
      $out->writeln(sprintf('Topic  %s: %d (%s)', $t['topic'], $t['month'], implode(', ', $t['terms'])));
    }
    $out->writeln('Read it at /admin/reports/site-searches');
    return self::EXIT_SUCCESS;
  }

  /**
   * A08: finds pages with few visits in the past year.
   */
  #[CLI\Command(name: 'meck-ai:visits')]
  public function visits(): int {
    try {
      $n = _meck_ai_analytics_visits(\Drupal::service('meck_ai_analytics.brief')->lastMonth());
    }
    catch (\RuntimeException $e) {
      $this->logger()->error('Not read: ' . $e->getMessage());
      return self::EXIT_FAILURE;
    }
    $this->output()->writeln("$n addresses on the live site had few visitors in a year. Pages at those addresses are in Content review.");
    return self::EXIT_SUCCESS;
  }

}
