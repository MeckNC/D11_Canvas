<?php

/**
 * @file
 * Shared by meck-unused-css.php and meck-trim-css.php: reads and trims CSS.
 */

declare(strict_types=1);

const MECK_CSS_REMOVED = __DIR__ . '/../data/uswds-removed-classes.txt';

/**
 * Finds the style rules in CSS without comments: [start, end, selector].
 *
 * Rules inside "@media" and the like are included.
 */
function meck_css_rules(string $css): array {
  $rules = [];
  $walk = function (int $from, int $to) use (&$walk, &$rules, $css): void {
    while ($from < $to) {
      $open = strpos($css, '{', $from);
      if ($open === FALSE || $open >= $to) {
        return;
      }
      $head = substr($css, $from, $open - $from);
      if (($semi = strrpos($head, ';')) !== FALSE) {
        $from += $semi + 1;
        $head = substr($head, $semi + 1);
      }
      for ($depth = 1, $i = $open + 1; $depth && $i < $to; $i++) {
        $depth += $css[$i] === '{' ? 1 : ($css[$i] === '}' ? -1 : 0);
      }
      if (preg_match('/^\s*@(media|supports|layer|container)/', $head)) {
        $walk($open + 1, $i - 1);
      }
      elseif (!str_starts_with(ltrim($head), '@')) {
        $rules[] = [$from, $i, trim($head)];
      }
      $from = $i;
    }
  };
  $walk(0, strlen($css));
  return $rules;
}

/**
 * The class names in a selector, without the CSS escapes.
 */
function meck_css_classes(string $selector): array {
  preg_match_all('/\.((?:\\\\.|[A-Za-z0-9_-])+)/', $selector, $m);
  return array_map(static fn(string $c): string => preg_replace('/\\\\(.)/', '$1', $c), $m[1]);
}

/**
 * Takes the rules for some classes out: [CSS, number of rules removed].
 *
 * A rule goes only when every one of its selectors needs a removed class.
 */
function meck_css_trim(string $css, array $classes): array {
  $gone = array_flip($classes);
  $drop = [];
  foreach (meck_css_rules($css) as [$start, $end, $selector]) {
    $keep = FALSE;
    foreach (preg_split('/,(?![^(]*\))/', $selector) as $one) {
      // A class inside :not() is not one that the selector needs.
      $needs = meck_css_classes(preg_replace('/:not\([^)]*\)/', '', $one));
      $keep = $keep || !array_filter($needs, static fn(string $c): bool => isset($gone[$c]));
    }
    if (!$keep) {
      $drop[] = [$start, $end];
    }
  }
  foreach (array_reverse($drop) as [$start, $end]) {
    $css = substr_replace($css, '', $start, $end - $start);
  }
  // Screen-size blocks with nothing left in them.
  $css = preg_replace('/@(?:media|supports)[^{};]*\{\s*\}/', '', $css);
  return [$css, count($drop)];
}

/**
 * Takes out the spaces that CSS does not need. Quoted text and url() stay.
 */
function meck_css_minify(string $css): string {
  $parts = preg_split('/("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|url\([^)"\']*\))/s', $css, -1, PREG_SPLIT_DELIM_CAPTURE);
  foreach ($parts as $i => $part) {
    if ($i % 2 === 0) {
      $part = preg_replace('/\s+/', ' ', $part);
      $part = preg_replace('/ ?([{};,]) ?/', '$1', $part);
      $parts[$i] = str_replace(';}', '}', preg_replace('/([{;][a-z-]+): /', '$1:', $part));
    }
  }
  return trim(implode('', $parts)) . "\n";
}
