<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks;

/**
 * Fixes that need no AI: the same problem always gets the same fix.
 *
 * Each fix is the exact HTML before and after, so that it can be undone.
 * Everything else in the text stays as it is, byte for byte.
 */
final class CodeFixes {

  private const BULLET = '(?:[\x{2022}\x{00B7}\x{25AA}\x{25CF}\x{2023}\x{25E6}*]|&bull;|&middot;|[\x{2013}-](?=\s))';

  private const MONTHS = ['January' => 'Jan.', 'February' => 'Feb.', 'August' => 'Aug.', 'September' => 'Sept.', 'October' => 'Oct.', 'November' => 'Nov.', 'December' => 'Dec.'];

  /**
   * Fixes the HTML of one text.
   *
   * @param string $html
   *   The text.
   * @param callable $allowed
   *   Gets the rule and the HTML; FALSE for a fix that someone has undone.
   * @param array<string, int> $levels
   *   The right level for a heading, by its text, from the whole page.
   *
   * @return array{0: string, 1: array<int, array{rule: string, before: string, after: string, reason: string}>}
   */
  public static function html(string $html, callable $allowed, array $levels = []): array {
    $fixes = [];
    $run = static function (string $rule, string $pattern, callable $fix, string $reason) use (&$html, &$fixes, $allowed): void {
      $html = (string) (preg_replace_callback($pattern, static function (array $m) use ($rule, $fix, $reason, $allowed, &$fixes): string {
        $after = $fix($m);
        if ($after === NULL || $after === $m[0] || !$allowed($rule, $m[0])) {
          return $m[0];
        }
        $fixes[] = ['rule' => $rule, 'before' => $m[0], 'after' => $after, 'reason' => $reason];
        return $after;
      }, $html) ?? $html);
    };
    $plain = static fn(string $h): string => trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5)));
    $blank = '(?:\s|&nbsp;|\x{00A0}|<br\s*/?>)*';

    $img = '<img\b(?![^>]*\ssrc\s*=\s*["\']?[^"\'\s>])[^>]*>';
    $run('img-empty', "~<p\\b[^>]*>$blank$img$blank</p>\\s*|$img~iu", static fn(): string => '', 'This picture had no file, so nothing showed. To add a photo, use a photo component. It opens the DAM.');
    $run('heading-empty', "~<(h[1-6])\\b[^>]*>$blank</\\1>\\s*~iu", static fn(): string => '', 'An empty heading was removed. Screen readers announce it.');
    $run('list-empty-item', "~<li\\b[^>]*>$blank</li>\\s*~iu", static fn(): string => '', 'An empty bullet was removed. Screen readers announce it.');
    $run('empty-paragraphs', "~(?:<p\\b[^>]*>$blank</p>\\s*){2,}~iu", static fn(): string => '', 'Empty paragraphs used for space were removed. Screen readers read each one as "blank."');

    // Alignment: body text is left-aligned.
    $run('text-centered', '~<(p|li|td|dd|blockquote)\b([^>]*(?:text-align-(?:center|justify)|text-align\s*:\s*(?:center|justify))[^>]*)>((?:(?!</\1>).)*)</\1>~isu', static function (array $m) use ($plain): ?string {
      if (mb_strlen($plain($m[3])) < 40 && !str_contains(strtolower($m[2]), 'justify')) {
        return NULL;
      }
      $attributes = (string) preg_replace(['~\s*text-align-(?:center|justify)\b~i', '~\s*text-align\s*:\s*(?:center|justify)\s*;?~i'], '', $m[2]);
      $attributes = (string) preg_replace(['~\s+(?:class|style)\s*=\s*(["\'])\s*\1~i', '~(\s(?:class|style)\s*=\s*["\'])\s+~i'], ['', '$1'], $attributes);
      return '<' . $m[1] . rtrim($attributes) . '>' . $m[3] . '</' . $m[1] . '>';
    }, 'Body text is left-aligned on County sites. Centered text is harder to read.');

    // Paragraphs, or lines inside one paragraph, typed to look like a list.
    $why = 'Typed bullets or numbers became a real list, so screen readers announce it as one.';
    $run('list-fake', '~(?:<p\b[^>]*>(?:(?!</?p\b|<br).)+</p>\s*){2,}~isu', static function (array $m): ?string {
      preg_match_all('~(<p\b[^>]*>)((?:(?!</?p\b).)+)</p>~isu', $m[0], $lines);
      return self::lists($lines[2], $lines[0]);
    }, $why);
    $run('list-fake', '~(<p\b[^>]*>)((?:(?!</?p\b).)*<br\s*/?>(?:(?!</?p\b).)*)</p>~isu', static function (array $m): ?string {
      $lines = preg_split('~<br\s*/?>~i', $m[2]);
      // A tag that starts on one line and ends on another cannot be cut.
      foreach ($lines as $line) {
        preg_match_all('~<(\w+)\b[^>]*(?<!/)>~', $line, $open);
        preg_match_all('~</(\w+)>~', $line, $close);
        $open = array_diff(array_map('strtolower', $open[1]), ['img', 'drupal-media']);
        if (count($open) !== count($close[1])) {
          return NULL;
        }
      }
      return self::lists($lines, NULL, $m[1]);
    }, $why);

    // Headings.
    $run('heading-fake', '~<p\b[^>]*>\s*<(strong|b)>((?:(?!<).){1,80})</\1>\s*</p>(?=\s*<(?:p|ul|ol|table)\b)~isu', static function (array $m) use ($plain, $levels): ?string {
      $text = $plain($m[2]);
      if ($text === '' || preg_match('~[.:;,?!]$~u', $text)) {
        return NULL;
      }
      $level = max(2, min(6, $levels[$text] ?? 2));
      return "<h$level>" . trim($m[2]) . "</h$level>";
    }, 'Bold text used as a heading became a real heading, so people can jump to it.');
    $run('heading-order', '~<h([2-6])\b([^>]*)>((?:(?!</h\1>).)*)</h\1>~isu', static function (array $m) use ($plain, $levels): ?string {
      $level = $levels[$plain($m[3])] ?? 0;
      return $level && $level < (int) $m[1] ? "<h$level{$m[2]}>{$m[3]}</h$level>" : NULL;
    }, 'The heading skipped a level.');

    // Links to files say so.
    $run('link-file-type', '~<a\b[^>]*\bhref\s*=\s*"[^"]*\.(pdf|docx?|xlsx?|pptx?)(?:[?#][^"]*)?"[^>]*>((?:(?!</a>|<img).)*)</a>(?!\s*\((?:pdf|word|excel|powerpoint))~isu', static function (array $m) use ($plain): ?string {
      $type = ['pdf' => 'PDF', 'doc' => 'Word', 'xls' => 'Excel', 'ppt' => 'PowerPoint'][substr(strtolower($m[1]), 0, 3)];
      if ($plain($m[2]) === '' || preg_match('~\b(pdf|docx?|word|xlsx?|excel|spreadsheet|pptx?|powerpoint)\b~i', $plain($m[2]))) {
        return NULL;
      }
      return substr($m[0], 0, -4) . " ($type)</a>";
    }, 'The link now says what kind of file it opens.');

    // Tables: a first row of short labels is the header row.
    $run('table-headers', '~<table\b(?:(?!</table>|<th\b).)*</table>~isu', static function (array $m) use ($plain): ?string {
      if (stripos($m[0], 'role="presentation"') !== FALSE || preg_match_all('~<tr\b~i', $m[0]) < 2 || !preg_match('~<tr\b[^>]*>.*?</tr>~isu', $m[0], $row)) {
        return NULL;
      }
      preg_match_all('~<td\b[^>]*>(.*?)</td>~isu', $row[0], $cells);
      foreach ($cells[1] as $cell) {
        if ($plain($cell) === '' || mb_strlen($plain($cell)) > 60 || !preg_match('~\p{L}~u', $plain($cell)) || preg_match('~colspan~i', $row[0])) {
          return NULL;
        }
      }
      $header = (string) preg_replace(['~<td\b~i', '~</td>~i'], ['<th scope="col"', '</th>'], $row[0]);
      return count($cells[1]) > 1 ? substr_replace($m[0], $header, (int) strpos($m[0], $row[0]), strlen($row[0])) : NULL;
    }, 'The first row became the header row, so screen readers read the column name with each cell.');
    return [$html, $fixes];
  }

  /**
   * Turns runs of typed list lines into lists.
   *
   * @param string[] $lines
   *   The lines, without their paragraph.
   * @param string[]|null $whole
   *   Each line with its paragraph, or NULL for lines inside one paragraph.
   *
   * @return string|null
   *   NULL when there is no list in it.
   */
  private static function lists(array $lines, ?array $whole, string $open = '<p>'): ?string {
    $space = '(?:\s|&nbsp;|\x{00A0})';
    // The bullet or number can be inside bold: "<strong>1. Parks:</strong>".
    $tags = '((?:<(?:strong|b|em|i|u|span)\\b[^>]*>' . $space . '*)*)';
    $kind = static function (string $line) use ($space, $tags): ?array {
      $found = match (TRUE) {
        (bool) preg_match("~^$space*$tags" . self::BULLET . "$space*(\\S.*)$~isu", $line, $m) => ['ul', 0, $m[1] . $m[2]],
        (bool) preg_match("~^$space*$tags(\\d{1,2})[.)](?:$space+|(?=</))(\\S.*)$~isu", $line, $m) => ['ol', (int) $m[2], $m[1] . $m[3]],
        (bool) preg_match("~^$space*$tags([a-z])[.)](?:$space+|(?=</))(\\S.*)$~su", $line, $m) => ['ol type="a"', ord($m[2]) - 96, $m[1] . $m[3]],
        default => NULL,
      };
      if ($found) {
        // Bold that held only the number is empty now.
        $found[2] = trim((string) preg_replace('~^(?:<(\\w+)\\b[^>]*>\\s*</\\1>' . $space . '*)+~u', '', $found[2]));
      }
      return $found && $found[2] !== '' ? $found : NULL;
    };
    $out = [];
    $found = FALSE;
    $text = [];
    $flush = static function () use (&$text, &$out, $whole, $open): void {
      if ($text) {
        $out[] = $whole ? implode('', $text) : (trim(strip_tags(implode('', $text), ['img', 'drupal-media'])) === '' ? '' : $open . trim(implode('<br>', $text)) . '</p>');
      }
      $text = [];
    };
    for ($i = 0; $i < count($lines); $i++) {
      $first = $kind($lines[$i]);
      $items = $first ? [$first[2]] : [];
      // Numbers have to count on: "4." after "2." means something else.
      while ($first && isset($lines[$i + count($items)]) && ($next = $kind($lines[$i + count($items)])) && $next[0] === $first[0]
        && ($first[0] === 'ul' || $next[1] === $first[1] + count($items))) {
        $items[] = $next[2];
      }
      if (count($items) < 2) {
        $text[] = $whole ? $whole[$i] : $lines[$i];
        continue;
      }
      $flush();
      $start = $first[0] !== 'ul' && $first[1] !== 1 ? ' start="' . $first[1] . '"' : '';
      $out[] = '<' . $first[0] . $start . '>' . implode('', array_map(static fn(string $item): string => "<li>$item</li>", $items)) . '</' . substr($first[0], 0, 2) . '>';
      $found = TRUE;
      $i += count($items) - 1;
    }
    $flush();
    return $found ? implode('', $out) : NULL;
  }

  /**
   * AP style for dates, times and dollars, in plain text or HTML.
   *
   * @return array{0: string, 1: array}
   *   As html().
   */
  public static function ap(string $text, callable $allowed): array {
    $fixes = [];
    $months = implode('|', array_keys(self::MONTHS));
    $short = 'Jan|Feb|Aug|Sept?|Oct|Nov|Dec';
    $every = "$months|March|April|May|June|July|(?:$short)\\.?";
    $rules = [
      // 9:00 AM, 9am and 9:30 p.m. The "." that ends a sentence is not doubled.
      ['ap-time', '~(?<![\d:.$])(1[0-2]|0?[1-9])(?::([0-5]\d))?(?:\s|&nbsp;|\x{00A0})?([ap])(?:m\b(?!\.m)|\.(?:\s)?m\.)(\.?)~iu', static function (array $m): string {
        $hour = (int) $m[1];
        $minutes = $m[2] === '' || $m[2] === '00' ? '' : ':' . $m[2];
        $half = strtolower($m[3]);
        if ($hour === 12 && $minutes === '') {
          // After "12 p.m." nobody knows whether the period ends a sentence.
          return preg_match('~[ap]\.\s?m\.~i', $m[0]) ? $m[0] : ($half === 'p' ? 'noon' : 'midnight') . $m[4];
        }
        // "9 AM." ends a sentence, and "9 a.m." already has its period.
        return "$hour$minutes $half.m.";
      }, 'AP style for times.'],
      ['ap-date', "~\\b($every)(\\s|&nbsp;)(\\d{1,2})(?:st|nd|rd|th)?(?![\\p{L}\\d])~u", static function (array $m): string {
        $month = self::MONTHS[$m[1]] ?? (strlen($m[1]) < 5 && !in_array($m[1], ['May', 'June', 'July'], TRUE) ? ($m[1] === 'Sep' ? 'Sept' : rtrim($m[1], '.')) . '.' : $m[1]);
        return $month . $m[2] . $m[3];
      }, 'AP style for dates.'],
      ['ap-money', '~\$(\d[\d,]*)\.00\b~', static fn(array $m): string => '$' . $m[1], 'AP style for dollars: no ".00."'],
    ];
    foreach ($rules as [$rule, $pattern, $fix, $reason]) {
      // Words only: never inside a tag.
      $parts = preg_split('~(<[^>]*>)~', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
      foreach ($parts as $i => $part) {
        if ($i % 2 || $part === '') {
          continue;
        }
        $parts[$i] = preg_replace_callback($pattern, static function (array $m) use ($rule, $fix, $reason, $allowed, &$fixes): string {
          $after = $fix($m);
          if ($after === $m[0] || !$allowed($rule, $m[0])) {
            return $m[0];
          }
          $fixes[] = ['rule' => $rule, 'before' => $m[0], 'after' => $after, 'reason' => $reason];
          return $after;
        }, $part) ?? $part;
      }
      $text = implode('', $parts);
    }
    return [$text, $fixes];
  }

  /**
   * The right level for each heading and bold line, from the whole page.
   *
   * @return array<string, int>
   *   By text. A text that is used twice with different levels is left out.
   */
  public static function levels(\DOMDocument $dom): array {
    $xpath = new \DOMXPath($dom);
    $out = [];
    $twice = [];
    $last = 1;
    $first = TRUE;
    foreach ($xpath->query('//main//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6 or (self::p and (strong or b))]') as $el) {
      $text = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $el->textContent));
      if ($text === '') {
        continue;
      }
      if ($el->nodeName === 'p') {
        // Under the heading before it.
        $level = max(2, min(6, $last + 1));
      }
      else {
        $own = (int) substr($el->nodeName, 1);
        $level = $first ? $own : min($own, $last + 1);
        $last = $level;
        $first = FALSE;
      }
      if (isset($out[$text]) && $out[$text] !== $level) {
        $twice[$text] = TRUE;
      }
      $out[$text] = $level;
    }
    return array_diff_key($out, $twice);
  }

}
