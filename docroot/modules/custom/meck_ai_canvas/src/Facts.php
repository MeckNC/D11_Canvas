<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas;

/**
 * Keeps invented facts out of a draft (A03).
 *
 * Every phone number, email, web address, date, time, amount, percentage,
 * number and time frame in the AI's words must be in what the editor gave.
 * One that is not is replaced by a placeholder for the editor to fill in.
 * Code decides this, never the model. Names and claims still need a person.
 */
final class Facts {

  /**
   * Placeholders, by kind of fact.
   */
  public const PLACEHOLDERS = [
    'phone' => '[Add phone number]',
    'email' => '[Add email address]',
    'url' => '[Add web address]',
    'date' => '[Add date]',
    'time' => '[Add time]',
    'money' => '[Add amount]',
    'percent' => '[Add percentage]',
    'period' => '[Add time frame]',
    'number' => '[Add number]',
  ];

  /**
   * A placeholder, ours or one the AI wrote.
   */
  public const PLACEHOLDER = '/\[Add [^\[\]<>]{2,400}\]/u';

  private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

  private const WORDS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10];

  private const MONTH = '(?:Jan(?:uary|\.)?|Feb(?:ruary|\.)?|March|April|May|June|July|Aug(?:ust|\.)?|Sept(?:ember|\.)?|Oct(?:ober|\.)?|Nov(?:ember|\.)?|Dec(?:ember|\.)?)';

  /**
   * What the editor gave, ready to compare.
   */
  private readonly string $source;

  /**
   * @var array<string, true>
   */
  private array $numbers = [];

  /**
   * @var array<string, true>
   */
  private array $dates = [];

  /**
   * @var array<string, true>
   */
  private array $times = [];

  private readonly string $digits;

  public function __construct(string $source) {
    $this->source = mb_strtolower($source);
    preg_match_all('/\d[\d,]*(?:\.\d+)?/', $source, $m);
    foreach ($m[0] as $number) {
      $this->numbers[self::number($number)] = TRUE;
    }
    foreach (self::WORDS as $word => $n) {
      if (preg_match("/\b$word\b/iu", $source)) {
        $this->numbers[(string) $n] = TRUE;
      }
    }
    preg_match_all('~\b(' . self::MONTH . ')\s+(\d{1,2})\b|\b(\d{1,2})/(\d{1,2})(?:/\d{2,4})?\b|\b\d{4}-(\d{2})-(\d{2})\b~iu', $source, $m, PREG_SET_ORDER);
    foreach ($m as $d) {
      $month = match (TRUE) {
        ($d[1] ?? '') !== '' => self::MONTHS[strtolower(substr($d[1], 0, 3))],
        ($d[3] ?? '') !== '' => (int) $d[3],
        default => (int) $d[5],
      };
      $day = (int) (($d[2] ?? '') !== '' ? $d[2] : (($d[4] ?? '') !== '' ? $d[4] : $d[6]));
      $this->dates["$month-$day"] = TRUE;
    }
    foreach (self::clock($source) as $time) {
      $this->times[$time] = TRUE;
    }
    $this->digits = '|' . implode('|', self::phones($source)) . '|';
  }

  /**
   * Replaces facts that are not in the source.
   *
   * @param string $text
   *   Plain text (never HTML: use html()).
   */
  public function check(string $text): string {
    $pattern = '~(?<keep>\[Add [^\[\]<>]{2,400}\])'
      . '|(?<email>[\w.+-]+@[\w-]+(?:\.[\w-]+)+)'
      . '|(?<url>(?:https?://|www\.)[^\s<>"]+|\b[\w-]+(?:\.[\w-]+)*\.(?:gov|com|org|net|edu|us)\b(?:/[^\s<>"]*)?)'
      . '|(?<phone>(?:\+?1[\s.-])?\(?\b\d{3}\)?[\s.-]\d{3}[\s.-]\d{4}\b|\b\d{3}-\d{4}\b)'
      . '|(?<date>\b' . self::MONTH . '\s+\d{1,2}\b(?:,\s*\d{4})?|\b\d{1,2}/\d{1,2}/\d{2,4}\b)'
      . '|(?<money>\$\s?\d[\d,]*(?:\.\d+)?(?:\s(?:million|billion))?)'
      . '|(?<percent>\b\d[\d,]*(?:\.\d+)?\s?(?:%|percent\b))'
      . '|(?<time>\b\d{1,2}(?::\d{2})?\s?[ap]\.?m\b\.?)'
      . '|(?<period>\b(?:one|two|three|four|five|six|seven|eight|nine|ten|\d+)\s+(?:(?:business|calendar|working)\s+)?(?:minutes?|hours?|days?|weeks?|months?|years?)\b)'
      . '|(?<number>\b\d[\d,]*(?:\.\d+)?\b)~iu';
    return (string) preg_replace_callback($pattern, function (array $m): string {
      foreach (['keep', ...array_keys(self::PLACEHOLDERS)] as $kind) {
        if (($m[$kind] ?? '') !== '') {
          return $kind === 'keep' || $this->known($kind, $m[$kind]) ? $m[0] : self::PLACEHOLDERS[$kind];
        }
      }
      return $m[0];
    }, $text);
  }

  /**
   * check() for the words of simple HTML, leaving the tags alone.
   */
  public function html(string $html): string {
    $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    foreach ($parts as $i => $part) {
      if ($part !== '' && $part[0] !== '<') {
        $parts[$i] = htmlspecialchars($this->check(html_entity_decode($part, ENT_QUOTES | ENT_HTML5)), ENT_NOQUOTES | ENT_HTML5);
      }
    }
    return implode('', $parts);
  }

  /**
   * Whether a fact is in what the editor gave.
   */
  private function known(string $kind, string $value): bool {
    switch ($kind) {
      case 'email':
      case 'url':
        $value = preg_replace('~^(https?://)?(www\.)?~', '', rtrim(mb_strtolower($value), '.,;:)/'));
        return str_contains($this->source, $value);

      case 'phone':
        $digits = substr((string) preg_replace('/\D/', '', $value), -10);
        return str_contains($this->digits, strlen($digits) === 10 ? "|$digits|" : "$digits|");

      case 'date':
        if (!preg_match('~^(' . self::MONTH . ')\s+(\d{1,2})(?:,\s*(\d{4}))?$~iu', $value, $d)) {
          [$month, $day, $year] = array_map('intval', explode('/', $value));
        }
        else {
          [$month, $day, $year] = [self::MONTHS[strtolower(substr($d[1], 0, 3))], (int) $d[2], (int) ($d[3] ?? 0)];
        }
        return isset($this->dates["$month-$day"]) && (!$year || isset($this->numbers[(string) $year]) || isset($this->numbers[substr((string) $year, -2)]));

      case 'time':
        $time = self::clock($value)[0] ?? '';
        if (isset($this->times[$time])) {
          return TRUE;
        }
        // "9 to 5" in the source: the hour is known and nothing contradicts
        // a.m. or p.m.
        $other = strtr($time, ['a' => 'p', 'p' => 'a']);
        [$hour, $minute] = explode(':', substr($time, 0, -1));
        return !isset($this->times[$other]) && isset($this->numbers[$hour]) && ($minute === '00' || str_contains($this->source, "$hour:$minute"));

      case 'period':
        $n = strtolower((string) strtok($value, ' '));
        return isset($this->numbers[(string) (self::WORDS[$n] ?? $n)]);

      case 'money':
      case 'percent':
        // The amount must be money (or a percentage) in the source too.
        preg_match('/\d[\d,]*(?:\.\d+)?/', $value, $m);
        preg_match_all($kind === 'money' ? '/\$\s?(\d[\d,]*(?:\.\d+)?)|\b(\d[\d,]*(?:\.\d+)?)\s?dollars?\b/u' : '/()\b(\d[\d,]*(?:\.\d+)?)\s?(?:%|percent\b)/u', $this->source, $all, PREG_SET_ORDER);
        return in_array(self::number($m[0]), array_map(static fn($a) => self::number(($a[2] ?? '') !== '' ? $a[2] : $a[1]), $all), TRUE);

      default:
        preg_match('/\d[\d,]*(?:\.\d+)?/', $value, $m);
        return isset($this->numbers[self::number($m[0])]);
    }
  }

  /**
   * "1,200.00" and "1200" are the same number.
   */
  private static function number(string $value): string {
    $value = str_replace(',', '', $value);
    return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : (ltrim($value, '0') ?: '0');
  }

  /**
   * Times as "9:00a".
   *
   * @return string[]
   */
  private static function clock(string $text): array {
    preg_match_all('/\b(\d{1,2})(?::(\d{2}))?\s?([ap])\.?m\b/iu', $text, $m, PREG_SET_ORDER);
    $out = array_map(static fn($t) => (int) $t[1] . ':' . ($t[2] !== '' ? $t[2] : '00') . strtolower($t[3]), $m);
    // "8 to 5 p.m." and "9-11 a.m.": the first time has the same half.
    preg_match_all('/\b(\d{1,2})(?::(\d{2}))?\s?(?:-|–|to)\s?\d{1,2}(?::\d{2})?\s?([ap])\.?m\b/iu', $text, $m, PREG_SET_ORDER);
    foreach ($m as $t) {
      $out[] = (int) $t[1] . ':' . ($t[2] !== '' ? $t[2] : '00') . strtolower($t[3]);
    }
    return $out;
  }

  /**
   * Phone numbers as digits.
   *
   * @return string[]
   */
  private static function phones(string $text): array {
    preg_match_all('/(?:\+?1[\s.-]?)?\(?\b\d{3}\)?[\s.-]?\d{3}[\s.-]?\d{4}\b|\b\d{3}[\s.-]\d{4}\b/', $text, $m);
    return array_map(static fn($p) => substr((string) preg_replace('/\D/', '', $p), -10), $m[0]);
  }

}
