<?php

declare(strict_types=1);

namespace Drupal\meck_aq_data_widgets;

/**
 * Pure helpers for the Recent AQI calendar and Highest Daily AQIs table.
 *
 * Mappings mirror the public airquality.mecknc.gov helper.js / recentcalendar.js.
 */
final class Recent {

  public const FIRST = '2014-01-01';
  public const OUTAGE = ['2018-09-13', '2018-09-17'];
  public const OUTAGE_NOTE = 'Monitoring equipment was taken off-line September 13–17, 2018 to avoid damage due to Hurricane Florence.';
  private const ABBR = [1 => 'Good', 2 => 'Mod', 3 => 'USG', 4 => 'Unhlth', 5 => 'V Unh', 6 => 'Haz'];
  private const SHORT = [1 => 'Good', 2 => 'Moderate', 3 => 'USG', 4 => 'Unhealthy', 5 => 'Very unhealthy', 6 => 'Hazardous'];
  private const POLLUTANTS = [
    'Ozone' => ['06_O349', '46_O349', '02_O349', 'O349', 'Ozone', 'O38HRCOR', 'OZONE', 'Ozone8h'],
    'PM2.5' => ['05_FRM1HR', '25_FRM1HR', '50_BAM_PM25', 'PM2.5', '1022_HR', '1020_PM25_LC', 'PM2.5Block24'],
    'CO' => ['02_CO', 'CO-48i', 'CO-48iQ', 'CO'],
    'SO2' => ['SO2-43i', 'SO2', 'SO2-43iQ'],
    'PM10' => ['1020_PM10_STP', 'PM10'],
    'NO2' => ['NO2-Mod', 'NO2-Modbus', 'NO2-GSI', '04_NO2', 'NO2_T200U', 'NO2-T200U', 'NO2', 'NO2-N500', 'NO2_ppb'],
  ];
  private const SITES = [
    '22_university meadows' => 'University Meadows', 'university meadows' => 'University Meadows',
    '18_garinger' => 'Garinger', '23_garinger' => 'Garinger', 'garinger' => 'Garinger',
    'oakdale' => 'Oakdale', '11_#11 fire station' => '#11 Fire Station', '20_montclaire' => 'Montclaire',
    '21_remount' => 'Remount', '26_remount' => 'Remount', 'remount' => 'Remount',
    '03_county line' => 'County Line', '01_arrowood' => 'Arrowood',
    '24_ramblewood park' => 'Ramblewood Park', 'ramblewood park' => 'Ramblewood Park',
    '25_friendship park' => 'Friendship Park', 'friendship park' => 'Friendship Park',
    '27_equipment dr' => 'I-85 Equipment Dr',
  ];

  /**
   * Display name => bundled AQ registry station ID where they differ.
   */
  public const STATION_ALIASES = ['I-85 Equipment Dr' => 'I-85 Equipment Drive'];

  /**
   * Strict YYYY-MM-DD between FIRST and $today, else NULL.
   */
  public static function date(mixed $v, string $today): ?string {
    if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
      return NULL;
    }
    return ($v >= self::FIRST && $v <= $today) ? $v : NULL;
  }

  /**
   * Strict YYYY-MM between FIRST's month and $today's month, else NULL.
   */
  public static function month(mixed $v, string $today): ?string {
    if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})$/D', $v, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
      return NULL;
    }
    return ($v >= substr(self::FIRST, 0, 7) && $v <= substr($today, 0, 7)) ? $v : NULL;
  }

  /**
   * Category details derived from the AQI number (not color).
   */
  public static function category(int $aqi): array {
    $c = Aqi::categoryForAqi($aqi) ?? 6;
    return ['category' => $c, 'label' => Aqi::label($c), 'short' => self::SHORT[$c], 'abbr' => self::ABBR[$c]];
  }

  public static function pollutant(string $parameter, string $program): string {
    foreach ([$parameter, $program] as $p) {
      foreach (self::POLLUTANTS as $name => $codes) {
        if (in_array(trim($p), $codes, TRUE)) {
          return $name;
        }
      }
    }
    return trim($program) !== '' ? mb_substr(trim($program), 0, 40) : 'Not specified';
  }

  public static function site(string $name): string {
    $k = mb_strtolower(trim($name));
    return self::SITES[$k] ?? (preg_replace('/^\d+_/', '', trim($name)) ?: 'Not specified');
  }

  public static function outage(string $date): bool {
    return $date >= self::OUTAGE[0] && $date <= self::OUTAGE[1];
  }

  /**
   * Date => highest daily AQI summary; invalid rows dropped, never zero-filled.
   */
  public static function index(mixed $raw, string $today): array {
    $out = [];
    if (!is_array($raw) || !is_array($raw['rows'] ?? NULL)) {
      return $out;
    }
    foreach ($raw['rows'] as $item) {
      $r = is_array($item) ? ($item['row'] ?? NULL) : NULL;
      if (!is_array($r)) {
        continue;
      }
      $date = self::date($r['date'] ?? NULL, $today);
      $aqi = Aqi::parseAqi($r['airqualityindex'] ?? NULL);
      if ($date === NULL || $aqi === NULL) {
        continue;
      }
      if (isset($out[$date]) && $out[$date]['aqi'] >= $aqi) {
        continue;
      }
      $out[$date] = ['aqi' => $aqi, 'pollutant' => self::pollutant((string) ($r['responsibleparametername'] ?? ''), (string) ($r['responsibleaqiprogramname'] ?? ''))] + self::category($aqi);
    }
    ksort($out);
    return $out;
  }

  public static function latest(array $index): ?string {
    return $index ? array_key_last($index) : NULL;
  }

  /**
   * Valid site readings for one date, sorted by AQI descending.
   */
  public static function rows(mixed $raw, string $date): array {
    $out = [];
    if (!is_array($raw) || !is_array($raw['rows'] ?? NULL)) {
      return $out;
    }
    foreach ($raw['rows'] as $item) {
      $r = is_array($item) ? ($item['row'] ?? NULL) : NULL;
      if (!is_array($r) || ($r['date'] ?? NULL) !== $date) {
        continue;
      }
      $aqi = Aqi::parseAqi($r['airqualityindex'] ?? NULL);
      $param = (string) ($r['responsibleparametername'] ?? '');
      if ($aqi === NULL) {
        continue;
      }
      $out[] = ['site' => self::site((string) ($r['sitename'] ?? '')), 'pollutant' => self::pollutant($param, (string) ($r['responsibleaqiprogramname'] ?? '')), 'aqi' => $aqi] + self::category($aqi);
    }
    usort($out, static fn(array $a, array $b): int => [$b['aqi'], $a['site'], $a['pollutant']] <=> [$a['aqi'], $b['site'], $b['pollutant']]);
    return $out;
  }

  public static function long(string $date): string {
    return \Drupal\meck_component_base\ApDate::date(\DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('America/New_York')));
  }

  /**
   * Sunday-first month grid.
   */
  public static function grid(string $month, array $index, ?string $selected, string $today): array {
    $first = \DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01');
    $days = (int) $first->format('t');
    $cells = array_fill(0, (int) $first->format('w'), NULL);
    for ($d = 1; $d <= $days; $d++) {
      $date = sprintf('%s-%02d', $month, $d);
      $i = $index[$date] ?? NULL;
      $cells[] = ['day' => $d, 'date' => $date, 'long' => self::long($date), 'aqi' => $i['aqi'] ?? NULL, 'category' => $i['category'] ?? NULL, 'label' => $i['label'] ?? NULL, 'short' => $i['short'] ?? NULL, 'abbr' => $i['abbr'] ?? NULL, 'today' => $date === $today, 'future' => $date > $today, 'before' => $date < self::FIRST, 'selected' => $date === $selected, 'outage' => self::outage($date)];
    }
    while (count($cells) % 7) {
      $cells[] = NULL;
    }
    $prev = $first->modify('-1 month')->format('Y-m');
    $next = $first->modify('+1 month')->format('Y-m');
    return ['month' => $month, 'title' => $first->format('F Y'), 'weeks' => array_chunk($cells, 7), 'prev' => self::month($prev, $today), 'next' => self::month($next, $today), 'prev_title' => $first->modify('-1 month')->format('F Y'), 'next_title' => $first->modify('+1 month')->format('F Y')];
  }

  /**
   * Template view model.
   */
  public static function view(array $index, array $rows, ?string $selected, string $month, string $today, string $indexState, string $dayState, array $timing, string $key): array {
    $summary = NULL;
    if ($selected !== NULL && isset($index[$selected])) {
      $summary = $index[$selected];
      $top = $rows[0] ?? NULL;
      if ($top && $top['aqi'] === $summary['aqi']) {
        $summary['site'] = $top['site'];
        $summary['pollutant'] = $top['pollutant'];
      }
    }
    elseif ($rows) {
      $summary = $rows[0];
    }
    return [
      'key' => $key, 'today' => $today, 'first' => self::FIRST, 'selected' => $selected,
      'selected_long' => $selected ? self::long($selected) : NULL,
      'grid' => self::grid($month, $index, $selected, $today), 'summary' => $summary, 'rows' => $rows,
      'index_state' => $indexState, 'day_state' => $dayState, 'timing' => $timing,
      'outage' => $selected !== NULL && self::outage($selected), 'outage_note' => self::OUTAGE_NOTE,
      'legend' => array_map(static fn(int $c): array => ['category' => $c, 'label' => Aqi::label($c), 'range' => [1 => '0–50', 2 => '51–100', 3 => '101–150', 4 => '151–200', 5 => '201–300', 6 => '301+'][$c]], array_keys(Aqi::CATEGORIES)),
    ];
  }

}
