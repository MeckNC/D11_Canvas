<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Url;
use Drupal\meck_canvas\Form\TranslationReviewForm;
use Drupal\meck_component_base\ApDate;
use Drupal\node\NodeInterface;

/**
 * Keeping pages healthy (0.30.0, Mike, Dec. 20, 2026).
 *
 * - Review by: every page has an owner (its author until someone picks
 *   another) and a review-by date (a year after its last change until
 *   someone sets one). The owner of an overdue page gets one email.
 * - Needs attention (0.36.0): pages that are overdue, not updated in two
 *   years or have broken links are listed on Content > Content review and,
 *   for their owner, on the page they land on after signing in. A page drops
 *   off its list when it is fixed or reviewed; there are no tasks to close.
 * - After publishing: the page's links and photos are checked in the
 *   background; the owner gets an email listing any that are broken.
 * - Who links here: pages and menu links that point at a page.
 * - Reading grade: Flesch-Kincaid grade of each page's text, kept on save.
 *
 * The sites hold no personal data; owners are staff accounts.
 */
final class ContentHealth {

  public const REVIEW = 'meck_canvas_review';
  public const GRADE = 'meck_canvas_readability';
  public const CHECKS = 'meck_canvas_page_checks';
  public const QUEUE = 'meck_canvas_page_health';
  public const YEAR = 31536000;

  /**
   * Owner and review-by date, with the defaults filled in.
   *
   * @return array{owner: int, due: int, interval: int, reviewed: int, notified: int, set: bool}
   */
  public static function review(NodeInterface $node): array {
    return self::defaults((array) (\Drupal::keyValue(self::REVIEW)->get((string) $node->id()) ?? []), (int) $node->getOwnerId(), (int) $node->getChangedTime());
  }

  /**
   * Saved review values with the defaults filled in.
   */
  private static function defaults(array $saved, int $author, int $changed): array {
    $interval = (int) ($saved['interval'] ?? 12);
    return [
      'owner' => (int) ($saved['owner'] ?? $author),
      'due' => (int) ($saved['due'] ?? ($changed + $interval * 2628000)),
      'interval' => $interval,
      'reviewed' => (int) ($saved['reviewed'] ?? 0),
      'notified' => (int) ($saved['notified'] ?? 0),
      'set' => isset($saved['due']),
    ];
  }

  public static function saveReview(NodeInterface $node, array $values): void {
    $store = \Drupal::keyValue(self::REVIEW);
    $saved = (array) ($store->get((string) $node->id()) ?? []);
    $store->set((string) $node->id(), $values + $saved);
  }

  /**
   * The page's text, for the reading grade.
   */
  public static function text(NodeInterface $node): string {
    if (!\Drupal::hasService('ai_translate.text_extractor')) {
      return '';
    }
    $out = [];
    foreach (TranslationReviewForm::pieces($node) as $piece) {
      if ($piece['piece']['field_name'] !== 'title') {
        $out[] = trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace(['</p>', '</li>', '<br>', '</h2>', '</h3>'], ". ", $piece['text']))));
      }
    }
    return implode(' ', $out);
  }

  /**
   * Flesch-Kincaid grade, or NULL with too little text (under 80 words).
   */
  public static function grade(string $text, int $least = 80): ?float {
    $sentences = array_filter(preg_split('/(?<=[.!?])\s+/u', $text), static fn($s) => preg_match('/[A-Za-z]/', $s));
    $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    $words = array_values(array_filter($words, static fn($w) => preg_match('/[A-Za-z]/', $w)));
    if (count($words) < $least || !$sentences) {
      return NULL;
    }
    $syllables = 0;
    foreach ($words as $word) {
      $w = strtolower(preg_replace('/[^a-z]/i', '', $word));
      if (strlen($w) <= 3) {
        $syllables++;
        continue;
      }
      $w = preg_replace('/(?:[^laeiouy]es|ed|[^laeiouy]e)$/', '', $w);
      $w = preg_replace('/^y/', '', $w);
      $syllables += max(1, preg_match_all('/[aeiouy]{1,2}/', $w));
    }
    return round(0.39 * (count($words) / count($sentences)) + 11.8 * ($syllables / count($words)) - 15.59, 1);
  }

  public static function updateGrade(NodeInterface $node): ?float {
    $grade = self::grade(self::text($node));
    \Drupal::keyValue(self::GRADE)->set((string) $node->id(), $grade);
    return $grade;
  }

  /**
   * Pages and menu links that point at a page.
   *
   * @return array{pages: array<int, string>, menus: array<int, string>}
   */
  public static function linksTo(NodeInterface $node): array {
    $nid = (int) $node->id();
    $paths = ['/node/' . $nid];
    $alias = \Drupal::service('path_alias.manager')->getAliasByPath('/node/' . $nid, $node->language()->getId());
    if ($alias !== '/node/' . $nid) {
      $paths[] = $alias;
    }
    // Component settings may be stored as JSON with escaped slashes.
    foreach ($paths as $path) {
      $paths[] = str_replace('/', '\\/', $path);
    }
    $db = \Drupal::database();
    $pages = [];
    $fields = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions('node');
    $mapping = \Drupal::entityTypeManager()->getStorage('node')->getTableMapping();
    foreach ($fields as $name => $storage) {
      if (!in_array($storage->getType(), ['text', 'text_long', 'text_with_summary', 'string_long', 'component_tree', 'link', 'layout_section'], TRUE) || $storage->isBaseField()) {
        continue;
      }
      try {
        $table = $mapping->getDedicatedDataTableName($storage);
        $columns = [];
        foreach (['value', 'inputs', 'uri', 'summary', 'section'] as $property) {
          if (isset($storage->getColumns()[$property])) {
            $columns[] = $mapping->getFieldColumnName($storage, $property);
          }
        }
        foreach ($columns as $column) {
          $query = $db->select($table, 't')->fields('t', ['entity_id'])->distinct()->range(0, 200);
          $or = $query->orConditionGroup();
          foreach ($paths as $path) {
            // The path followed by a quote, slash, ?, # or the end.
            foreach (['"', "'", '?', '#', '<', '\\"'] as $end) {
              $or->condition($column, '%' . $db->escapeLike($path . $end) . '%', 'LIKE');
            }
          }
          $or->condition($column, '%' . $db->escapeLike('entity:node/' . $nid), 'LIKE');
          $or->condition($column, '%' . $db->escapeLike('entity:node/' . $nid . '"') . '%', 'LIKE');
          foreach ($query->condition($or)->condition('entity_id', $nid, '<>')->execute()->fetchCol() as $id) {
            $pages[(int) $id] = '';
          }
        }
      }
      catch (\Throwable) {
        continue;
      }
    }
    foreach (\Drupal::entityTypeManager()->getStorage('node')->loadMultiple(array_keys($pages)) as $id => $page) {
      $pages[$id] = (string) $page->label();
    }
    $menus = [];
    if (\Drupal::moduleHandler()->moduleExists('menu_link_content')) {
      $uris = ['entity:node/' . $nid, 'internal:/node/' . $nid];
      foreach ($paths as $path) {
        $uris[] = 'internal:' . $path;
      }
      $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
      foreach ($storage->loadByProperties(['link__uri' => $uris]) as $link) {
        $menus[(int) $link->id()] = $link->label() . ' (' . $link->getMenuName() . ')';
      }
    }
    return ['pages' => $pages, 'menus' => $menus];
  }

  /**
   * Checks a published page's links and photos.
   *
   * @param bool $email
   *   Whether to email the owner about broken ones (after publishing, not on
   *   the daily rechecks).
   *
   * @return array{broken: array<int, array{url: string, kind: string, code: int}>}
   */
  public static function checkPage(NodeInterface $node, bool $email = TRUE): array {
    $result = ['broken' => []];
    if (!\Drupal::hasService('meck_ai_quality.pages') || !\Drupal::hasService('meck_ai_quality.links')) {
      return $result;
    }
    $page = \Drupal::service('meck_ai_quality.pages')->node($node);
    $base = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();
    $dom = new \DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?>' . $page['html']);
    $xpath = new \DOMXPath($dom);
    $main = $xpath->query('//main')->item(0) ?? $dom;
    $targets = [];
    foreach ($xpath->query('.//a[@href]', $main) as $a) {
      $href = trim($a->getAttribute('href'));
      if ($href !== '' && !preg_match('~^(#|mailto:|tel:|javascript:)~i', $href)) {
        $targets[$href] = 'link';
      }
    }
    foreach ($xpath->query('.//img[@src]', $main) as $img) {
      $targets[trim($img->getAttribute('src'))] = 'photo';
    }
    $checker = \Drupal::service('meck_ai_quality.links');
    foreach (array_slice($targets, 0, 150, TRUE) as $href => $kind) {
      $check = $checker->check($href, $base . ltrim($page['path'], '/'));
      if (($check['status'] ?? '') === 'broken') {
        $result['broken'][] = ['url' => (string) $check['url'], 'kind' => $kind, 'code' => (int) ($check['code'] ?? 0)];
      }
    }
    \Drupal::keyValue(self::CHECKS)->set((string) $node->id(), $result + ['time' => \Drupal::time()->getRequestTime()]);
    if ($email && $result['broken']) {
      $lines = array_map(static fn($b) => ($b['kind'] === 'photo' ? 'Missing photo: ' : 'Broken link: ') . $b['url'] . ($b['code'] ? ' (' . $b['code'] . ')' : ''), $result['broken']);
      self::mail($node, 'broken', [
        'subject' => 'Broken links or photos on ' . $node->label(),
        'body' => ["The page \"" . $node->label() . "\" was just published and has these problems:", '', ...$lines, '', 'Fix them: ' . $node->toUrl('canonical', ['absolute' => TRUE])->toString()],
      ]);
    }
    return $result;
  }

  /**
   * The site's team address for every page (0.31.0), or ''.
   */
  public const TEAM = 'meck_canvas.health_team_email';

  /**
   * Valid addresses from a comma- or line-separated list.
   *
   * @return string[]
   */
  public static function addresses(string $list): array {
    $out = [];
    foreach (preg_split('/[\s,;]+/', $list, -1, PREG_SPLIT_NO_EMPTY) as $address) {
      if (\Drupal::service('email.validator')->isValid($address)) {
        $out[strtolower($address)] = $address;
      }
    }
    return array_values($out);
  }

  /**
   * Emails the page's owner, its group addresses and the site's team
   * address (0.31.0: groups, such as a shared department mailbox).
   */
  public static function mail(NodeInterface $node, string $key, array $params): bool {
    $saved = (array) (\Drupal::keyValue(self::REVIEW)->get((string) $node->id()) ?? []);
    $to = self::addresses((string) ($saved['emails'] ?? '') . ' ' . (string) \Drupal::state()->get(self::TEAM, ''));
    $owner = \Drupal::entityTypeManager()->getStorage('user')->load(self::review($node)['owner']);
    if ($owner && $owner->getEmail()) {
      array_unshift($to, (string) $owner->getEmail());
    }
    $to = array_values(array_unique($to));
    if (!$to) {
      return FALSE;
    }
    $langcode = $owner ? $owner->getPreferredLangcode() : \Drupal::languageManager()->getDefaultLanguage()->getId();
    $result = \Drupal::service('plugin.manager.mail')->mail('meck_canvas', $key, implode(', ', $to), $langcode, $params);
    return !empty($result['result']);
  }

  /**
   * Overdue reviews: one email each. Daily (cron).
   */
  public static function remind(int $limit = 50): int {
    if (Upkeep::on() && \Drupal::state()->get(Upkeep::MONTHLY, FALSE)) {
      // The monthly email lists overdue pages instead.
      return 0;
    }
    $now = \Drupal::time()->getRequestTime();
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('status', 1)->sort('changed')->range(0, 2000)->execute();
    $sent = 0;
    foreach (array_chunk($ids, 100) as $chunk) {
      foreach ($storage->loadMultiple($chunk) as $node) {
        $review = self::review($node);
        if (in_array($node->bundle(), Upkeep::RECORDS, TRUE) || $review['due'] > $now || $review['notified'] >= $review['due']) {
          continue;
        }
        $url = $node->toUrl('canonical', ['absolute' => TRUE])->toString();
        self::mail($node, 'review', [
          'subject' => 'Time to review: ' . $node->label(),
          'body' => ["The page \"" . $node->label() . "\" is due for review.", '', "Check that it is still right, then open its Review tab and click Mark reviewed.", $url],
        ]);
        self::saveReview($node, ['notified' => $now]);
        if (++$sent >= $limit) {
          return $sent;
        }
      }
      $storage->resetCache($chunk);
    }
    return $sent;
  }

  /**
   * Every reason a page can be listed, most urgent first.
   */
  private const URGENCY = ['overdue', 'broken', 'dated', 'duplicate', 'noowner', 'stale', 'similar', 'orphan', 'quiet', 'hard', 'soon', ''];

  /**
   * Why a page needs attention.
   *
   * @param array $review
   *   Owner and dates, as from review(), plus "changed".
   * @param array $broken
   *   Broken links and photos from the last check.
   * @param bool $record
   *   News, events and ordinances: their age is not a problem.
   * @param array $upkeep
   *   What A08 found: dated, orphan, pairs, noowner, quiet, hard (Upkeep).
   *
   * @return string[]
   *   From URGENCY, most urgent first. Empty when nothing is wrong.
   */
  public static function reasons(array $review, array $broken, int $now, bool $record = FALSE, array $upkeep = []): array {
    $reasons = [];
    if (!$record && $review['due'] < $now) {
      $reasons[] = 'overdue';
    }
    if ($broken) {
      $reasons[] = 'broken';
    }
    if (!empty($upkeep['dated'])) {
      $reasons[] = 'dated';
    }
    $matches = array_column($upkeep['pairs'] ?? [], 'match');
    if ($matches && max($matches) >= Upkeep::DUPLICATE) {
      $reasons[] = 'duplicate';
    }
    if (!empty($upkeep['noowner'])) {
      $reasons[] = 'noowner';
    }
    if (!$record && max($review['changed'], $review['reviewed']) < $now - 2 * self::YEAR) {
      $reasons[] = 'stale';
    }
    if ($matches && min($matches) < Upkeep::DUPLICATE) {
      $reasons[] = 'similar';
    }
    if (!empty($upkeep['orphan'])) {
      $reasons[] = 'orphan';
    }
    if (!empty($upkeep['quiet'])) {
      $reasons[] = 'quiet';
    }
    if (!empty($upkeep['hard'])) {
      $reasons[] = 'hard';
    }
    if (!$record && $review['due'] >= $now && $review['due'] < $now + 30 * 86400) {
      $reasons[] = 'soon';
    }
    return $reasons;
  }

  /**
   * Every published page with its owner, dates and problems, worst first.
   *
   * Reads the page table and the saved checks without loading each page.
   *
   * @param int|null $owner
   *   Only this person's pages.
   * @param bool $access
   *   FALSE for the monthly emails, which cron sends as nobody.
   *
   * @return array<int, array{nid: int, title: string, type: string, owner: int, due: int, changed: int, reviewed: int, broken: array, upkeep: array, reasons: string[]}>
   */
  public static function pages(?int $owner = NULL, bool $access = TRUE): array {
    $visible = array_flip(\Drupal::entityTypeManager()->getStorage('node')->getQuery()->accessCheck($access)->condition('status', 1)->execute());
    $rows = \Drupal::database()->select('node_field_data', 'n')
      ->fields('n', ['nid', 'title', 'type', 'uid', 'changed'])
      ->condition('status', 1)->condition('default_langcode', 1)
      ->execute();
    $reviews = \Drupal::keyValue(self::REVIEW)->getAll();
    $checks = \Drupal::keyValue(self::CHECKS)->getAll();
    $on = Upkeep::on();
    $upkeep = $on ? \Drupal::keyValue(Upkeep::STORE)->getAll() : [];
    $pairs = $on ? Upkeep::pairs() : [];
    $quiet = $on ? Upkeep::quiet() : [];
    $grades = $on ? \Drupal::keyValue(self::GRADE)->getAll() : [];
    $accounts = $on ? \Drupal::database()->select('users_field_data', 'u')->fields('u', ['uid', 'name', 'status'])->condition('default_langcode', 1)->execute()->fetchAllAssoc('uid') : [];
    $now = \Drupal::time()->getRequestTime();
    $pages = [];
    foreach ($rows as $row) {
      $nid = (int) $row->nid;
      $review = self::defaults((array) ($reviews[$nid] ?? []), (int) $row->uid, (int) $row->changed);
      if (!isset($visible[$nid]) || ($owner !== NULL && $review['owner'] !== $owner)) {
        continue;
      }
      $broken = (array) ($checks[$nid]['broken'] ?? []);
      $review['changed'] = (int) $row->changed;
      $record = in_array($row->type, Upkeep::RECORDS, TRUE);
      $found = [];
      if ($on) {
        $account = $accounts[$review['owner']] ?? NULL;
        $found = [
          'dated' => (array) ($upkeep[$nid]['dated'] ?? []),
          'orphan' => !empty($upkeep[$nid]['orphan']),
          'quiet' => $record ? 0 : ($quiet[$nid] ?? 0),
          // Only pages that are still published count.
          'pairs' => array_intersect_key($pairs[$nid] ?? [], $visible),
          'noowner' => !$account || !Upkeep::usableOwner((string) $account->name, (bool) $account->status),
          'hard' => !$record && (float) ($grades[$nid] ?? 0) > Upkeep::HARD ? (float) $grades[$nid] : 0,
        ];
      }
      $pages[$nid] = [
        'nid' => $nid, 'title' => (string) $row->title, 'type' => (string) $row->type,
        'broken' => $broken, 'upkeep' => $found, 'reasons' => self::reasons($review, $broken, $now, $record, $found),
      ] + $review;
    }
    $rank = static fn(array $p) => array_search($p['reasons'][0] ?? '', self::URGENCY, TRUE);
    uasort($pages, static fn($a, $b) => [$rank($a), $a['due'], $a['title']] <=> [$rank($b), $b['due'], $b['title']]);
    return $pages;
  }

  /**
   * The problems of a page from pages(), in words.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   */
  public static function reasonLabels(array $page): array {
    $labels = [];
    foreach ($page['reasons'] as $reason) {
      $labels[$reason] = match ($reason) {
        'overdue' => t('Review overdue since @date', ['@date' => ApDate::date($page['due'])]),
        'broken' => \Drupal::translation()->formatPlural(count($page['broken']), '1 broken link or photo', '@count broken links or photos'),
        'dated' => \Drupal::translation()->formatPlural(count($page['upkeep']['dated']), '1 date that has passed', '@count dates that have passed'),
        'duplicate' => t('Repeats another page'),
        'noowner' => t('No owner: the account is closed or shared'),
        'similar' => t('Covers the same topic as another page'),
        'orphan' => t('No page or menu links to it'),
        'quiet' => \Drupal::translation()->formatPlural($page['upkeep']['quiet'], '1 visitor in a year', '@count visitors in a year'),
        'hard' => t('Hard to read: grade @grade', ['@grade' => $page['upkeep']['hard']]),
        'stale' => t('Not updated since @date', ['@date' => ApDate::date($page['changed'])]),
        'soon' => t('Review due @date', ['@date' => ApDate::date($page['due'])]),
      };
    }
    return $labels;
  }

  /**
   * Queues link rechecks (daily): pages with broken links, so a page drops
   * off the list once they work again, then the pages checked longest ago.
   */
  public static function queueChecks(int $limit = 50): int {
    $queue = \Drupal::queue(self::QUEUE);
    if ((!\Drupal::hasService('meck_ai_quality.links') && !Upkeep::on()) || $queue->numberOfItems() >= $limit) {
      return 0;
    }
    $now = \Drupal::time()->getRequestTime();
    $checks = \Drupal::keyValue(self::CHECKS)->getAll();
    $upkeep = Upkeep::on() ? \Drupal::keyValue(Upkeep::STORE)->getAll() : NULL;
    $first = $later = [];
    foreach (\Drupal::entityTypeManager()->getStorage('node')->getQuery()->accessCheck(FALSE)->condition('status', 1)->execute() as $nid) {
      $time = (int) ($checks[$nid]['time'] ?? 0);
      if ($upkeep !== NULL) {
        // Checked for links before A08 was turned on: still to do.
        $done = (int) ($upkeep[$nid]['time'] ?? 0);
        $time = \Drupal::hasService('meck_ai_quality.links') ? min($time, $done) : $done;
      }
      if (!empty($checks[$nid]['broken'])) {
        $first[$nid] = $time;
      }
      elseif ($time < $now - 30 * 86400) {
        $later[$nid] = $time;
      }
    }
    asort($first);
    asort($later);
    // Half of the places at most for pages already known to be broken, so
    // the others still get their turn.
    $first = array_slice(array_keys($first), 0, max(intdiv($limit, 2), $limit - count($later)));
    $nids = array_slice([...$first, ...array_keys($later)], 0, $limit);
    foreach ($nids as $nid) {
      $queue->createItem(['nid' => (int) $nid, 'recheck' => TRUE]);
    }
    return count($nids);
  }

}
