<?php

declare(strict_types=1);

namespace Drupal\meck_site_import\Drush\Commands;

use Drupal\meck_publish_checks\Fingerprint;
use Drupal\meck_site_import\Answers;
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
    if (!$this->ready()) {
      return self::EXIT_FAILURE;
    }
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

  /**
   * Sends the new pages through the publishing checks, and publishes those that pass.
   *
   * A page that does not pass stays a draft, with its list.
   */
  #[CLI\Command(name: 'meck:site-import-publish', aliases: ['msip'])]
  #[CLI\Argument(name: 'site', description: 'The site key, such as bocc.')]
  #[CLI\Option(name: 'pages', description: 'Only these pages: their numbers on the live site, with commas.')]
  #[CLI\Option(name: 'let-through', description: 'Publishes without waiting for the checks. Give the reason; it is kept on record for each page.')]
  public function publish(string $site, array $options = ['pages' => '', 'let-through' => '']): int {
    if (!$this->ready()) {
      return self::EXIT_FAILURE;
    }
    $gate = \Drupal::service('meck_publish_checks.gate');
    $runner = \Drupal::service('meck_publish_checks.runner');
    $checks = \Drupal::service('meck_publish_checks.store');
    if (!$gate->on()) {
      $this->logger()->error('The publishing checks are off on this site. Nothing was published.');
      return self::EXIT_FAILURE;
    }
    // The command line skips the gate by itself. Here it must decide.
    $gate->enforce = TRUE;
    // These pages are not translated with AI until someone asks for it.
    \Drupal::service('meck_canvas.auto_translate')->only([]);
    $store = \Drupal::service('meck_site_import.store');
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $only = array_filter(array_map('intval', explode(',', (string) $options['pages'])));
    $n = [];
    foreach ($store->pages($site) as $old_nid => $row) {
      if ($only && !in_array($old_nid, $only, TRUE)) {
        continue;
      }
      $nid = (int) $row['nid'];
      $latest = static fn() => $storage->loadRevision($storage->getLatestRevisionId($nid));
      $node = $storage->getLatestRevisionId($nid) ? $latest() : NULL;
      if (!$node) {
        continue;
      }
      if (Answers::leave($site, (int) $old_nid) !== NULL) {
        // It came over before someone said to leave it behind.
        if ($node->isPublished()) {
          $node->set('moderation_state', 'archived');
          $node->save();
          $this->output()->writeln("archived $old_nid {$node->label()}");
        }
        continue;
      }
      // Only versions that this tool saved are its own to replace later.
      $own = (int) $node->getRevisionId() === (int) $row['vid'];
      $problems = [];
      if ($gate->state($node) === 'published') {
        $result = 'already published';
      }
      else {
        $reason = trim((string) $options['let-through']);
        if ($reason !== '' && !$gate->allowed($node)) {
          $gate->override($node, $reason);
        }
        if (!$gate->allowed($node)) {
          $needs = $runner->submit($nid);
          $runner->process($nid);
          foreach ($needs ?? [] as $need) {
            $problems[] = $need['what'];
          }
          $storage->resetCache([$nid]);
          $node = $latest();
        }
        if ($gate->allowed($node)) {
          $gate->move($node, 'published', $reason !== '' ? "Published without the checks: $reason" : 'Published after both publishing checks passed.');
          $storage->resetCache([$nid]);
          $node = $latest();
        }
        $result = $node->isPublished() && $gate->state($node) === 'published' ? 'published' : 'not published';
        if ($result === 'not published') {
          $approval = $checks->approval($nid, Fingerprint::of($node));
          foreach (['accessibility', 'editorial'] as $part) {
            foreach ($approval[$part]['problems'] ?? [] as $p) {
              $problems[] = "$part: " . (is_array($p) ? trim(($p['what'] ?? '') . ' ' . ($p['how'] ?? '')) : $p);
            }
          }
          $problems[] = 'State: ' . $gate->state($node) . '. ' . ($checks->run($nid)['message'] ?? '');
        }
      }
      if ($own) {
        $store->saved($site, $old_nid, (int) $node->getRevisionId());
      }
      $n[$result] = ($n[$result] ?? 0) + 1;
      $this->output()->writeln("$result $old_nid $row[title] $row[path]");
      foreach ($problems as $p) {
        $this->output()->writeln("    - $p");
      }
    }
    $this->output()->writeln(json_encode($n));
    return self::EXIT_SUCCESS;
  }

  /**
   * Whether this site may be changed, as an administrator.
   */
  private function ready(): bool {
    $host = (string) \Drupal::request()->getHttpHost();
    if (str_ends_with($host, 'mecknc.gov') || getenv('AH_SITE_ENVIRONMENT') === 'prod') {
      $this->logger()->error('This is not for the live sites.');
      return FALSE;
    }
    // A sandbox may have no user 1: the first administrator who can sign in.
    $roles = \Drupal::entityQuery('user_role')->condition('is_admin', TRUE)->execute();
    $ids = $roles ? \Drupal::entityQuery('user')->accessCheck(FALSE)->condition('status', 1)->condition('roles', $roles, 'IN')->sort('uid')->range(0, 1)->execute() : [];
    $account = User::load(1) ?? ($ids ? User::load(reset($ids)) : NULL);
    if (!$account) {
      $this->logger()->error('This site has no administrator to save the pages as.');
      return FALSE;
    }
    \Drupal::service('account_switcher')->switchTo($account);
    return TRUE;
  }

}
