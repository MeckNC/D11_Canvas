<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

use Drupal\meck_ai_documents\Sections;

/**
 * Puts a live page with official text in the fields of a policy or ordinance.
 *
 * Code alone does this, and no word changes.
 */
final class Policy {

  /**
   * The note without "Amendment notes appear under the sections they changed."
   *
   * Live pages list the dates of changes at the end (Mike, Jan. 1, 2027).
   */
  private const NOTE = [
    'policy' => 'The policies on this site are the official text adopted by the Mecklenburg County Board of County Commissioners.',
    'ordinance' => 'The ordinances on this site are the official text adopted by the Mecklenburg County Board of County Commissioners.',
  ];

  /**
   * @param \Drupal\layout_builder\Section[] $sections
   *   What the page would have been as an ordinary page.
   *
   * @return array{fields: array, problems: string[]}
   */
  public static function fields(array $sections, array $page, string $type): array {
    $html = '';
    $level = 1;
    $problems = [];
    foreach ($sections as $section) {
      foreach ($section->getComponents() as $component) {
        $c = $component->get('configuration');
        $html .= match ($c['id']) {
          'meck_text' => $c['data']['text']['value'],
          'meck_heading' => self::heading((int) ($c['heading_level'] ?? 2), $c['heading']),
          // Panels that open and close are subsections here.
          'meck_accordion' => implode('', array_map(static fn(array $p): string => self::heading($level + 1, $p['title']) . $p['body']['value'], $c['data']['panels'])),
          // Better no page than one that lacks words.
          default => throw new \RuntimeException("A $type has no place for $c[id]"),
        };
        if ($c['id'] !== 'meck_accordion' && preg_match_all('/<h([2-6])\b/', $html, $m)) {
          $level = (int) end($m[1]);
        }
      }
    }
    $split = Sections::split($html, $page['title']);
    if (!$split['same']) {
      $problems[] = 'words moved when the text was split into sections';
    }
    // The opening has no title of its own: it gets the live page's title band.
    $band = self::band($page);
    if ($band !== '' && ($split['items'][0]['heading'] ?? '') === 'Introduction' && $split['items'][0]['number'] === '') {
      $split['items'][0]['heading'] = mb_substr($band, 0, 255);
    }
    elseif ($band !== '' && mb_strtolower($band) !== mb_strtolower($page['title']) && $split['items']) {
      // The policy's formal name, above its first section.
      array_unshift($split['items'], ['heading' => mb_substr($band, 0, 255), 'level' => 'article', 'number' => '', 'body' => ''] + $split['items'][0]);
    }
    $summary = Cleaner::words((string) ($page['fields']['field_summary'][0]['value'] ?? ''));
    $reference = Sections::reference($summary, $type) ?: Sections::reference($summary, 'ordinance');
    if ($reference !== '') {
      // The number has a field of its own.
      $summary = trim((string) preg_replace('/(?:Mecklenburg County, NC )?\b(?:ordinance|policy)\s+(?:book\s+\d+\s+document\s*|no\.?\s*)#?\s*[\w.\-\/]+/i', '', $summary));
    }
    if (mb_strlen($summary) > 200) {
      $problems[] = 'the summary is longer than 200 characters';
    }
    return [
      'fields' => ['field_ord_summary' => mb_substr($summary, 0, 200), 'field_ord_number' => $reference, 'field_ord_official_note' => self::NOTE[$type] ?? '', 'field_ord_sections' => self::lettered(self::numbered($split['items']))],
      'problems' => $problems,
    ];
  }

  /**
   * "A: Intake", "B: Practices" go under the title before them, when it has no
   * text of its own. So does what stands between them.
   */
  public static function lettered(array $items): array {
    foreach ($items as $i => $item) {
      if ($item['body'] !== '' || !preg_match('/^A:\s/', $items[$i + 1]['heading'] ?? '') || $items[$i + 1]['level'] !== $item['level']) {
        continue;
      }
      $last = $i;
      $letter = 'A';
      for ($j = $i + 1; isset($items[$j]); $j++) {
        if (str_starts_with($items[$j]['heading'], "$letter:")) {
          $last = $j;
          $letter++;
        }
      }
      for ($j = $i + 1; $j <= $last; $j++) {
        $items[$j]['level'] = Sections::LEVELS[min(2, array_search($items[$j]['level'], Sections::LEVELS, TRUE) + 1)];
      }
    }
    return $items;
  }

  /**
   * The words in the live page's title band, or ''.
   */
  private static function band(array $page): string {
    foreach ($page['layout'] ?? [] as $section) {
      foreach ($section['components'] ?? [] as $component) {
        if (($component['configuration']['id'] ?? '') === 'datum_block:page-title') {
          $values = json_decode((string) ($component['configuration']['values'] ?? ''), TRUE);
          return Cleaner::words((string) ($values['title'] ?? ''));
        }
      }
    }
    return '';
  }

  private static function heading(int $level, string $text): string {
    $level = max(2, min(6, $level));
    return "<h$level>" . htmlspecialchars($text) . "</h$level>";
  }

  /**
   * A numbered section with no title, "10. The Board ...", is one too.
   *
   * It has to come right after the number before it.
   */
  public static function numbered(array $items): array {
    $out = [];
    foreach ($items as $item) {
      while (preg_match('/^(\d+)\.?$/', $item['number'], $n)
        && preg_match('~^(.*?)<p>\s*<strong>\s*' . ($n[1] + 1) . '\.\s*</strong>(?:\s|&nbsp;|\x{00A0})*(.*)$~su', $item['body'], $m)) {
        $out[] = ['body' => trim($m[1])] + $item;
        $item = ['level' => $item['level'], 'number' => ($n[1] + 1) . '.', 'heading' => '', 'body' => "<p>$m[2]"];
      }
      $out[] = $item;
    }
    return $out;
  }

}
