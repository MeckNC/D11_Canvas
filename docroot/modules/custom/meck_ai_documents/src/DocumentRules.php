<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

/**
 * What keeps people who use a screen reader from using a PDF.
 *
 * It finds what code can find. A file with no problems here still needs a
 * person to say that it is accessible.
 */
final class DocumentRules {

  /**
   * Cannot be used with a screen reader.
   */
  public const BLOCKED = 'blocked';

  /**
   * Can be read, but with real trouble.
   */
  public const TROUBLE = 'trouble';
  public const OK = 'ok';

  /**
   * The grades, best first, as at school (Mike, Dec. 27, 2026).
   */
  public const GRADES = ['A', 'B', 'C', 'D', 'F'];

  /**
   * The problems and the state of a file.
   *
   * @param array $f
   *   Pdf::facts().
   *
   * @return array{state: string, problems: string[], grade: string}
   */
  public static function check(array $f, string $filename = ''): array {
    $blocked = $trouble = [];
    // Things that some people cannot get at all.
    $missing = 0;
    $scans = count($f['pages_no_text']);
    if ($f['letters'] + $f['unknown'] === 0 && !$scans) {
      $blocked[] = 'No text could be found in it, so a screen reader may have nothing to read.';
    }
    elseif ($scans === $f['pages']) {
      $blocked[] = 'It is a scan. Every page is a picture, so a screen reader finds no words.';
    }
    elseif ($scans) {
      $blocked[] = ($scans === 1 ? 'Page ' : 'Pages ') . self::pages($f['pages_no_text']) . ($scans === 1 ? ' is a picture' : ' are pictures') . ' with no text to read.';
    }
    if ($f['unknown'] > 20 && $f['unknown'] > 0.05 * ($f['letters'] + $f['unknown'])) {
      $blocked[] = 'Some of its letters are stored as codes with no meaning, so a screen reader reads nonsense or skips them.';
    }
    if ($scans < $f['pages'] && !$f['tagged']) {
      $blocked[] = 'It has no tags, so a screen reader cannot tell headings, lists and tables from other text or follow the right order.';
    }
    if ($f['tagged']) {
      if ($f['figures_no_alt']) {
        $missing++;
        $trouble[] = $f['figures_no_alt'] === 1 ? 'One picture has no description (alt text).' : $f['figures_no_alt'] . ' pictures have no description (alt text).';
      }
      if ($f['tables_no_header']) {
        $missing++;
        $trouble[] = $f['tables_no_header'] === 1 ? 'One table has no header cells.' : $f['tables_no_header'] . ' tables have no header cells.';
      }
      if (!$f['headings'] && $f['pages'] > 2) {
        $trouble[] = 'It has no headings to move around by.';
      }
    }
    if ($f['fields_no_label']) {
      $missing++;
      $trouble[] = $f['fields_no_label'] === 1 ? 'One form field has no label.' : $f['fields_no_label'] . ' form fields have no label.';
    }
    if ($f['lang'] === '') {
      $trouble[] = 'It does not say what language it is in.';
    }
    if ($f['title'] === '' || !preg_match('/\p{L}/u', $f['title']) || preg_match('/^\S*[_\d]\S*$/u', $f['title']) || preg_match('/^(?:untitled|microsoft (?:word|powerpoint|excel)\b.*|.*\.(?:pdf|docx?|pptx?|xlsx?|indd))$/i', $f['title'])) {
      $trouble[] = 'It has no real title.';
    }
    elseif (!$f['shows_title']) {
      $trouble[] = 'It shows its file name instead of its title.';
    }
    if ($f['pages'] > 20 && !$f['bookmarks']) {
      $trouble[] = 'It is ' . $f['pages'] . ' pages long and has no bookmarks.';
    }
    return ['state' => $blocked ? self::BLOCKED : ($trouble ? self::TROUBLE : self::OK), 'problems' => [...$blocked, ...$trouble], 'grade' => match (TRUE) {
      $blocked !== [] => 'F',
      $missing > 0 => 'D',
      count($trouble) > 1 => 'C',
      $trouble !== [] => 'B',
      default => 'A',
    }];
  }

  private static function pages(array $pages): string {
    $more = count($pages) - 8;
    $pages = array_slice($pages, 0, 8);
    if ($more > 0) {
      return implode(', ', $pages) . " and $more more";
    }
    $last = array_pop($pages);
    return $pages ? implode(', ', $pages) . " and $last" : (string) $last;
  }

}
