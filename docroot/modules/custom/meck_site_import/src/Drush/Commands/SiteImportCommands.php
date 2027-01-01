<?php

declare(strict_types=1);

namespace Drupal\meck_site_import\Drush\Commands;

use Drupal\meck_site_import\Importer;
use Drupal\meck_site_import\Source;
use Drupal\user\Entity\User;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Brings a copied live site over.
 */
final class SiteImportCommands extends DrushCommands {

  public function __construct(private readonly Importer $importer) {
    parent::__construct();
  }

  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_site_import.importer'));
  }

  /**
   * Makes the new pages of a copied site, as drafts to approve.
   */
  #[CLI\Command(name: 'meck:site-import', aliases: ['msi'])]
  #[CLI\Argument(name: 'site', description: 'The site key, such as bocc.')]
  #[CLI\Option(name: 'dry-run', description: 'Saves nothing. Shows what a person should look at.')]
  #[CLI\Option(name: 'pages', description: 'Only these pages: their numbers on the live site, with commas.')]
  public function import(string $site, array $options = ['dry-run' => FALSE, 'pages' => '']): int {
    $host = (string) \Drupal::request()->getHttpHost();
    if (str_ends_with($host, 'mecknc.gov') || getenv('AH_SITE_ENVIRONMENT') === 'prod') {
      $this->logger()->error('This is not for the live sites.');
      return self::EXIT_FAILURE;
    }
    // A sandbox may have no user 1: the first administrator who can sign in.
    $roles = \Drupal::entityQuery('user_role')->condition('is_admin', TRUE)->execute();
    $ids = $roles ? \Drupal::entityQuery('user')->accessCheck(FALSE)->condition('status', 1)->condition('roles', $roles, 'IN')->sort('uid')->range(0, 1)->execute() : [];
    $account = User::load(1) ?? ($ids ? User::load(reset($ids)) : NULL);
    if (!$account) {
      $this->logger()->error('This site has no administrator to save the pages as.');
      return self::EXIT_FAILURE;
    }
    \Drupal::service('account_switcher')->switchTo($account);
    $source = Source::load($site);
    $only = array_filter(array_map('intval', explode(',', (string) $options['pages'])));
    $n = [];
    foreach ($source->nodes() as $nid => $page) {
      if ($only && !in_array($nid, $only, TRUE)) {
        continue;
      }
      try {
        $done = $this->importer->page($source, $page, (bool) $options['dry-run']);
      }
      catch (\Throwable $e) {
        $this->output()->writeln("ERROR $nid $page[title]: " . $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine());
        $n['error'] = ($n['error'] ?? 0) + 1;
        continue;
      }
      $n[$done['result']] = ($n[$done['result']] ?? 0) + 1;
      $this->output()->writeln("$done[result] $nid $page[title]" . (isset($done['row']['nid']) ? " -> node {$done['row']['nid']}" : ''));
      $missing = !$options['dry-run'] && in_array($done['result'], ['made', 'updated'], TRUE) ? $this->importer->check($source, $nid) : [];
      foreach ([...$done['row']['notes'] ?? [], ...array_map(static fn(string $m): string => "MISSING $m", $missing)] as $note) {
        $this->output()->writeln("    - $note");
      }
    }
    $this->output()->writeln(json_encode($n));
    return empty($n['error']) ? self::EXIT_SUCCESS : self::EXIT_FAILURE;
  }

  /**
   * Compares the new pages with the live ones again.
   */
  #[CLI\Command(name: 'meck:site-import-check', aliases: ['msic'])]
  #[CLI\Argument(name: 'site', description: 'The site key, such as bocc.')]
  public function check(string $site): void {
    $source = Source::load($site);
    foreach (\Drupal::service('meck_site_import.store')->pages($site) as $old_nid => $row) {
      foreach ($this->importer->check($source, $old_nid) as $m) {
        $this->output()->writeln("$old_nid $row[title]: $m");
      }
    }
  }

}
