<?php

declare(strict_types=1);

namespace Drupal\meck_ai_editor;

use Drupal\Component\Utility\Xss;
use Drupal\meck_ai_core\Model;
use Drupal\meck_ai_core\Style;

/**
 * A01 and A07 bounded tasks: preset prompts, structured output, checks.
 *
 * Prompts are versioned here (v3.1: prompts are reviewed code, not editor
 * chat). Output is checked before it is shown: a suggestion that drops or
 * changes a number, date, phone, email or link is removed, and lengths are
 * counted by code, not by the model.
 */
final class Assistant {

  public const PROMPT_VERSION = 'meck_ai_editor 0.7.0';

  /**
   * AI text actions in the editor (0.6.0): action => task.
   */
  public const REWRITES = [
    'simplify' => 'Rewrite the text in plain language at about a 6th to 8th grade reading level. Keep the same meaning and every fact.',
    'shorten' => 'Make the text about half as long. Keep what a resident most needs: who, what to do, deadlines, costs and where to get help.',
    'ap' => 'Fix AP style, grammar and spelling only. Change as little as possible and keep the wording otherwise as it is.',
    'list' => 'Turn the text into a bulleted list (<ul><li>) of short items, each one idea, with a short lead-in sentence in a <p> if the text needs one.',
  ];

  /**
   * Tags a rewrite may use.
   */
  private const REWRITE_TAGS = ['p', 'ul', 'ol', 'li', 'strong', 'em', 'a', 'br'];

  private const STYLE = Style::AP . "\n" . Style::RECORD . "\n" . <<<'TXT'
You help Mecklenburg County government web writers. Use plain words; use "you" for residents; short sentences (about 20 words or fewer); active voice; no marketing language.
Never invent facts, numbers, dates, eligibility rules, quotes or services. Never change a number, date, time, dollar amount, phone number, email address, street address or web address. Keep a note in square brackets, such as [Add phone number], exactly as written. If something is unclear or unsupported, say so instead of guessing.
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
    $data = $this->model->json('A01', self::STYLE . "\nTask: review the text for plain language, AP style, grammar and spelling. Return {\"suggestions\": [{\"original\": an exact sentence or phrase copied from the text, \"proposed\": the new words themselves, ready to replace the original (never an instruction to the editor), \"reason\": a few words}], \"notes\": [claims that look unsupported or unclear]}. At most 12 suggestions. Copy \"original\" exactly, character for character. Do not suggest changes to placeholder text such as \"Test text\"; name it in the notes.", mb_substr($text, 0, 8000), $context);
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
      // "Replace the placeholder text with real content" is advice, not a
      // rewrite, and one click would put it on the page.
      if (preg_match('/^(replace|remove|delete|insert|rewrite|reword|rephrase|clarify|provide|consider|add|fix|correct)\b/i', $proposed, $m) && stripos($original, $m[1]) === FALSE) {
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
   * A01: a plain-language summary of official text, as 3 to 6 bullets.
   *
   * For the Plain Language Summary component. Every number, date, time,
   * amount, phone, email and link in a bullet must appear in the source;
   * a bullet that brings in one that does not is dropped. Those values are
   * bolded, as the component's guidance asks. The editor reviews and edits
   * the draft; nothing is published by this.
   *
   * @return array{html: string, bullets: string[], dropped: int, notes: string[]}
   */
  public function summary(string $html, array $context = []): array {
    $source = self::plain($html);
    $data = $this->model->json('A01', self::STYLE . "\nTask: write a plain-language summary of this official text for residents, at about a 6th to 8th grade reading level. Return {\"bullets\": [3 to 6 short bullet points, each under 20 words, covering what a resident most needs to know: who it affects, what they must or may do, deadlines, costs and where to get help], \"notes\": [anything important you left out, or wording that is unclear or could be read more than one way]}. Use only facts in the text. Do not give legal advice. Keep every number, date, time and amount exactly as written.", mb_substr($source, 0, 12000), $context);
    $flat = preg_replace('/\s+/u', ' ', $source);
    $out = ['html' => '', 'bullets' => [], 'dropped' => 0, 'notes' => array_values(array_filter(array_map('strval', (array) ($data['notes'] ?? []))))];
    foreach ((array) ($data['bullets'] ?? []) as $bullet) {
      $bullet = trim(preg_replace('/\s+/u', ' ', ltrim(trim((string) $bullet), "-*\u{2022} ")));
      if ($bullet === '') {
        continue;
      }
      $values = self::protectedValues($bullet);
      foreach ($values as $value) {
        if (!str_contains($flat, $value)) {
          $out['dropped']++;
          continue 2;
        }
      }
      $out['bullets'][] = $bullet;
      if (count($out['bullets']) === 6) {
        break;
      }
    }
    if ($out['bullets']) {
      $items = array_map(static fn(string $b): string => '<li>' . self::boldKeyValues($b) . '</li>', $out['bullets']);
      $out['html'] = "<ul>\n" . implode("\n", $items) . "\n</ul>";
    }
    return $out;
  }

  /**
   * A01: up to 3 rewrites of one short field (a card title, tag or text).
   *
   * For the Suggest buttons in Canvas's settings panel. A rewrite that drops
   * or adds a number, date, phone, email or link is removed, and one longer
   * than $max characters is flagged.
   *
   * @return array{options: array<int, array{text: string, length: int, flags: string[]}>, dropped: int, notes: string[]}
   */
  public function fieldText(string $text, string $label, string $page = '', int $max = 0, array $context = []): array {
    $text = trim(self::plain($text));
    $limit = $max > 0 ? " Each option must be $max characters or fewer." : '';
    $user = "Field: $label\nCurrent text: $text" . ($page !== '' ? "\nThe page it is on: " . mb_substr(self::plain($page), 0, 1500) : '');
    $data = $this->model->json('A01', self::STYLE . "\nTask: suggest up to 3 better versions of this one field for a County web page: plain language, AP style, correct grammar and spelling, the same meaning and roughly the same length.$limit Return {\"options\": [strings], \"notes\": [problems you noticed]}. If the text is already good, return fewer options or none.", $user, $context);
    $out = ['options' => [], 'dropped' => 0, 'notes' => array_values(array_filter(array_map('strval', (array) ($data['notes'] ?? []))))];
    $kept = self::protectedValues($text);
    foreach ((array) ($data['options'] ?? []) as $option) {
      $option = trim(preg_replace('/\s+/u', ' ', (string) $option));
      if ($option === '' || $option === $text) {
        continue;
      }
      $values = self::protectedValues($option);
      if (array_diff($kept, $values) || array_diff($values, $kept)) {
        $out['dropped']++;
        continue;
      }
      $flags = ($max > 0 && mb_strlen($option) > $max) ? [sprintf('%d characters, over %d', mb_strlen($option), $max)] : [];
      $out['options'][] = ['text' => $option, 'length' => mb_strlen($option), 'flags' => $flags];
      if (count($out['options']) === 3) {
        break;
      }
    }
    return $out;
  }

  /**
   * A01: one rewrite of the text an editor selected (0.6.0).
   *
   * For the AI menu in the editor toolbar. The reply is checked: a rewrite
   * that drops, changes or adds a number, date, phone, email or web address,
   * or adds a link the text did not have, is refused with a reason. Only
   * simple tags are kept (REWRITE_TAGS). Nothing is saved: the editor
   * chooses Replace.
   *
   * @return array{html: string, notes: string[], error: string}
   */
  public function rewrite(string $html, string $action, string $page = '', array $context = []): array {
    if (!isset(self::REWRITES[$action])) {
      return ['html' => '', 'notes' => [], 'error' => 'Unknown action.'];
    }
    $source = trim($html);
    $user = "Text (HTML):\n" . mb_substr($source, 0, 6000) . ($page !== '' ? "\n\nThe page it is on, for context only:\n" . mb_substr(self::plain($page), 0, 1500) : '');
    $data = $this->model->json('A01', self::STYLE . "\nTask: " . self::REWRITES[$action] . " Return {\"html\": the rewritten text as simple HTML using only p, ul, ol, li, strong, em, a and br, keeping every link and its address, \"notes\": [anything you could not do, or claims that look unclear]}. Rewrite only the text given; do not add new information.", $user, $context);
    return self::checkRewrite($source, (string) ($data['html'] ?? ''), array_values(array_filter(array_map('strval', (array) ($data['notes'] ?? [])))));
  }

  /**
   * Checks a rewrite against its source (see rewrite()).
   *
   * @return array{html: string, notes: string[], error: string}
   */
  public static function checkRewrite(string $source, string $proposed, array $notes = []): array {
    $proposed = trim(Xss::filter($proposed, self::REWRITE_TAGS));
    $out = ['html' => '', 'notes' => $notes, 'error' => ''];
    if (trim(self::plain($proposed)) === '') {
      $out['error'] = 'The AI returned no text. Try again.';
      return $out;
    }
    // A selection inside a paragraph has no <p> of its own. The AI adds one,
    // which would split the paragraph.
    if (!preg_match('~<(?:p|ul|ol)\b~i', $source) && preg_match('~^<p\b[^>]*>((?:(?!</?p\b).)*)</p>$~is', $proposed, $m)) {
      $proposed = trim($m[1]);
    }
    // The same words in the same shape: nothing to choose.
    $same = static fn(string $html): string => trim((string) preg_replace(['~<(/?\w+)[^>]*>~', '~[\s\x{00A0}]+~u', '~\s*(</?(?:p|ul|ol|li|br)>)\s*~'], ['<$1>', ' ', '$1'], html_entity_decode($html, ENT_QUOTES | ENT_HTML5)));
    if ($same($proposed) === $same(Xss::filter($source, self::REWRITE_TAGS))) {
      $out['error'] = 'No better wording to suggest. It already reads well.';
      return $out;
    }
    $before = self::protectedValues(self::plain($source) . ' ' . implode(' ', self::hrefs($source)));
    $after = self::protectedValues(self::plain($proposed) . ' ' . implode(' ', self::hrefs($proposed)));
    $lost = array_diff($before, $after);
    $added = array_diff($after, $before);
    if ($lost || $added) {
      $out['error'] = 'The suggestion changed ' . implode(', ', array_slice(array_merge($lost, $added), 0, 3)) . ', so it was not used. Try again or edit by hand.';
      return $out;
    }
    if (array_diff(self::hrefs($proposed), self::hrefs($source))) {
      $out['error'] = 'The suggestion added a link that was not in your text, so it was not used.';
      return $out;
    }
    if (array_diff(self::hrefs($source), self::hrefs($proposed))) {
      $out['error'] = 'The suggestion left out a link, so it was not used. Try again or edit by hand.';
      return $out;
    }
    // Links keep what the editor stored with them (such as the page's ID).
    preg_match_all('~<a\b[^>]*>~i', Xss::filter($source, self::REWRITE_TAGS), $tags);
    $own = [];
    foreach ($tags[0] as $tag) {
      $own[self::hrefs($tag)[0] ?? ''] ??= $tag;
    }
    $proposed = (string) preg_replace_callback('~<a\b[^>]*>~i', static fn(array $m): string => $own[self::hrefs($m[0])[0] ?? ''] ?? $m[0], $proposed);
    $out['html'] = $proposed;
    return $out;
  }

  /**
   * The link addresses in HTML.
   *
   * @return string[]
   */
  public static function hrefs(string $html): array {
    preg_match_all('~<a\b[^>]*\bhref\s*=\s*["\']([^"\']*)["\']~i', $html, $m);
    return array_values(array_unique(array_map('trim', $m[1])));
  }

  /**
   * Escapes text and bolds dates, times, amounts and percentages.
   */
  public static function boldKeyValues(string $text): string {
    $months = 'Jan(?:uary|\.)?|Feb(?:ruary|\.)?|March|April|May|June|July|Aug(?:ust|\.)?|Sept(?:ember|\.)?|Oct(?:ober|\.)?|Nov(?:ember|\.)?|Dec(?:ember|\.)?';
    $pattern = '~(?:(?:' . $months . ')\s+\d{1,2}(?:,\s*\d{4})?)|\$\d[\d,]*(?:\.\d+)?(?:\s(?:million|billion))?|\b\d{1,2}(?::\d{2})?\s?(?:a\.m\.|p\.m\.)|\b\d+(?:\.\d+)?%~u';
    $parts = preg_split($pattern, $text, -1, PREG_SPLIT_OFFSET_CAPTURE);
    preg_match_all($pattern, $text, $m);
    $html = '';
    foreach ($parts as $i => [$chunk]) {
      $html .= htmlspecialchars($chunk, ENT_QUOTES | ENT_HTML5);
      if (isset($m[0][$i])) {
        $html .= '<strong>' . htmlspecialchars($m[0][$i], ENT_QUOTES | ENT_HTML5) . '</strong>';
      }
    }
    return $html;
  }

  /**
   * Values that must not change: numbers, dates, times, money, phones,
   * emails, web addresses and "[Add …]" notes for missing facts.
   *
   * @return string[]
   */
  public static function protectedValues(string $text): array {
    preg_match_all('~\[Add [^\[\]]{2,400}\]|https?://\S+|www\.\S+|[\w.+-]+@[\w-]+\.[\w.]+|\(?\d{3}\)?[\s.-]\d{3}[\s.-]\d{4}|\b\d{1,2}:\d{2}\b|\$?\d[\d,]*(?:\.\d+)?%?~u', $text, $m);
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
