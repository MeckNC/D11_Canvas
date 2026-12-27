<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

/**
 * One page's health, from checks that have run already (A05, A10, A12).
 *
 * Accessibility errors, broken links and slow loading in one word, for the
 * Content page. Page status, beside it, is about the content: its review date,
 * owner and old facts. Nothing is checked here and nothing is changed.
 */
final class PageHealth {

  public const UNKNOWN = 0;
  public const POOR = 1;
  public const FAIR = 2;
  public const GOOD = 3;

  /**
   * The daily accessibility check of pages nobody has saved lately.
   */
  public const QUEUE = 'meck_ai_quality_page_check';

  /**
   * Days before a page is checked again.
   */
  private const DAYS = 30;

  /**
   * The health of these pages.
   *
   * @param int[] $nids
   *   Node IDs.
   *
   * @return array<int, array{level: int, why: string[]}>
   *   By node ID. why: what is wrong, worst first.
   */
  public static function of(array $nids): array {
    if (!$nids) {
      return [];
    }
    $keys = array_map('strval', $nids);
    $checks = \Drupal::keyValue('meck_ai_quality_check')->getMultiple($keys);
    // Content review checks the links of every published page each month.
    $links = \Drupal::keyValue('meck_canvas_page_checks')->getMultiple($keys);
    $speed = \Drupal::service('meck_ai_quality.speed')->results($nids);
    $out = [];
    foreach ($nids as $nid) {
      $out[$nid] = self::rate((array) ($checks[$nid] ?? []), (array) ($links[$nid] ?? []), (int) ($speed[$nid]['level'] ?? Speed::NONE));
    }
    return $out;
  }

  /**
   * One page's health from its saved checks.
   */
  public static function rate(array $check, array $links, int $speed): array {
    $counts = SaveCheck::counts($check);
    $known = isset($check['a11y']);
    $broken = isset($check['links']) ? $counts['broken'] : NULL;
    // The newer of the two link checks counts.
    if (isset($links['time']) && ($broken === NULL || $links['time'] > ($check['time'] ?? 0))) {
      $broken = count((array) ($links['broken'] ?? []));
    }
    $why = [];
    $t = \Drupal::translation();
    if ($counts['errors']) {
      $why[] = (string) $t->formatPlural($counts['errors'], '1 accessibility error', '@count accessibility errors');
    }
    if ($broken) {
      $why[] = (string) $t->formatPlural($broken, '1 broken link or photo', '@count broken links or photos');
    }
    $poor = (bool) $why;
    if ($speed === Speed::SLOW) {
      $why[] = (string) t('Slow on phones');
    }
    if ($counts['warnings']) {
      $why[] = (string) $t->formatPlural($counts['warnings'], '1 accessibility warning', '@count accessibility warnings');
    }
    $level = match (TRUE) {
      $poor => self::POOR,
      (bool) $why => self::FAIR,
      !$known => self::UNKNOWN,
      default => self::GOOD,
    };
    // "Good" would say too much about what nobody has looked at.
    if ($level !== self::UNKNOWN) {
      if (!$known) {
        $why[] = (string) t('Accessibility not checked yet');
      }
      if ($broken === NULL) {
        $why[] = (string) t('Links not checked yet');
      }
    }
    return ['level' => $level, 'why' => $why];
  }

  /**
   * Good, Fair, Poor or Not checked.
   */
  public static function label(int $level): string {
    return (string) match ($level) {
      self::GOOD => t('Good'),
      self::FAIR => t('Fair'),
      self::POOR => t('Poor'),
      default => t('Not checked'),
    };
  }

  /**
   * Published pages to check next: never checked first, then the oldest.
   *
   * @return int[]
   *   Node IDs.
   */
  public static function due(int $limit): array {
    $checks = \Drupal::keyValue('meck_ai_quality_check')->getAll();
    $before = \Drupal::time()->getRequestTime() - self::DAYS * 86400;
    $due = [];
    foreach (\Drupal::entityTypeManager()->getStorage('node')->getQuery()->accessCheck(FALSE)->condition('status', 1)->execute() as $nid) {
      $time = isset($checks[$nid]['a11y']) ? (int) $checks[$nid]['time'] : 0;
      if ($time < $before) {
        $due[(int) $nid] = $time;
      }
    }
    asort($due);
    return array_slice(array_keys($due), 0, $limit);
  }

  /**
   * Checks one page's accessibility and keeps what is known about its links.
   */
  public static function check(int $nid): void {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load($nid);
    if (!$node?->isPublished()) {
      return;
    }
    $save = \Drupal::service('meck_ai_quality.save_check');
    $last = $save->last($nid);
    $result = $save->run($node, FALSE);
    if ($last && isset($last['links']) && (int) $last['vid'] === $result['vid']) {
      $result['links'] = $last['links'];
    }
    $save->store($node, $result);
  }

}
