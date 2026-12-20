<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Url;
use Drupal\meck_canvas\Form\TranslationReviewForm;
use Drupal\node\NodeInterface;

/**
 * Keeping pages healthy (0.30.0, Mike, Dec. 20, 2026).
 *
 * - Review by: every page has an owner (its author until someone picks
 *   another) and a review-by date (a year after its last change until
 *   someone sets one). Overdue pages get one Monday ticket and one email to
 *   the owner, and are listed on Content review.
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
   * @return array{owner: int, due: int, interval: int, ticket: string, notified: int, set: bool}
   */
  public static function review(NodeInterface $node): array {
    $saved = (array) (\Drupal::keyValue(self::REVIEW)->get((string) $node->id()) ?? []);
    $interval = (int) ($saved['interval'] ?? 12);
    return [
      'owner' => (int) ($saved['owner'] ?? $node->getOwnerId()),
      'due' => (int) ($saved['due'] ?? ((int) $node->getChangedTime() + $interval * 2628000)),
      'interval' => $interval,
      'ticket' => (string) ($saved['ticket'] ?? ''),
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
  public static function grade(string $text): ?float {
    $sentences = array_filter(preg_split('/(?<=[.!?])\s+/u', $text), static fn($s) => preg_match('/[A-Za-z]/', $s));
    $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    $words = array_values(array_filter($words, static fn($w) => preg_match('/[A-Za-z]/', $w)));
    if (count($words) < 80 || !$sentences) {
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
    $db = \Drupal::database();
    $pages = [];
    $fields = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions('node');
    $mapping = \Drupal::entityTypeManager()->getStorage('node')->getTableMapping();
    foreach ($fields as $name => $storage) {
      if (!in_array($storage->getType(), ['text', 'text_long', 'text_with_summary', 'string_long', 'component_tree', 'link'], TRUE) || $storage->isBaseField()) {
        continue;
      }
      try {
        $table = $mapping->getDedicatedDataTableName($storage);
        $columns = [];
        foreach (['value', 'inputs', 'uri', 'summary'] as $property) {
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
            $or->condition($column, '%' . $db->escapeLike('entity:node/' . $nid), 'LIKE');
          }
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
   * Checks a published page's links and photos; emails the owner if broken.
   *
   * @return array{broken: array<int, array{url: string, kind: string, code: int}>}
   */
  public static function checkPage(NodeInterface $node): array {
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
    if ($result['broken']) {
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
   * Overdue reviews: one Monday ticket and one email each. Daily (cron).
   */
  public static function remind(int $limit = 50): int {
    $now = \Drupal::time()->getRequestTime();
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('status', 1)->sort('changed')->range(0, 2000)->execute();
    $sent = 0;
    foreach (array_chunk($ids, 100) as $chunk) {
      foreach ($storage->loadMultiple($chunk) as $node) {
        $review = self::review($node);
        if ($review['due'] > $now || $review['notified'] >= $review['due']) {
          continue;
        }
        $url = $node->toUrl('canonical', ['absolute' => TRUE])->toString();
        $ticket = $review['ticket'];
        if (\Drupal::hasService('meck_ai_quality.monday')) {
          $monday = \Drupal::service('meck_ai_quality.monday')->upsert($ticket, 'Review page: ' . $node->label(), "This page is due for review.\n$url\nReview it, then use Review › Mark reviewed on the page.", ['entity_type' => 'node', 'entity_id' => (string) $node->id()]);
          $ticket = $monday['ok'] ? $monday['item'] : $ticket;
        }
        self::mail($node, 'review', [
          'subject' => 'Time to review: ' . $node->label(),
          'body' => ["The page \"" . $node->label() . "\" is due for review.", '', "Check that it is still right, then open its Review tab and click Mark reviewed.", $url],
        ]);
        self::saveReview($node, ['notified' => $now, 'ticket' => $ticket]);
        if (++$sent >= $limit) {
          return $sent;
        }
      }
      $storage->resetCache($chunk);
    }
    return $sent;
  }

}
