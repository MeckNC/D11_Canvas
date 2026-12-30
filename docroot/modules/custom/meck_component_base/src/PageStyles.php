<?php

declare(strict_types=1);

namespace Drupal\meck_component_base;

/**
 * Puts the styles a page uses into the page itself (1.9.0).
 *
 * A browser shows nothing until every style sheet has arrived. This finds the
 * rules that the page can use, writes them into the page, and lets the full
 * style sheets load behind it. Only a rule that needs a class, id or element
 * that is neither in the page nor named in its scripts is left out, so the
 * page looks the same before and after the full style sheets arrive.
 *
 * No Drupal dependencies, so it can be unit tested.
 */
final class PageStyles {

  /**
   * Splits a style sheet into parts once, so that a page only has to choose.
   *
   * @param string $css
   *   The style sheet.
   * @param string $base
   *   Its folder in site addresses ("/sites/default/files/css"), for url().
   *
   * @return array
   *   A list of [kind, text, needs, children]. Kinds: "rule" (needs: one list
   *   of tokens for each selector), "group" (such as "@media"; children),
   *   "font" (needs: character ranges), "frames" (needs: the name) and "keep".
   */
  public static function parse(string $css, string $base = ''): array {
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
    if ($base !== '') {
      $css = (string) preg_replace_callback('~url\(\s*(["\']?)([^"\')]+)\1\s*\)~', static function (array $m) use ($base): string {
        return preg_match('~^([a-z][a-z0-9+.-]*:|/|#)~i', $m[2]) ? $m[0] : 'url(' . $m[1] . self::resolve($base, $m[2]) . $m[1] . ')';
      }, $css);
    }
    return self::parts($css);
  }

  /**
   * The styles one page needs.
   *
   * @param array $parts
   *   From parse().
   * @param array $tokens
   *   Token => anything: what the page has, from tokens().
   * @param array $chars
   *   Character code => anything: the characters on the page.
   */
  public static function choose(array $parts, array $tokens, array $chars): string {
    $out = self::pick($parts, $tokens);
    // Icons that the styles themselves print (content: "\f105").
    if (preg_match_all('/content:\s*["\']\\\\([0-9a-f]{2,6})/i', $out, $m)) {
      foreach ($m[1] as $code) {
        $chars[hexdec($code)] = TRUE;
      }
    }
    preg_match_all('/animation(?:-name)?\s*:\s*([^;}]+)/i', $out, $m);
    $names = array_flip(preg_split('/[\s,]+/', implode(' ', $m[1])) ?: []);
    $extra = '';
    foreach (self::flat($parts) as [$kind, $text, $needs]) {
      if ($kind === 'frames' && isset($names[$needs])) {
        $extra .= $text;
      }
      elseif ($kind === 'font' && self::inRanges($chars, $needs)) {
        $extra .= $text;
      }
    }
    return $extra . self::dropVariables($out, $tokens);
  }

  /**
   * Leaves out CSS variables that nothing on the page uses.
   */
  protected static function dropVariables(string $css, array $tokens): string {
    $pattern = '/(?<=[{;])\s*(--[\w-]+)\s*:((?:[^;{}"\'()]++|"[^"]*"|\'[^\']*\'|(\((?:[^()"\']++|"[^"]*"|\'[^\']*\'|(?3))*\)))*+);?/';
    $values = [];
    $rest = preg_replace_callback($pattern, static function (array $m) use (&$values): string {
      $values[$m[1]] = ($values[$m[1]] ?? '') . $m[2] . ' ';
      return '';
    }, $css);
    if (!is_string($rest)) {
      return $css;
    }
    $used = [];
    $queue = [$rest];
    foreach (array_keys($values) as $name) {
      if (isset($tokens[$name])) {
        $used[$name] = TRUE;
        $queue[] = $values[$name];
      }
    }
    while ($queue) {
      preg_match_all('/var\(\s*(--[\w-]+)/', (string) array_pop($queue), $m);
      foreach (array_unique($m[1]) as $name) {
        if (!isset($used[$name])) {
          $used[$name] = TRUE;
          $queue[] = $values[$name] ?? '';
        }
      }
    }
    $new = preg_replace_callback($pattern, static fn(array $m): string => isset($used[$m[1]]) ? $m[0] : '', $css);
    return is_string($new) ? $new : $css;
  }

  /**
   * The classes, ids and elements in a page: token => TRUE.
   */
  public static function tokens(string $html): array {
    $out = ['html' => TRUE, 'body' => TRUE];
    preg_match_all('~<([a-z][a-z0-9-]*)~i', $html, $m);
    foreach (array_unique($m[1]) as $tag) {
      $out[strtolower($tag)] = TRUE;
    }
    preg_match_all('~\sclass=(?:"([^"]*)"|\'([^\']*)\')~i', $html, $m);
    foreach (array_unique(array_merge($m[1], $m[2])) as $classes) {
      foreach (preg_split('/\s+/', html_entity_decode($classes, ENT_QUOTES)) as $class) {
        $out['.' . $class] = TRUE;
      }
    }
    preg_match_all('~\sid=(?:"([^"]*)"|\'([^\']*)\')~i', $html, $m);
    foreach (array_merge($m[1], $m[2]) as $id) {
      $out['#' . html_entity_decode($id, ENT_QUOTES)] = TRUE;
    }
    preg_match_all('/--[a-zA-Z][\w-]*/', $html, $m);
    $out += array_fill_keys($m[0], TRUE);
    return $out;
  }

  /**
   * Words in a script that may be a class, id or element it adds.
   */
  public static function scriptTokens(string $js): array {
    $out = [];
    preg_match_all('/[A-Za-z][A-Za-z0-9_-]*/', $js, $m);
    foreach (array_unique($m[0]) as $word) {
      $out['.' . $word] = $out['#' . $word] = $out[strtolower($word)] = TRUE;
    }
    preg_match_all('/--[a-zA-Z][\w-]*/', $js, $m);
    $out += array_fill_keys($m[0], TRUE);
    return $out;
  }

  /**
   * The characters in a page: code => TRUE.
   */
  public static function characters(string $html): array {
    $text = html_entity_decode(strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~is', '', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $out = [];
    foreach (array_unique(mb_str_split($text, 1, 'UTF-8')) as $char) {
      $out[mb_ord($char, 'UTF-8')] = TRUE;
    }
    return $out;
  }

  /**
   * Splits CSS without comments.
   */
  protected static function parts(string $css): array {
    $parts = [];
    $length = strlen($css);
    $at = 0;
    while ($at < $length) {
      $at += strspn($css, " \t\r\n;}", $at);
      if ($at >= $length) {
        break;
      }
      $open = self::find($css, '{;', $at);
      if ($open >= $length || $css[$open] === ';') {
        // "@charset" is not allowed inside a page; "@import" is kept.
        $text = substr($css, $at, $open - $at);
        if (!str_starts_with($text, '@charset')) {
          $parts[] = ['keep', $text . ';', NULL];
        }
        $at = $open + 1;
        continue;
      }
      $head = trim(substr($css, $at, $open - $at));
      $end = self::close($css, $open);
      $body = substr($css, $open + 1, $end - $open - 1);
      $text = $head . '{' . trim($body) . '}';
      if ($head[0] !== '@') {
        // A rule that hides something always stays: Tag Manager may add what
        // it hides (the old Recite Me button) before the full styles arrive.
        $hides = preg_match('/(?:display\s*:\s*none|visibility\s*:\s*hidden)/i', $body);
        $parts[] = ['rule', $text, $hides ? [[]] : self::selectorNeeds($head)];
      }
      elseif (preg_match('/^@(media|supports|layer|container)\b/i', $head)) {
        $parts[] = ['group', $head, NULL, self::parts($body)];
      }
      elseif (preg_match('/^@(?:-\w+-)?keyframes\s+["\']?([\w-]+)/i', $head, $m)) {
        $parts[] = ['frames', $text, $m[1]];
      }
      elseif (preg_match('/^@font-face/i', $head)) {
        // Text shows at once in a stand-in font when its own may come later
        // ("swap"). Loading it first would hold up the page and its photo.
        // Icons (private use characters) have no stand-in, so they come now.
        $ranges = self::ranges($body);
        $icons = $ranges && $ranges[0][0] >= 0xE000 && $ranges[0][0] <= 0xF8FF;
        if (!$icons && preg_match('/font-display\s*:\s*(swap|optional|fallback)/i', $body)) {
          $at = $end + 1;
          continue;
        }
        $parts[] = ['font', $text, $ranges];
      }
      else {
        $parts[] = ['keep', $text, NULL];
      }
      $at = $end + 1;
    }
    return $parts;
  }

  /**
   * The first of some characters from a place on, outside quotes and ().
   */
  protected static function find(string $css, string $marks, int $at): int {
    $length = strlen($css);
    while ($at < $length) {
      $at += strcspn($css, $marks . "\"'(\\", $at);
      if ($at >= $length) {
        return $length;
      }
      $char = $css[$at];
      if ($char === '\\') {
        $at += 2;
      }
      elseif ($char === '"' || $char === "'") {
        $at = self::quote($css, $at);
      }
      elseif ($char === '(') {
        $at = self::find($css, ')', $at + 1) + 1;
      }
      else {
        return $at;
      }
    }
    return $length;
  }

  /**
   * The place after a quoted text.
   */
  protected static function quote(string $css, int $at): int {
    $mark = $css[$at++];
    $length = strlen($css);
    while ($at < $length) {
      $at += strcspn($css, $mark . '\\', $at);
      if ($at < $length && $css[$at] === '\\') {
        $at += 2;
        continue;
      }
      break;
    }
    return $at + 1;
  }

  /**
   * The "}" that belongs to a "{".
   */
  protected static function close(string $css, int $open): int {
    $length = strlen($css);
    $at = $open + 1;
    for ($depth = 1; $at < $length; $at++) {
      $at = self::find($css, '{}', $at);
      if ($at >= $length) {
        break;
      }
      $depth += $css[$at] === '{' ? 1 : -1;
      if ($depth === 0) {
        return $at;
      }
    }
    return $length;
  }

  /**
   * For each selector in a list, the tokens it cannot match without.
   */
  protected static function selectorNeeds(string $head): array {
    $out = [];
    $from = 0;
    $length = strlen($head);
    while ($from < $length) {
      $to = self::find($head, ',', $from);
      $one = substr($head, $from, $to - $from);
      $from = $to + 1;
      // What is in :not(), :is(), [..] and the like is not needed for sure.
      do {
        $before = $one;
        $one = (string) preg_replace('/\([^()]*\)|\[[^\[\]]*\]/', '', $one);
      } while ($one !== $before);
      $one = (string) preg_replace('/::?[a-z-]+/i', '', (string) preg_replace('/\\\\:/', "\x01", $one));
      $needs = [];
      preg_match_all('/([.#]?)((?:\\\\.|\x01|[\w-]|[^\x00-\x7f])+)/', $one, $m, PREG_SET_ORDER);
      foreach ($m as [, $mark, $name]) {
        $name = (string) preg_replace('/\\\\(.)/', '$1', str_replace("\x01", ':', $name));
        // States that scripts switch on may be put together from parts.
        if ($mark !== '' && preg_match('/^(is|has|js|no-js|usa-js|usa-current)\b/', $name)) {
          continue;
        }
        $needs[] = $mark . ($mark === '' ? strtolower($name) : $name);
      }
      $out[] = array_values(array_unique($needs));
    }
    return $out;
  }

  /**
   * The character ranges of a font rule, or [] for every character.
   */
  protected static function ranges(string $body): array {
    if (!preg_match('/unicode-range\s*:\s*([^;]+)/i', $body, $m)) {
      return [];
    }
    $out = [];
    foreach (explode(',', $m[1]) as $range) {
      if (preg_match('/U\+([0-9a-f?]+)(?:-([0-9a-f]+))?/i', $range, $r)) {
        $out[] = [hexdec(str_replace('?', '0', $r[1])), hexdec($r[2] ?? str_replace('?', 'f', $r[1]))];
      }
    }
    return $out;
  }

  /**
   * Whether the page has a character in one of the ranges.
   */
  protected static function inRanges(array $chars, array $ranges): bool {
    if (!$ranges) {
      return TRUE;
    }
    foreach ($ranges as [$from, $to]) {
      foreach ($chars as $code => $true) {
        // A space or line break is in most pages and needs no font file.
        if ($code >= $from && $code <= $to && $code > 32 && $code !== 160) {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

  /**
   * The rules that the page can use, in order.
   */
  protected static function pick(array $parts, array $tokens): string {
    $out = '';
    foreach ($parts as $part) {
      if ($part[0] === 'rule') {
        foreach ($part[2] as $needs) {
          foreach ($needs as $token) {
            if (!isset($tokens[$token])) {
              continue 2;
            }
          }
          $out .= $part[1];
          break;
        }
      }
      elseif ($part[0] === 'group') {
        $inner = self::pick($part[3], $tokens);
        $out .= $inner === '' ? '' : $part[1] . '{' . $inner . '}';
      }
      elseif ($part[0] === 'keep') {
        $out .= $part[1];
      }
    }
    return $out;
  }

  /**
   * The parts with those inside "@media" and the like.
   */
  protected static function flat(array $parts): array {
    $out = [];
    foreach ($parts as $part) {
      $part[0] === 'group' ? array_push($out, ...self::flat($part[3])) : $out[] = $part;
    }
    return $out;
  }

  /**
   * An address in a style sheet as seen from the site's root.
   */
  protected static function resolve(string $base, string $url): string {
    $path = array_values(array_filter(explode('/', $base), 'strlen'));
    foreach (explode('/', $url) as $i => $step) {
      if ($step === '..') {
        array_pop($path);
      }
      elseif ($step !== '.') {
        $path[] = $step;
      }
    }
    return '/' . implode('/', $path);
  }

}
