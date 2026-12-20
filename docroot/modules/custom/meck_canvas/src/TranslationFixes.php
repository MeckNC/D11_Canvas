<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

/**
 * Translations a person reviewed (0.28.0, Mike, Dec. 19, 2026).
 *
 * Translation review keeps each approved or corrected piece of text here,
 * by language and the English text it translates. AutoTranslate uses it
 * instead of AI the next time the page is translated, so a person's fix is
 * never replaced. When the English text changes, its old fix no longer
 * matches: the new text is translated by AI and shows as not reviewed.
 */
final class TranslationFixes {

  public const STORE = 'meck_canvas_translation_fixes';
  public const FLAGS = 'meck_canvas_translation_flags';

  /**
   * The key for a piece of English text in a language.
   */
  public static function key(string $langcode, string $english): string {
    return $langcode . ':' . sha1(self::normalize($english));
  }

  /**
   * Spacing does not make text different.
   */
  public static function normalize(string $text): string {
    return trim(preg_replace('/\s+/u', ' ', $text));
  }

  /**
   * The reviewed translation, or NULL.
   */
  public static function get(string $langcode, string $english): ?string {
    if (self::normalize($english) === '') {
      return NULL;
    }
    $fix = \Drupal::keyValue(self::STORE)->get(self::key($langcode, $english));
    return is_array($fix) && isset($fix['text']) ? (string) $fix['text'] : NULL;
  }

  /**
   * Saves a reviewed translation.
   */
  public static function set(string $langcode, string $english, string $translation): void {
    \Drupal::keyValue(self::STORE)->set(self::key($langcode, $english), [
      'text' => $translation,
      'english' => mb_substr(self::normalize(strip_tags($english)), 0, 200),
      'uid' => (int) \Drupal::currentUser()->id(),
      'time' => \Drupal::time()->getRequestTime(),
    ]);
  }

  /**
   * A text piece with every column reviewed, ready to insert; else NULL.
   *
   * @param array $piece
   *   An AI Translate text metadata item (_columns and their text).
   */
  public static function apply(array $piece, string $langcode): ?array {
    $translated = [];
    foreach ((array) ($piece['_columns'] ?? []) as $column) {
      $english = (string) ($piece[$column] ?? '');
      if (self::normalize($english) === '') {
        $translated[$column] = '';
        continue;
      }
      $fix = self::get($langcode, $english);
      if ($fix === NULL) {
        return NULL;
      }
      $translated[$column] = $fix;
    }
    if (!$translated) {
      return NULL;
    }
    $piece['translated'] = $translated;
    return $piece;
  }

  /**
   * The tags and link addresses of HTML, in order: a fix must keep them.
   */
  public static function skeleton(string $html): string {
    preg_match_all('~<(/?)([a-z][a-z0-9-]*)\b([^>]*)>~i', $html, $m, PREG_SET_ORDER);
    $out = '';
    foreach ($m as [, $close, $tag, $attributes]) {
      $href = preg_match('~\bhref\s*=\s*["\']([^"\']*)["\']~i', $attributes, $h) ? ' ' . trim($h[1]) : '';
      $out .= '<' . $close . strtolower($tag) . $href . '>';
    }
    return $out;
  }

}
