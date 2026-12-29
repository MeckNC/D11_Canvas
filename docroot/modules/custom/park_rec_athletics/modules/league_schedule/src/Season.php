<?php

declare(strict_types=1);

namespace Drupal\league_schedule;

/**
 * Season names and days off that follow the first day of games.
 */
final class Season {

  /**
   * How far a first day may drift and still be the same season, in days.
   */
  private const DRIFT = 45;

  /**
   * Moves the years in a text: "Winter 2026-27" is "Winter 2027-28".
   */
  public static function shift(string $text, int $years): string {
    return (string) preg_replace_callback('/\b(20\d\d)(?:([-–])(\d\d))?\b/u', static fn(array $m): string => ($m[1] + $years) . (isset($m[3]) ? $m[2] . sprintf('%02d', ($m[3] + $years + 100) % 100) : ''), $text);
  }

  /**
   * The season a day is in: "Fall 2026", "Winter 2026-27".
   */
  public static function forDate(string $date): string {
    $d = new \DateTimeImmutable($date);
    $y = (int) $d->format('Y');
    return match ((int) $d->format('n')) {
      12 => sprintf('Winter %d-%02d', $y, ($y + 1) % 100),
      1, 2 => sprintf('Winter %d-%02d', $y - 1, $y % 100),
      3, 4, 5 => 'Spring ' . $y,
      6, 7, 8 => 'Summer ' . $y,
      default => 'Fall ' . $y,
    };
  }

  /**
   * Whole years between two first days, or NULL when it is another season.
   */
  public static function years(string $old, string $new): ?int {
    $days = (int) (new \DateTimeImmutable($old))->diff(new \DateTimeImmutable($new))->format('%r%a');
    $years = (int) round($days / 365.25);
    return abs($days - $years * 365.25) <= self::DRIFT ? $years : NULL;
  }

  /**
   * The season name for a new first day, in the old season's own style.
   */
  public static function label(string $label, string $old, string $new): string {
    // A name that never fitted its own dates is not carried on.
    $years = $old === '' || !self::fits($label, $old) ? NULL : self::years($old, $new);
    return $years === NULL ? self::forDate($new) : self::shift($label, $years);
  }

  /**
   * The league name with the new season in it.
   */
  public static function name(string $name, string $old, string $new): string {
    if ($old !== '' && str_contains($name, $old)) {
      return str_replace($old, $new, $name);
    }
    // No season in the name: add it, so that two leagues never look the same.
    return $name . ', ' . $new;
  }

  /**
   * Whether a season name with years in it can hold this first day.
   */
  public static function fits(string $label, string $first): bool {
    if ($first === '' || !preg_match('/\b(20\d\d)(?:[-–](\d\d))?\b/u', $label, $m)) {
      return TRUE;
    }
    $years = [(int) $m[1]];
    if (isset($m[2])) {
      $years[] = 2000 + (int) $m[2];
    }
    $year = (int) substr($first, 0, 4);
    // "Winter 2027" and "Spring 2027" may start late in 2026.
    $early = !isset($m[2]) && (int) substr($first, 5, 2) >= 11 && !preg_match('/fall|autumn|summer/i', $label);
    return in_array($year, $years, TRUE) || ($early && $year + 1 === $years[0]);
  }

  /**
   * The old days off in the new season; those that miss it are left out.
   *
   * @param array<int, array{date: string, reason?: string}> $skip
   *   Days off of the old season.
   * @param string $first
   *   First day of the new season (Y-m-d).
   * @param int $length
   *   Days between the first and the last game of the old season.
   *
   * @return array<int, array{date: string, reason: string}>
   *   Days off, in order.
   */
  public static function skip(array $skip, string $first, int $length): array {
    $last = (new \DateTimeImmutable($first))->modify('+' . ($length + 14) . ' days')->format('Y-m-d');
    $out = [];
    foreach ($skip as $s) {
      foreach ([(int) substr($first, 0, 4), (int) substr($first, 0, 4) + 1] as $year) {
        $date = self::sameDay($s['date'], $year);
        if ($date >= $first && $date <= $last) {
          $out[$date] = ['date' => $date, 'reason' => (string) ($s['reason'] ?? '')];
          break;
        }
      }
    }
    ksort($out);
    return array_values($out);
  }

  /**
   * The same day in another year. Holidays on a weekday keep their weekday.
   */
  private static function sameDay(string $date, int $year): string {
    $d = new \DateTimeImmutable($date);
    $was = (int) $d->format('Y');
    foreach (['third monday of january', 'third monday of february', 'last monday of may', 'first monday of september', 'fourth thursday of november'] as $holiday) {
      $offset = (int) (new \DateTimeImmutable($holiday . ' ' . $was))->diff($d)->format('%r%a');
      if ($offset === 0 || ($offset > 0 && $offset <= 3 && str_contains($holiday, 'november'))) {
        return (new \DateTimeImmutable($holiday . ' ' . $year))->modify('+' . $offset . ' days')->format('Y-m-d');
      }
    }
    return $year . $d->format('-m-d') === $year . '-02-29' && !checkdate(2, 29, $year) ? $year . '-02-28' : $year . $d->format('-m-d');
  }

}
