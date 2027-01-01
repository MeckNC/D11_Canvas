<?php

declare(strict_types=1);

namespace Drupal\meck_listings_date;

use Drupal\Component\Datetime\TimeInterface;

/**
 * Formats English AP dates and times for News and Events listings.
 */
final class ListingDateFormatter {

  public const CACHE_TAG = 'meck_listings_date:year';

  private const SITE_ZONE = 'America/New_York';
  private const DATE_PATTERN = '{weekday}, {month} {day}';
  private const YEAR_SUFFIX = ', {year}';
  private const MONTH_PATTERN = '{month} {year}';

  private const ABBREVIATIONS = [
    1 => 'Jan.',
    2 => 'Feb.',
    8 => 'Aug.',
    9 => 'Sept.',
    10 => 'Oct.',
    11 => 'Nov.',
    12 => 'Dec.',
  ];

  public function __construct(private readonly TimeInterface $clock) {}

  /**
   * Returns the current year at the start of this request in New York.
   */
  public function currentYear(): string {
    return (new \DateTimeImmutable('@' . $this->clock->getRequestTime()))
      ->setTimezone(new \DateTimeZone(self::SITE_ZONE))
      ->format('Y');
  }

  /**
   * Returns the Unix timestamp of the next New York year boundary.
   */
  public function yearBoundary(): int {
    return (new \DateTimeImmutable(((int) $this->currentYear() + 1) . '-01-01', new \DateTimeZone(self::SITE_ZONE)))
      ->getTimestamp();
  }

  /**
   * Formats a specific date, omitting the year for the current year.
   */
  public function date(\DateTimeInterface $date): string {
    $year = $date->format('Y');
    // Dec. 19, 2026: pages in another language get that language's date
    // ("Thứ Tư, 11 tháng 11", "miércoles, 11 de noviembre"); English keeps
    // AP style.
    if (($local = $this->localDate($date, $year !== $this->currentYear())) !== NULL) {
      return $local;
    }
    $pattern = $year === $this->currentYear() ? self::DATE_PATTERN : self::DATE_PATTERN . self::YEAR_SUFFIX;
    return strtr($pattern, [
      '{weekday}' => $date->format('l'),
      '{month}' => $this->month($date, TRUE),
      '{day}' => $date->format('j'),
      '{year}' => $year,
    ]);
  }

  /**
   * The date in the page's language, or NULL for English (or without intl).
   */
  private function localDate(\DateTimeInterface $date, bool $withYear): ?string {
    if (!class_exists(\IntlDateFormatter::class) || !class_exists(\IntlDatePatternGenerator::class) || !class_exists(\Drupal::class) || !\Drupal::hasService('language_manager')) {
      return NULL;
    }
    $code = \Drupal::languageManager()->getCurrentLanguage()->getId();
    if ($code === '' || str_starts_with($code, 'en')) {
      return NULL;
    }
    $pattern = (new \IntlDatePatternGenerator($code))->getBestPattern($withYear ? 'EEEEdMMMMy' : 'EEEEdMMMM');
    if (!$pattern) {
      return NULL;
    }
    $formatter = new \IntlDateFormatter($code, \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, $date->getTimezone(), NULL, $pattern);
    $text = $formatter->format($date);
    return is_string($text) && $text !== '' ? mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1) : NULL;
  }

  /**
   * Returns the month label for a standalone month or a specific date.
   */
  public function month(\DateTimeInterface $date, bool $withDay = FALSE): string {
    return ($withDay ? self::ABBREVIATIONS[(int) $date->format('n')] ?? NULL : NULL) ?? $date->format('F');
  }

  /**
   * Exports AP labels and patterns for client-side calendar navigation.
   */
  public function calendarLabels(): array {
    $month = new \DateTimeImmutable('2023-01-01', new \DateTimeZone('UTC'));
    $months = $monthsWithDay = $weekdays = [];
    for ($i = 0; $i < 12; $i++) {
      $months[] = $this->month($month);
      $monthsWithDay[] = $this->month($month, TRUE);
      $month = $month->modify('+1 month');
    }
    $sunday = new \DateTimeImmutable('2023-01-01', new \DateTimeZone('UTC'));
    for ($i = 0; $i < 7; $i++) {
      $weekdays[] = $sunday->modify('+' . $i . ' days')->format('l');
    }
    return [
      'year' => $this->currentYear(),
      'datePattern' => self::DATE_PATTERN,
      'yearSuffix' => self::YEAR_SUFFIX,
      'monthPattern' => self::MONTH_PATTERN,
      'months' => $months,
      'monthsWithDay' => $monthsWithDay,
      'weekdays' => $weekdays,
    ];
  }

  /**
   * Whether an event lasts all day: midnight to 11:59 p.m. or to midnight.
   */
  public function isAllDay(\DateTimeInterface $start, ?\DateTimeInterface $end = NULL): bool {
    return $end !== NULL && $start->format('H:i') === '00:00' && in_array($end->format('H:i'), ['23:59', '00:00'], TRUE)
      && $end->getTimestamp() - $start->getTimestamp() >= 82740;
  }

  /**
   * Formats a time or range, sharing the meridiem when possible.
   */
  public function time(\DateTimeInterface $start, ?\DateTimeInterface $end = NULL): string {
    [$first, $meridiem] = $this->timeParts($start);
    if ($end === NULL || $end->getTimestamp() <= $start->getTimestamp()) {
      return $first . $meridiem;
    }
    [$last, $lastMeridiem] = $this->timeParts($end);
    return $first . ($meridiem === $lastMeridiem ? '' : $meridiem) . '-' . $last . $lastMeridiem;
  }

  /**
   * Returns the clock text and any trailing meridiem.
   */
  private function timeParts(\DateTimeInterface $date): array {
    return match ($date->format('H:i')) {
      '00:00' => ['midnight', ''],
      '12:00' => ['noon', ''],
      default => [
        $date->format($date->format('i') === '00' ? 'g' : 'g:i'),
        $date->format('a') === 'am' ? ' a.m.' : ' p.m.',
      ],
    };
  }

}
