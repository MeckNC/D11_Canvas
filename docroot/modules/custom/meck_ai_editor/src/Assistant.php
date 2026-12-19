<?php

declare(strict_types=1);

namespace Drupal\meck_ai_editor;

use Drupal\meck_ai_core\Model;

/**
 * A01 and A07 bounded tasks: preset prompts, structured output, checks.
 *
 * Prompts are versioned here (v3.1: prompts are reviewed code, not editor
 * chat). Output is checked before it is shown: a suggestion that drops or
 * changes a number, date, phone, email or link is removed, and lengths are
 * counted by code, not by the model.
 */
final class Assistant {

  public const PROMPT_VERSION = 'meck_ai_editor 0.1.0';

  private const STYLE = <<<'TXT'
You help Mecklenburg County (North Carolina) government web writers. Follow AP style with these County habits: write "Mecklenburg County" in full on first use; use plain words; use "you" for residents; short sentences (about 20 words or fewer); active voice; spell out an acronym the first time; no exclamation marks; no marketing language.
Never invent facts, numbers, dates, eligibility rules, quotes or services. Never change a number, date, time, dollar amount, phone number, email address, street address or web address. If something is unclear or unsupported, say so instead of guessing.
TXT;

  public function __construct(
    private readonly Model $model,
  ) {}

  /**
   * A07: title, summary and meta description proposals.
   *
   * @return array{titles: array, summary: array, description: array, notes: string[]}
   */
  public function metadata(string $title, string $summary, string $body, array $context = []): array {
    $user = "Current title: $title\nCurrent summary: $summary\nPage text:\n" . mb_substr(self::plain($body), 0, 6000);
    $data = $this->model->json('A07', self::STYLE . "\nTask: suggest search-friendly but accurate page metadata. Return {\"titles\": [3 page titles, each 70 characters or fewer], \"summary\": one summary of 300 characters or fewer, \"description\": one meta description of 155 characters or fewer that says what a resident can do or learn on the page, \"notes\": [problems you noticed, such as claims the text does not support]}. Use only facts in the page text.", $user, $context);
    $sourceText = $title . ' ' . $summary . ' ' . self::plain($body);
    $check = static function (string $text, int $max) use ($sourceText): array {
      $text = trim(preg_replace('/\s+/', ' ', $text));
      $flags = [];
      if (mb_strlen($text) > $max) {
        $flags[] = sprintf('%d characters, over %d', mb_strlen($text), $max);
      }
      foreach (self::protectedValues($text) as $value) {
        if (!str_contains($sourceText, $value)) {
          $flags[] = "\"$value\" is not in the page";
        }
      }
      return ['text' => $text, 'length' => mb_strlen($text), 'max' => $max, 'flags' => $flags];
    };
    return [
      'titles' => array_map(static fn($t) => $check((string) $t, 70), array_slice(array_filter((array) ($data['titles'] ?? []), 'is_string'), 0, 3)),
      'summary' => $check((string) ($data['summary'] ?? ''), 300),
      'description' => $check((string) ($data['description'] ?? ''), 155),
      'notes' => array_values(array_filter(array_map('strval', (array) ($data['notes'] ?? [])))),
    ];
  }

  /**
   * A01: plain-language suggestions, sentence by sentence.
   *
   * @return array{suggestions: array<int, array{original: string, proposed: string, reason: string}>, dropped: int, notes: string[]}
   */
  public function plainLanguage(string $html, array $context = []): array {
    $text = self::plain($html);
    $data = $this->model->json('A01', self::STYLE . "\nTask: review the text for plain language, AP style, grammar and spelling. Return {\"suggestions\": [{\"original\": an exact sentence or phrase copied from the text, \"proposed\": the rewrite, \"reason\": a few words}], \"notes\": [claims that look unsupported or unclear]}. At most 12 suggestions. Copy \"original\" exactly, character for character.", mb_substr($text, 0, 8000), $context);
    $out = ['suggestions' => [], 'dropped' => 0, 'notes' => array_values(array_filter(array_map('strval', (array) ($data['notes'] ?? []))))];
    foreach ((array) ($data['suggestions'] ?? []) as $s) {
      $original = trim((string) ($s['original'] ?? ''));
      $proposed = trim((string) ($s['proposed'] ?? ''));
      // The original must really be in the text, and every protected value
      // in it must survive unchanged.
      if ($original === '' || $proposed === '' || $original === $proposed || !str_contains($text, $original)) {
        $out['dropped']++;
        continue;
      }
      $lost = array_diff(self::protectedValues($original), self::protectedValues($proposed));
      $added = array_diff(self::protectedValues($proposed), self::protectedValues($original));
      if ($lost || $added) {
        $out['dropped']++;
        continue;
      }
      $out['suggestions'][] = ['original' => $original, 'proposed' => $proposed, 'reason' => trim((string) ($s['reason'] ?? ''))];
    }
    return $out;
  }

  /**
   * Values that must not change: numbers, dates, times, money, phones,
   * emails and web addresses.
   *
   * @return string[]
   */
  public static function protectedValues(string $text): array {
    preg_match_all('~https?://\S+|www\.\S+|[\w.+-]+@[\w-]+\.[\w.]+|\(?\d{3}\)?[\s.-]\d{3}[\s.-]\d{4}|\b\d{1,2}:\d{2}\b|\$?\d[\d,]*(?:\.\d+)?%?~u', $text, $m);
    $values = array_map(static fn($v) => rtrim($v, '.,;:)'), $m[0]);
    return array_values(array_unique(array_filter($values, static fn($v) => $v !== '')));
  }

  /**
   * Plain text from HTML (paragraph breaks kept).
   */
  public static function plain(string $html): string {
    $html = preg_replace('~<(br|/p|/li|/h\d|/tr)\b[^>]*>~i', "$0\n", $html);
    $text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5);
    return trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\n\s*\n+/", "\n\n", $text)));
  }

}
