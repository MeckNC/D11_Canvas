<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

use Drupal\Component\Diff\Diff;

/**
 * What code does with scanned pages: turns them, cuts them, and compares two
 * readings of a page.
 */
final class Scans {

  /**
   * Longest side of the picture that AI gets.
   */
  private const MAX = 2200;

  /**
   * The start of an item: "(a)", "a.", "(iv)", "12)".
   */
  public const LABEL = '(?:\(\s?(?:[a-z]{1,5}|\d{1,2})\s?\)|(?:[a-z]{1,4}|\d{1,2})[.)])';

  /**
   * A page the right way up.
   *
   * @param int $turn
   *   Degrees clockwise.
   */
  public static function upright(string $jpeg, int $turn): string {
    $turn = (($turn % 360) + 360) % 360;
    $image = @imagecreatefromstring($jpeg);
    if (!$image) {
      return $jpeg;
    }
    if ($turn) {
      $image = imagerotate($image, 360 - $turn, 0) ?: $image;
    }
    $long = max(imagesx($image), imagesy($image));
    if (!$turn && $long <= self::MAX) {
      return $jpeg;
    }
    if ($long > self::MAX) {
      $image = imagescale($image, (int) round(imagesx($image) * self::MAX / $long), -1, IMG_BICUBIC) ?: $image;
    }
    return self::jpeg($image);
  }

  /**
   * The upper and lower part of a page, cut in the widest gap between lines
   * near the middle.
   *
   * @return string[]
   *   One picture when there is no gap.
   */
  public static function halves(string $jpeg): array {
    $image = @imagecreatefromstring($jpeg);
    if (!$image) {
      return [$jpeg];
    }
    [$w, $h] = [imagesx($image), imagesy($image)];
    $best = [0, 0];
    $from = NULL;
    for ($y = (int) ($h * 0.36); $y <= (int) ($h * 0.64); $y++) {
      $dark = 0;
      // Without the edges: punch holes and the shadow of the scanner.
      for ($x = (int) ($w * 0.11); $x < $w * 0.93; $x += 2) {
        $c = imagecolorsforindex($image, imagecolorat($image, $x, $y));
        $dark += ($c['red'] * 3 + $c['green'] * 6 + $c['blue']) / 10 < 150 ? 1 : 0;
      }
      if ($dark <= 1) {
        $from ??= $y;
        $best = $y - $from > $best[1] - $best[0] ? [$from, $y] : $best;
      }
      else {
        $from = NULL;
      }
    }
    if ($best[1] - $best[0] < 4) {
      return [$jpeg];
    }
    $cut = intdiv($best[0] + $best[1], 2);
    $top = imagecrop($image, ['x' => 0, 'y' => 0, 'width' => $w, 'height' => $cut]);
    $low = imagecrop($image, ['x' => 0, 'y' => $cut, 'width' => $w, 'height' => $h - $cut]);
    return $top && $low ? [self::jpeg($top), self::jpeg($low)] : [$jpeg];
  }

  private static function jpeg(\GdImage $image): string {
    ob_start();
    imagejpeg($image, NULL, 90);
    return (string) ob_get_clean();
  }

  /**
   * A reading without the page number, in clean blocks.
   */
  public static function tidy(string $text): string {
    $text = trim(str_replace(["\r\n", '[no text]'], ["\n", ''], $text));
    $text = (string) preg_replace('/\n+[-–\s]*(?:page\s+)?\d{1,3}[-–\s]*$/iu', '', $text);
    return trim((string) preg_replace(["/[ \t]+\n/", "/\n{3,}/"], ["\n", "\n\n"], $text));
  }

  /**
   * Puts a page or half after the one before it.
   */
  public static function join(string $a, string $b): string {
    if ($a === '' || $b === '') {
      return $a . $b;
    }
    return $a . (self::runs($a, $b) ? ' ' : "\n\n") . $b;
  }

  /**
   * Whether the text of one page runs on in the next one.
   */
  public static function runs(string $a, string $b): bool {
    $blocks = preg_split("/\n{2,}/", trim($a));
    $last = trim((string) end($blocks));
    return $last !== '' && !str_starts_with($last, '#') && !str_contains($last, ' | ')
      && !preg_match('/[.:;?!][)"”\']*$/u', $last)
      && !preg_match('/^(?:#|' . self::LABEL . '(?=\s|\p{Lu})|sec\.?\s|section\s+\S+[.:]|\[signature\])/iu', ltrim($b));
  }

  /**
   * The places where two readings of a page differ.
   *
   * Capitals, punctuation and spaces do not count, but a mark in a number does.
   *
   * @return array<int, array{at: int, length: int, one: string, two: string, near: string}>
   *   at and length are bytes in the first reading.
   */
  public static function differ(string $one, string $two): array {
    [$a, $b] = [self::words($one), self::words($two)];
    $diff = new Diff(array_column($a, 0), array_column($b, 0));
    $out = [];
    $i = $j = 0;
    foreach ($diff->getEdits() as $edit) {
      $x = $edit->orig ? count($edit->orig) : 0;
      $y = $edit->closing ? count($edit->closing) : 0;
      if ($edit->type !== 'copy' && implode('', array_column(array_slice($a, $i, $x), 0)) !== implode('', array_column(array_slice($b, $j, $y), 0))) {
        // With nothing in the first reading, the place is after a word.
        $at = $x ? $a[$i][1] : ($i ? $a[$i - 1][1] + strlen($a[$i - 1][2]) : 0);
        $length = $x ? $a[$i + $x - 1][1] + strlen($a[$i + $x - 1][2]) - $at : 0;
        $from = max(0, $i - 6);
        $out[] = [
          'at' => $at,
          'length' => $length,
          'one' => substr($one, $at, $length),
          'two' => implode(' ', array_column(array_slice($b, $j, $y), 2)),
          'near' => implode(' ', array_column(array_slice($a, $from, $i - $from), 2)),
        ];
      }
      $i += $x;
      $j += $y;
    }
    return $out;
  }

  /**
   * Puts the second reading in where it was right.
   *
   * @param int[] $right
   *   Keys in $spots.
   */
  public static function fix(string $text, array $spots, array $right): string {
    rsort($right);
    foreach ($right as $key) {
      $s = $spots[$key];
      $new = $s['length'] || $s['two'] === '' ? $s['two'] : ' ' . $s['two'];
      $text = substr_replace($text, $new, $s['at'], $s['length']);
    }
    return trim((string) preg_replace('/ {2,}/', ' ', $text));
  }

  /**
   * @return array<int, array{0: string, 1: int, 2: string}>
   *   The word to compare, where it is, and the word as written.
   */
  private static function words(string $text): array {
    preg_match_all('/\S+/u', $text, $m, PREG_OFFSET_CAPTURE);
    $out = [];
    foreach ($m[0] as [$word, $at]) {
      // Inside a number a mark counts: "A117.1" is not "A1171".
      $marks = preg_match('/\d/', $word) ? '/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$|[^\p{L}\p{N}.:\/-]+/u' : '/[^\p{L}\p{N}]+/u';
      $key = mb_strtolower((string) preg_replace($marks, '', $word));
      if ($key !== '') {
        $out[] = [$key, $at, $word];
      }
    }
    return $out;
  }

  /**
   * Nests paragraphs that start with a printed label, and keeps the labels.
   *
   * Laws cite their labels ("subsection (6)"), so they stay in the text and
   * are not made by the list.
   */
  public static function lists(\DOMElement $root): void {
    $dom = $root->ownerDocument;
    $stack = [];
    $close = static function () use (&$stack): void {
      // One item alone is a paragraph.
      if ($stack && $stack[0]['list']->childNodes->length === 1 && !$stack[0]['list']->getElementsByTagName('ul')->length) {
        $p = $stack[0]['list']->ownerDocument->createElement('p');
        while ($stack[0]['list']->firstChild->firstChild) {
          $p->appendChild($stack[0]['list']->firstChild->firstChild);
        }
        $stack[0]['list']->parentNode->replaceChild($p, $stack[0]['list']);
      }
      $stack = [];
    };
    foreach (iterator_to_array($root->childNodes) as $node) {
      if ($node instanceof \DOMText && trim($node->data) === '') {
        continue;
      }
      if ($node->nodeName !== 'p' || !preg_match('/^\s*(\(?)\s?([a-z]{1,5}|\d{1,2})\s?([.)])(?=\s|\p{Lu}|\()/u', $node->textContent, $m) || ($m[1] !== '' && $m[3] !== ')')) {
        $close();
        continue;
      }
      $sign = $m[1] . $m[3];
      $roman = preg_match('/^x{0,3}(?:ix|iv|v?i{0,3})$/', $m[2]) === 1 ? self::roman($m[2]) : 0;
      if (!ctype_digit($m[2]) && strlen($m[2]) > 1 && !$roman) {
        $close();
        continue;
      }
      // What the label can be: a letter, a Roman number or a number.
      $can = ctype_digit($m[2]) ? ['1' . $sign => (int) $m[2]] : array_filter([
        'i' . $sign => $roman,
        'a' . $sign => strlen($m[2]) === 1 ? ord($m[2]) - 96 : 0,
      ]);
      $level = $kind = NULL;
      // The next one in a list that is open.
      for ($i = count($stack) - 1; $i >= 0 && $level === NULL; $i--) {
        if (($can[$stack[$i]['kind']] ?? 0) === $stack[$i]['last'] + 1) {
          [$level, $kind] = [$i, $stack[$i]['kind']];
        }
      }
      if ($level === NULL) {
        // The first one of a new list, inside the last item.
        $kind = array_search(1, $can, TRUE);
        if ($kind === FALSE) {
          // A number was skipped or misread: the list of that kind, or none.
          for ($i = count($stack) - 1; $i >= 0 && $level === NULL; $i--) {
            if (isset($can[$stack[$i]['kind']])) {
              [$level, $kind] = [$i, $stack[$i]['kind']];
            }
          }
          $kind = $kind === FALSE ? array_key_first($can) : $kind;
        }
      }
      if ($level === NULL) {
        $list = $dom->createElement('ul');
        $list->setAttribute('class', 'meck-ord__list');
        $list->setAttribute('role', 'list');
        if ($stack) {
          end($stack)['list']->lastChild->appendChild($list);
          $node->parentNode->removeChild($node);
        }
        else {
          $node->parentNode->replaceChild($list, $node);
        }
        $stack[] = ['kind' => $kind, 'last' => 0, 'list' => $list];
        $level = count($stack) - 1;
      }
      else {
        $stack = array_slice($stack, 0, $level + 1);
        $node->parentNode->removeChild($node);
      }
      $stack[$level]['last'] = $can[$kind];
      $li = $stack[$level]['list']->appendChild($dom->createElement('li'));
      while ($node->firstChild) {
        $li->appendChild($node->firstChild);
      }
    }
    $close();
  }

  public static function roman(string $text): int {
    $values = ['i' => 1, 'v' => 5, 'x' => 10, 'l' => 50, 'c' => 100];
    $sum = 0;
    foreach (str_split($text) as $i => $c) {
      $sum += $values[$c] < ($values[$text[$i + 1] ?? ''] ?? 0) ? -$values[$c] : $values[$c];
    }
    return $sum;
  }

}
