<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

use Drupal\Core\Batch\BatchBuilder;
use Drupal\node\NodeInterface;

/**
 * Puts the right DAM links on many pages in one go. Each page is saved once,
 * also when it has several wrong links.
 */
final class LinkFixBatch {

  /**
   * Pages named in the message at the end.
   */
  private const NAMED = 25;

  /**
   * Starts the batch.
   *
   * @param int[] $ids
   *   Documents with a wrong link and a right one.
   * @param int[]|null $nids
   *   Only these pages, or NULL for every page with the links.
   *
   * @return int
   *   How many pages will be changed.
   */
  public static function start(array $ids, ?array $nids = NULL): int {
    $documents = self::documents();
    $pages = [];
    foreach ($ids as $id) {
      $row = $documents->load((int) $id);
      if ($row && $row['link'] !== '' && $row['fix'] !== '') {
        foreach ($documents->usedOn($row) as $nid => $page) {
          if ($nids === NULL || in_array((int) $nid, $nids, TRUE)) {
            $pages[(int) $nid][] = (int) $id;
          }
        }
      }
    }
    if ($pages) {
      $used = array_values(array_unique(array_merge(...array_values($pages))));
      $batch = (new BatchBuilder())
        ->setTitle(t('Fixing PDF links'))
        ->setProgressMessage(t('Step @current of @total.'))
        ->setErrorMessage(t('This stopped before the end. Pages that were done stay done. Start it again for the rest.'))
        ->setFinishCallback([self::class, 'finish']);
      foreach ($used as $id) {
        $batch->addOperation([self::class, 'test'], [$id]);
      }
      foreach ($pages as $nid => $with) {
        $batch->addOperation([self::class, 'page'], [$nid, $with]);
      }
      foreach ($used as $id) {
        $batch->addOperation([self::class, 'move'], [$id]);
      }
      batch_set($batch->toArray());
    }
    return count($pages);
  }

  /**
   * Opens the right link first: a link that does not work is never used.
   */
  public static function test(int $id, array|\ArrayAccess &$context): void {
    @set_time_limit(120);
    $row = self::documents()->load($id);
    if (!$row || $row['fix'] === '') {
      return;
    }
    $context['message'] = t('Testing the link to @pdf', ['@pdf' => $row['title']]);
    try {
      if (str_starts_with(ltrim(substr(self::documents()->data($row), 0, 1024)), '%PDF')) {
        $context['results']['good'][$id] = $row;
        return;
      }
    }
    catch (\Throwable) {
    }
    $context['results']['bad'][$id] = $row['title'];
  }

  /**
   * Fixes and publishes one page.
   */
  public static function page(int $nid, array $ids, array|\ArrayAccess &$context): void {
    @set_time_limit(120);
    $documents = self::documents();
    $node = \Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($nid);
    $rows = array_intersect_key($context['results']['good'] ?? [], array_flip($ids));
    if (!$node instanceof NodeInterface || !$rows) {
      return;
    }
    $context['message'] = t('Page: @page', ['@page' => $node->label()]);
    try {
      $links = [];
      foreach ($rows as $row) {
        $links += $documents->replacements($node, $row);
      }
      if (!$links) {
        // Someone was faster, or the page could not be read.
        $documents->readPage($node);
        $context['results']['left'][$nid] = $node->label() . ': ' . t('The wrong link was not found on the page, so it was not changed.');
        return;
      }
      $result = \Drupal::service('meck_ai_quality.fixer')->fixAndPublish($node, $links, \Drupal::currentUser());
      if (!$result['applied']) {
        $context['results']['left'][$nid] = $node->label() . ': ' . $result['note'];
        return;
      }
      $documents->readPage(\Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($nid));
      $context['results']['links'] = ($context['results']['links'] ?? 0) + $result['count'];
      $context['results']['pages'][$nid] = $node->label();
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_ai_documents')->warning('The links on page @nid were not fixed: @m', ['@nid' => $nid, '@m' => $e->getMessage()]);
      $context['results']['left'][$nid] = $node->label() . ': ' . t('Something went wrong, so it was not changed.');
    }
  }

  /**
   * The list follows at once: the right link takes the place of the wrong one.
   */
  public static function move(int $id, array|\ArrayAccess &$context): void {
    @set_time_limit(120);
    if (isset($context['results']['good'][$id])) {
      $context['message'] = t('Checking @pdf', ['@pdf' => $context['results']['good'][$id]['title']]);
      self::documents()->move($context['results']['good'][$id]);
    }
  }

  public static function finish(bool $success, array $results, array $operations): void {
    self::documents()->tidy();
    $messenger = \Drupal::messenger();
    $pages = $results['pages'] ?? [];
    if ($pages) {
      $messenger->addStatus(t('Done. @links on @pages. The pages are published.', [
        '@links' => \Drupal::translation()->formatPlural($results['links'], '1 link was fixed', '@count links were fixed'),
        '@pages' => \Drupal::translation()->formatPlural(count($pages), '1 page', '@count pages'),
      ]));
      \Drupal::logger('meck_ai_documents')->notice('PDF links fixed by @user on pages @nids.', ['@user' => \Drupal::currentUser()->getDisplayName(), '@nids' => implode(', ', array_keys($pages))]);
    }
    elseif ($success && empty($results['left']) && empty($results['bad'])) {
      $messenger->addStatus(t('There was nothing left to fix.'));
    }
    $left = array_values($results['left'] ?? []);
    foreach (array_slice($left, 0, self::NAMED) as $text) {
      $messenger->addWarning($text);
    }
    if (count($left) > self::NAMED) {
      $messenger->addWarning(t('And @n more pages were not changed. They are still in the list.', ['@n' => count($left) - self::NAMED]));
    }
    if (!empty($results['bad'])) {
      $messenger->addWarning(t('The right link did not open just now, so nothing was changed for: @names', ['@names' => implode(', ', $results['bad'])]));
    }
  }

  private static function documents(): Documents {
    return \Drupal::service('meck_ai_documents.documents');
  }

}
