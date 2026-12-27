<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

use Drupal\meck_ai_quality\PageFetcher;

/**
 * Splits an ordinance or policy into its articles, sections and subsections.
 *
 * Code alone does this, from the headings and the document's own numbers, so
 * no word can change. The parts are what the Ordinance and Policy content
 * types store; their Contents, links and filter come from them.
 */
final class Sections {

  public const LEVELS = ['article', 'section', 'subsection'];

  private const TOP = 'article|chapter|part|title|appendix|exhibit|attachment|schedule';

  private const NUMBER = '\d+(?:[.\-]\d+)*[a-z]?|[ivxlc]+|[a-z]';

  /**
   * Words that start a sentence, not a title.
   */
  private const SENTENCE = '/^(?:this|that|these|those|it|if|no|any|all|each|every|be|whereas|in|on|the following)\b/i';

  /**
   * @param string $html
   *   The page's HTML, with its headings from h2.
   * @param string $title
   *   The page title; a heading with the same words is dropped.
   *
   * @return array{items: array<int, array{level: string, number: string, heading: string, body: string}>, same: bool}
   *   same: whether every word is still there, in order.
   */
  public static function split(string $html, string $title): array {
    $dom = PageFetcher::dom('<div id="part">' . $html . '</div>');
    $root = $dom->getElementById('part');
    $before = self::letters($root->textContent);
    $items = [];
    $now = ['tag' => '', 'word' => '', 'num' => '', 'number' => '', 'heading' => '', 'body' => ''];
    $dropped = '';
    foreach (iterator_to_array($root->childNodes) as $node) {
      $text = self::line($node->textContent);
      if (preg_match('/^h[2-6]$/', $node->nodeName) && $text !== '' && mb_strlen($text) < 240 && !preg_match('/^an ordinance\b/i', $text)) {
        $items[] = $now;
        $now = ['tag' => $node->nodeName, 'body' => ''] + self::number($text);
        // A picture in a heading goes below it.
        foreach ($node->getElementsByTagName('img') as $img) {
          $now['body'] .= '<p>' . $dom->saveHTML($img) . '</p>';
        }
        continue;
      }
      $start = $node->nodeName === 'p' ? self::start($node) : NULL;
      if ($start) {
        $items[] = $now;
        $now = ['tag' => '', 'body' => ''] + $start;
      }
      if (preg_match('/^h[2-6]$/', $node->nodeName)) {
        // "An ordinance to ..." is the opening of the text, not a section.
        $p = $dom->createElement('p');
        while ($node->firstChild) {
          $p->appendChild($node->firstChild);
        }
        $node->parentNode->replaceChild($p, $node);
        $node = $p;
      }
      if (self::line($node->textContent) !== '' || ($node instanceof \DOMElement && ($node->nodeName === 'img' || $node->getElementsByTagName('img')->length))) {
        $now['body'] .= ($now['body'] === '' ? '' : "\n") . trim((string) $dom->saveHTML($node));
      }
    }
    $items[] = $now;
    $items = array_values(array_filter($items, static fn($i) => $i['body'] !== '' || $i['number'] !== '' || $i['heading'] !== ''));
    $first = $items[0] ?? NULL;
    if ($first && $first['number'] === '' && $first['body'] === '' && self::letters($first['heading']) === self::letters($title)) {
      $dropped = $first['heading'];
      array_shift($items);
    }
    $levels = self::levels($items);
    $out = [];
    foreach ($items as $i => $item) {
      // "1." at the top is not "Article 1": the dot keeps it as written.
      $plain = $levels[$i] === 0 && $item['word'] === '' && preg_match('/^\d+$/', $item['num']);
      $out[] = [
        'level' => self::LEVELS[$levels[$i]],
        'number' => $item['number'] . ($plain ? '.' : ''),
        'heading' => $item['heading'] === '' && $item['number'] === '' ? 'Introduction' : $item['heading'],
        'body' => self::nest($item['body']),
      ];
    }
    $after = $dropped;
    foreach ($items as $item) {
      $after .= ' ' . $item['number'] . ' ' . $item['heading'] . ' ' . strip_tags($item['body']);
    }
    return ['items' => $out, 'same' => self::letters(html_entity_decode($after, ENT_QUOTES | ENT_HTML5)) === $before];
  }

  /**
   * Main sections that come right after one that is not the number before.
   *
   * @return string[]
   *   Such as "Sec. IV after Sec. II".
   */
  public static function gaps(array $items): array {
    $out = [];
    $last = NULL;
    foreach ($items as $item) {
      if ($item['level'] !== self::LEVELS[0] || !preg_match('/^(\D*?)\s*(\d+|[IVXLC]+)\.?$/i', $item['number'], $m) || preg_match('/^(?:appendix|exhibit|attachment|schedule)/i', $m[1])) {
        continue;
      }
      $value = ctype_digit($m[2]) ? (int) $m[2] : Scans::roman(strtolower($m[2]));
      if ($last === NULL ? $value !== 1 : $value !== $last[0] + 1) {
        $out[] = $last === NULL ? $item['number'] . ' comes first' : $item['number'] . ' comes after ' . $last[1];
      }
      $last = [$value, $item['number']];
    }
    return $out;
  }

  /**
   * Items with printed labels as nested lists.
   */
  private static function nest(string $html): string {
    if (!preg_match('/<p>\s*' . Scans::LABEL . '/', $html)) {
      return $html;
    }
    $dom = PageFetcher::dom('<div id="part">' . $html . '</div>');
    $root = $dom->getElementById('part');
    Scans::lists($root);
    return trim(implode('', array_map(static fn($n) => $dom->saveHTML($n), iterator_to_array($root->childNodes))));
  }

  /**
   * The number at the start of a heading, and the rest of it.
   */
  private static function number(string $text): array {
    // "ARTICLE IV. FEES", "Section 2.1 Fees", "§ 5-3".
    if (preg_match('/^(' . self::TOP . '|section|sec\.?|§)\s*(' . self::NUMBER . ')(?![\p{L}\p{N}])[\s.:)–—-]*(.*)$/iu', $text, $m) && ($m[1] === '§' || preg_match('/^\S+\s/', $text))) {
      $word = mb_strtolower(rtrim($m[1], '.'));
      $name = $m[1] === '§' ? '§' : mb_convert_case($m[1], MB_CASE_TITLE);
      return ['word' => in_array($word, ['section', 'sec', '§'], TRUE) ? 'section' : $word, 'num' => $m[2], 'number' => $name . ' ' . $m[2], 'heading' => preg_replace('/(?<=\p{L}{2})\.$/u', '', trim($m[3]))];
    }
    // "7.200 Buffers", "3. Scope", "IV. Fees", "B. Hours".
    if (preg_match('/^(?:(\d+(?:[.\-]\d+)+|\d{1,3})[.):]?\s+|([IVXLC]+|[A-Z])[.)]\s+)(?=[\p{L}"“(])(.+)$/u', $text, $m)) {
      $num = $m[1] !== '' ? $m[1] : $m[2];
      return ['word' => '', 'num' => $num, 'number' => $num . ($m[1] === '' ? '.' : ''), 'heading' => trim($m[3])];
    }
    return ['word' => '', 'num' => '', 'number' => '', 'heading' => $text];
  }

  /**
   * A section that starts inside a paragraph: "Section 1. Title. The ...".
   *
   * Takes the number and title off the paragraph.
   */
  private static function start(\DOMElement $p): ?array {
    $first = $p->firstChild;
    while ($first instanceof \DOMText && trim($first->data) === '') {
      $first = $first->nextSibling;
    }
    if (!$first) {
      return NULL;
    }
    if ($first->nodeName === 'strong') {
      $text = self::line($first->textContent);
      $found = self::number($text);
      if ($found['number'] === '' || mb_strlen($text) > 160 || ($found['heading'] === '' && $found['word'] === '')) {
        return NULL;
      }
      $p->removeChild($first);
      // A line break and a stray mark after the title go with it.
      while ($p->firstChild && ($p->firstChild->nodeName === 'br' || ($p->firstChild instanceof \DOMText && trim($p->firstChild->data) === ''))) {
        $p->removeChild($p->firstChild);
      }
      if ($found['heading'] === '' && $p->firstChild instanceof \DOMText) {
        $found['heading'] = self::title($p->firstChild);
      }
      $found['heading'] = rtrim($found['heading'], ' .');
      return $found;
    }
    // The mark after the number tells a start from "Section 5 of the act".
    if (!$first instanceof \DOMText || !preg_match('/^\s*(article|section|sec\.?)\s+(' . self::NUMBER . ')\s*[.:–—]\s*(?=\S|$)/iu', $first->data, $m) || !preg_match('/^\s*\p{Lu}/u', $m[0])) {
      return NULL;
    }
    $found = self::number(self::line($m[0]));
    $first->data = substr($first->data, strlen($m[0]));
    $found['heading'] = self::title($first);
    return $found;
  }

  /**
   * Takes a short title off the start of a text: "Fees. The fee is ...".
   */
  private static function title(\DOMText $text): string {
    // The whole paragraph is the title.
    $all = self::line($text->data);
    if ($all !== '' && !$text->nextSibling && preg_match('/^\p{Lu}[^.:;]{2,90}\.?$/u', $all) && count(explode(' ', $all)) <= 12 && !preg_match(self::SENTENCE, $all)) {
      $text->data = '';
      return rtrim($all, '.');
    }
    if (!preg_match('/^\s*[–—:.]*\s*([^.:;]{2,90})[.:]\s+(?=\S)/u', $text->data, $m)) {
      return '';
    }
    $title = self::line($m[1]);
    if (count(explode(' ', $title)) > 9 || preg_match(self::SENTENCE, $title) || !preg_match('/^["“(]?[\p{Lu}\d]/u', $title)) {
      return '';
    }
    $text->data = substr($text->data, strlen($m[0]));
    return $title;
  }

  /**
   * The level of each item: 0, 1 or 2.
   */
  private static function levels(array $items): array {
    $words = array_column($items, 'word');
    $main = array_intersect($words, ['article', 'chapter']) !== [];
    $top = array_filter($words, static fn($w) => $w !== '' && $w !== 'section') !== [];
    $nums = array_column($items, 'num');
    // Chapter 9, Part 1, then 9.101.
    $middle = $main && array_intersect($words, ['part', 'title']) !== [];
    // 7.000, 7.200 and 7.210, as in the County's own ordinances.
    $hundreds = preg_grep('/^\d+\.\d00$/', $nums) !== [];
    $ones = array_filter($items, static fn($i) => in_array($i['word'], ['', 'section'], TRUE) && preg_match('/^\d+(?:\.0+)?$/', $i['num'])) !== [];
    $out = [];
    foreach ($items as $item) {
      $by_tag = max(0, min(2, (int) substr($item['tag'] ?: 'h2', 1) - 2));
      $out[] = match (TRUE) {
        in_array($item['word'], ['part', 'title'], TRUE) => $main ? 1 : 0,
        $item['word'] !== '' && $item['word'] !== 'section' => 0,
        $hundreds && preg_match('/^\d+\.\d{3}$/', $item['num']) === 1 => str_ends_with($item['num'], '.000') ? 0 : (str_ends_with($item['num'], '00') ? 1 : 2),
        preg_match('/^\d/', $item['num']) === 1 => min(2, ($top ? 1 : 0) + ($middle ? 1 : 0) + ($ones ? 1 : 0) + count(preg_split('/[.\-]/', (string) preg_replace('/\.0+$/', '', $item['num']))) - (preg_match('/^\d+(?:\.0+)?[a-z]?$/', $item['num']) ? ($ones ? 2 : 1) : 2)),
        $item['word'] === 'section' => ($top ? 1 : 0) + ($middle ? 1 : 0),
        default => $by_tag,
      };
    }
    return array_map(static fn($l) => max(0, $l), $out);
  }

  /**
   * "Ordinance No. 2026-14" or "Policy No. 4.2", when the text says so.
   */
  public static function reference(string $text, string $type): string {
    $word = $type === 'policy' ? 'policy' : 'ordinance';
    if ($type === 'ordinance' && preg_match('/\bordinance\s+book\s+(\d+)\s+document\s*(?:no\.?|#)?\s*(\d+)/iu', mb_substr($text, 0, 3000), $m)) {
      return 'Ordinance Book ' . $m[1] . ', Document ' . $m[2];
    }
    return preg_match('/\b' . $word . '\s*(?:no\.?|number|num\.|#)\s*[:#]?\s*((?=[\w.\-\/]*\d)[\w][\w.\-\/]{0,30})/iu', mb_substr($text, 0, 3000), $m)
      ? ucfirst($word) . ' No. ' . rtrim($m[1], '.-/') : '';
  }

  /**
   * Which kind of page a PDF is most likely for.
   */
  public static function guess(string $title, string $start): string {
    $start = mb_substr(self::line($start), 0, 1200);
    foreach (['ordinance', 'policy'] as $type) {
      // File names cut words short: "Discrimination Ordin".
      if (preg_match('/\b' . ($type === 'ordinance' ? 'ordin(?:ance|an?c?)?' : $type) . '\b(?!\s+(?:holder|limit|period|quote))/i', $title)) {
        return $type;
      }
    }
    return match (TRUE) {
      preg_match('/\ban ordinance\b|\bordinance\s+(?:no\.?|number|#)|\bORDINANCE\b/', $start) === 1 || preg_match('/be it (?:therefore )?ordained/i', $start) === 1 => 'ordinance',
      preg_match('/\bpolicy\s+(?:statement|title|name|(?:no\.?|number|#)\s*:?\s*\d)|\bpolicies and procedures\b/i', $start) === 1 && !preg_match('/\binsur(?:ed|ance)\b/i', $start) => 'policy',
      default => 'page',
    };
  }

  private static function line(string $text): string {
    return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
  }

  private static function letters(string $text): string {
    return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $text));
  }

}
