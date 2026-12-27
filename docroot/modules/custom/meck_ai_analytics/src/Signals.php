<?php

declare(strict_types=1);

namespace Drupal\meck_ai_analytics;

/**
 * Signs that visitors are stuck on a page. Plain arithmetic, no AI.
 *
 * One sign alone is often harmless: someone who finds a phone number and
 * leaves has succeeded. A page is reported when two agree.
 */
final class Signals {

  /**
   * People a month below which numbers say nothing.
   */
  public const MIN_PEOPLE = 50;

  public const MIN_ANSWERS = 10;

  /**
   * The signs on one page.
   *
   * @param array $p
   *   users, bounce, tasks (each: label, starts, finishes), yes, no,
   *   reasons (label => count), searches (term => times), broken (path =>
   *   times).
   *
   * @return array<string, array{text: string, people: int, try: string}>
   */
  public static function of(array $p): array {
    $out = [];
    $users = (int) ($p['users'] ?? 0);
    foreach ($p['tasks'] ?? [] as $task) {
      $starts = $task['starts']['month'];
      $finishes = min($starts, $task['finishes']['month']);
      if ($starts >= self::MIN_PEOPLE && $finishes / $starts < 0.4) {
        $out['task'] = [
          'text' => sprintf('%s: %s people opened this page and %s (%d%%) clicked through.', $task['label'], number_format($starts), number_format($finishes), round(100 * $finishes / $starts)),
          'people' => $starts - $finishes,
          'try' => 'Put the link or button for this task near the top of the page, and name it with the words people use.',
        ];
      }
      [$phone, $phone_done] = [$task['starts']['mobile'], $task['finishes']['mobile']];
      [$computer, $computer_done] = [$task['starts']['desktop'], $task['finishes']['desktop']];
      if ($phone >= self::MIN_PEOPLE && $computer >= self::MIN_PEOPLE && $computer_done > 0 && $phone_done / $phone < 0.5 * $computer_done / $computer) {
        $out['phone'] = [
          'text' => sprintf('On phones, %d%% clicked through. On computers, %d%% did.', round(100 * $phone_done / $phone), round(100 * $computer_done / $computer)),
          'people' => $phone - $phone_done,
          'try' => 'Open the page on a phone and check that the link or button can be seen and tapped without scrolling far.',
        ];
      }
    }
    $answers = (int) ($p['yes'] ?? 0) + (int) ($p['no'] ?? 0);
    if ($answers >= self::MIN_ANSWERS && $p['no'] / $answers > 0.5) {
      $reasons = $p['reasons'] ?? [];
      arsort($reasons);
      $top = array_key_first($reasons);
      $out['feedback'] = [
        'text' => sprintf('%d of %d people who answered said the page did not help.', $p['no'], $answers) . ($top !== NULL ? sprintf(' The top reason, picked %s: "%s."', $reasons[$top] === 1 ? 'once' : $reasons[$top] . ' times', $top) : ''),
        'people' => (int) $p['no'],
        'try' => 'Read the comments on this page and add what people say is missing near the top.',
      ];
    }
    if ($users >= self::MIN_PEOPLE && ($p['bounce'] ?? 0) >= 0.7) {
      $out['left'] = [
        'text' => sprintf('%d%% of visits ended here within seconds, with no click.', round(100 * $p['bounce'])),
        'people' => (int) round($users * $p['bounce']),
        'try' => 'Check that the title and first sentence say plainly what people can do on this page.',
      ];
    }
    $searches = $p['searches'] ?? [];
    $times = array_sum($searches);
    if ($times >= 10 && $times >= 0.1 * $users) {
      arsort($searches);
      $out['search'] = [
        'text' => sprintf('People searched the site from this page %s times, most often for %s.', number_format($times), implode(', ', array_map(static fn($t) => '"' . $t . '"', array_slice(array_map('strval', array_keys($searches)), 0, 3)))),
        'people' => $times,
        'try' => 'Add a link to what people search for from this page.',
      ];
    }
    $broken = $p['broken'] ?? [];
    if (array_sum($broken) >= 10) {
      arsort($broken);
      $out['broken'] = [
        'text' => sprintf('A link on this page led to a missing page %s times: %s.', number_format(array_sum($broken)), array_key_first($broken)),
        'people' => array_sum($broken),
        'try' => 'Fix or remove the broken link.',
      ];
    }
    return $out;
  }

}
