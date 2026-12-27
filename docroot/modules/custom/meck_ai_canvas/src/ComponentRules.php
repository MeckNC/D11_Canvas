<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas;

/**
 * The County rules for components written in Canvas (A04).
 *
 * Code checks these, so they hold whatever an AI or a person writes: Canvas
 * AI gets the problems back and has to fix them, and a component that breaks
 * a rule cannot be published. It reads source code, so it catches the common
 * cases; a person still reviews the component.
 */
final class ComponentRules {

  /**
   * CSS color names people write; white, black and the keywords are fine.
   */
  private const NAMED = 'red|blue|green|yellow|orange|purple|pink|brown|gr[ae]y|navy|teal|cyan|magenta|gold|silver|maroon|olive|lime|aqua|indigo|violet|crimson|coral|salmon|tomato|turquoise|(?:light|dark|medium|deep|dim|slate|royal|steel|sky|midnight|cornflower|dodger|forest|sea)(?:red|blue|green|gr[ae]y|orange|yellow|purple|pink|cyan|magenta|violet|salmon|coral|turquoise)';

  /**
   * Tailwind's own palette (bg-blue-500 and the like).
   */
  private const TAILWIND = '/(?<![\w-])(?:bg|text|border(?:-[trblxyse])?|ring|ring-offset|outline|fill|stroke|from|via|to|divide|decoration|accent|caret|shadow|placeholder)-(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|mauve|olive|mist|taupe)-\d{2,3}\b/';

  /**
   * What breaks a County rule, in plain words (empty when nothing does).
   *
   * @param string $js
   *   The component's source.
   * @param string $css
   *   Its CSS source.
   * @param array $props
   *   Its prop definitions.
   *
   * @return string[]
   */
  public static function problems(string $js, string $css, array $props = []): array {
    $js = self::withoutComments($js);
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
    return array_values(array_unique(array_merge(
      self::colors($js, $css, $props),
      self::centered($js, $css),
      self::buttons($js),
      self::accessibility($js, $css),
    )));
  }

  private static function withoutComments(string $js): string {
    $js = (string) preg_replace('~/\*.*?\*/~s', '', $js);
    // Not the // of an address.
    return (string) preg_replace('~(?<![:"\'`\w])//[^\n]*~', '', $js);
  }

  private static function colors(string $js, string $css, array $props): array {
    $found = [];
    // An anchor or an SVG id (href="#fade", url(#fade)) is not a color.
    $code = (string) preg_replace('/(?:href\s*=\s*\{?\s*["\'`]|url\(\s*["\']?)#[\w-]+/i', '', "$js\n$css");
    foreach (['/#(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})\b/i', '/\b(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch)\(\s*[\d.][^)]*\)/i', self::TAILWIND] as $pattern) {
      if (preg_match_all($pattern, $code, $m)) {
        array_push($found, ...$m[0]);
      }
    }
    if (preg_match_all('/(?:color|background|border|fill|stroke|outline)[\w-]*["\']?\s*[:=]\s*\{?\s*["\'`]?[^;"\'`,}\n]*?\b(' . self::NAMED . ')\b(?!-|\()/i', (string) preg_replace('/var\([^)]*\)/', '', $code), $m)) {
      array_push($found, ...$m[1]);
    }
    $out = [];
    if ($found) {
      $out[] = 'Use a County color, not ' . implode(', ', array_slice(array_unique($found), 0, 5)) . '. Write it as a palette variable, for example var(--meck-county-2027-county-blue).';
    }
    foreach ($props as $name => $prop) {
      if (is_array($prop) && ($prop['x-canvas-color-picker'] ?? '') === 'kit-and-free') {
        $out[] = 'The color choice "' . ($prop['title'] ?? $name) . '" must offer County colors only: set x-canvas-color-picker to kit-only.';
      }
    }
    return $out;
  }

  /**
   * Body text is never centered; headings, buttons and icons may be.
   */
  private static function centered(string $js, string $css): array {
    $bad = FALSE;
    if (preg_match_all('/(?<![\w-])text-center\b|textAlign\s*:\s*["\']center["\']/', $js, $m, PREG_OFFSET_CAPTURE)) {
      foreach ($m[0] as [, $at]) {
        $before = substr($js, 0, $at);
        $open = strrpos($before, '<');
        $tag = $open !== FALSE && preg_match('/^<([\w.]+)/', substr($before, $open), $t) && !str_contains(substr($before, $open), '=>') ? strtolower($t[1]) : '';
        $bad = $bad || !preg_match('/^(?:h[1-6]|button|a|svg|th)$/', $tag);
      }
    }
    if (preg_match_all('/([^{}]*)\{[^{}]*text-align\s*:\s*center/i', $css, $m)) {
      foreach ($m[1] as $selector) {
        $bad = $bad || !preg_match('/(?:\bh[1-6]\b|button|btn|icon|heading|title|\bth\b)[^\s>+~]*\s*$/i', $selector);
      }
    }
    return $bad ? ['Do not center body text. Remove text-center (or text-align: center) from paragraphs, lists and the boxes that hold them.'] : [];
  }

  private static function buttons(string $js): array {
    foreach (self::tags($js, 'button') as $tag) {
      // Accordions, tabs and icon buttons have their own look.
      if (!str_contains($tag, 'meck-button') && !preg_match('/aria-(?:expanded|label|labelledby|pressed|selected|controls)|role\s*=/', $tag)) {
        return ['Buttons use the Meck Buttons classes, for example className="meck-button meck-button--solid meck-button--blue".'];
      }
    }
    foreach (self::tags($js, 'a') as $tag) {
      if (!str_contains($tag, 'meck-button') && preg_match('/(?<![\w-])bg-/', $tag) && preg_match('/(?<![\w-])(?:rounded|px-)/', $tag)) {
        return ['A link that looks like a button uses the Meck Buttons classes, for example className="meck-button meck-button--solid meck-button--blue".'];
      }
    }
    return [];
  }

  private static function accessibility(string $js, string $css): array {
    $out = [];
    foreach (['img', 'Image'] as $name) {
      foreach (self::tags($js, $name) as $tag) {
        if (!preg_match('/\balt\s*=|\{\s*\.\.\./', $tag)) {
          $out[] = 'Every image needs alt text (alt="" only when it is decoration).';
        }
      }
    }
    foreach (self::tags($js, 'iframe') as $tag) {
      if (!preg_match('/\btitle\s*=/', $tag)) {
        $out[] = 'Every frame needs a title.';
      }
    }
    foreach (['div', 'span', 'li', 'p', 'section', 'article'] as $name) {
      foreach (self::tags($js, $name) as $tag) {
        if (preg_match('/\bonClick\s*=/', $tag)) {
          $out[] = 'Only a button or a link may be clicked. Use one instead of onClick on <' . $name . '>.';
        }
      }
    }
    foreach (self::tags($js, 'a') as $tag) {
      if (!preg_match('/\bhref\s*=|\{\s*\.\.\./', $tag)) {
        $out[] = 'Every link needs an address (href). Use a button for an action.';
      }
    }
    if (self::tags($js, 'h1')) {
      $out[] = 'The page title is the only H1. Start at H2 in a component.';
    }
    if (preg_match('/tabIndex\s*=\s*\{?\s*["\']?[1-9]/', $js)) {
      $out[] = 'Do not set a tabIndex above 0. It breaks the keyboard order.';
    }
    if (preg_match('/(?<![\w-])outline-(?:none|hidden)\b/', $js) && !preg_match('/focus(?:-visible|-within)?:(?!outline-(?:none|hidden))[\w-]+/', $js) || preg_match('/outline\s*:\s*(?:none|0)\b/', $css) && !preg_match('/:focus/', $css)) {
      $out[] = 'Keep the keyboard focus outline, or replace it with one that is as easy to see.';
    }
    if (str_contains($js, 'dangerouslySetInnerHTML')) {
      $out[] = 'Show formatted text with FormattedText, not dangerouslySetInnerHTML.';
    }
    return $out;
  }

  /**
   * The opening tags of an element, with the > of an arrow function allowed.
   *
   * @return string[]
   */
  private static function tags(string $js, string $name): array {
    $out = [];
    $at = 0;
    while (preg_match('/<' . $name . '(?=[\s\/>])/', $js, $m, PREG_OFFSET_CAPTURE, $at)) {
      $start = $m[0][1];
      $depth = 0;
      for ($i = $start, $n = strlen($js); $i < $n; $i++) {
        $c = $js[$i];
        $depth += $c === '{' ? 1 : ($c === '}' ? -1 : 0);
        if ($c === '>' && $depth <= 0) {
          break;
        }
      }
      $out[] = substr($js, $start, $i - $start + 1);
      $at = $i;
    }
    return $out;
  }

}
