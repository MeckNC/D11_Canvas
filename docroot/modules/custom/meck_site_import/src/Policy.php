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
    $problems = [];
    foreach ($sections as $section) {
      foreach ($section->getComponents() as $component) {
        $c = $component->get('configuration');
        $html .= match ($c['id']) {
          'meck_text' => $c['data']['text']['value'],
          'meck_heading' => '<h2>' . htmlspecialchars($c['heading']) . '</h2>',
          default => '',
        };
        if (!in_array($c['id'], ['meck_text', 'meck_heading'], TRUE)) {
          $problems[] = "a $type has no place for $c[id]";
        }
      }
    }
    $split = Sections::split($html, $page['title']);
    if (!$split['same']) {
      $problems[] = 'words moved when the text was split into sections';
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
      'fields' => ['field_ord_summary' => mb_substr($summary, 0, 200), 'field_ord_number' => $reference, 'field_ord_official_note' => self::NOTE[$type] ?? '', 'field_ord_sections' => self::numbered($split['items'])],
      'problems' => $problems,
    ];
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
