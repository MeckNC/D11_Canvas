<?php

declare(strict_types=1);

namespace Drupal\meck_ai_analytics;

use Drupal\meck_hero_search\Ga4\Ga4Client;
use Drupal\meck_hero_search\Ga4\Ga4Credentials;
use Drupal\meck_hero_search\Ga4\Ga4Settings;

/**
 * Monthly totals from Google Analytics (read only, never individuals).
 */
class Google {

  public function __construct(
    private readonly Ga4Client $client,
    private readonly Ga4Credentials $credentials,
    private readonly Ga4Settings $settings,
  ) {}

  /**
   * One report.
   *
   * @throws \RuntimeException
   *   In plain words, without the key.
   */
  protected function report(array $body): array {
    $key = $this->credentials->get();
    if (!$key) {
      throw new \RuntimeException('No Google Analytics key is saved (Keys and settings > Hero search).');
    }
    return $this->client->report($key, $this->settings->propertyId(), $body);
  }

  /**
   * The month, the month before and the same month a year ago.
   *
   * @return array<int, array{startDate: string, endDate: string, name: string}>
   */
  public static function ranges(string $month): array {
    $out = [];
    foreach (['month' => $month, 'before' => date('Y-m', strtotime("$month-01 -1 month")), 'year' => date('Y-m', strtotime("$month-01 -1 year"))] as $name => $m) {
      $out[] = ['startDate' => "$m-01", 'endDate' => date('Y-m-t', strtotime("$m-01")), 'name' => $name];
    }
    return $out;
  }

  private static function filter(string $field, string $type, string $value): array {
    return ['filter' => ['fieldName' => $field, 'stringFilter' => ['matchType' => $type, 'value' => $value, 'caseSensitive' => FALSE]]];
  }

  private static function all(array $filters): array {
    return ['andGroup' => ['expressions' => $filters]];
  }

  /**
   * Page totals for a site.
   *
   * @return array<string, array{users: array{month: int, before: int, year: int}, bounce: float}>
   *   By path.
   */
  public function pages(string $host, string $month): array {
    $out = [];
    $bounced = [];
    foreach ($this->report([
      'dateRanges' => self::ranges($month),
      'dimensions' => [['name' => 'pagePath']],
      'metrics' => [['name' => 'totalUsers'], ['name' => 'sessions'], ['name' => 'bounceRate']],
      'dimensionFilter' => self::filter('hostName', 'EXACT', $host),
      'orderBys' => [['metric' => ['metricName' => 'totalUsers'], 'desc' => TRUE]],
      'limit' => '10000',
    ]) as $row) {
      $path = Brief::path($row['dimensions'][0] ?? '');
      $when = $row['dimensions'][1] ?? 'month';
      $out[$path] ??= ['users' => ['month' => 0, 'before' => 0, 'year' => 0], 'bounce' => 0.0];
      $out[$path]['users'][$when] = ($out[$path]['users'][$when] ?? 0) + (int) $row['metrics'][0];
      if ($when === 'month') {
        $bounced[$path][0] = ($bounced[$path][0] ?? 0) + $row['metrics'][1];
        $bounced[$path][1] = ($bounced[$path][1] ?? 0) + $row['metrics'][1] * $row['metrics'][2];
      }
    }
    foreach ($bounced as $path => [$sessions, $left]) {
      $out[$path]['bounce'] = $sessions > 0 ? $left / $sessions : 0.0;
    }
    return $out;
  }

  /**
   * Site searches made from a page: path => [term => times].
   */
  public function searches(string $host, string $month): array {
    $out = [];
    foreach ($this->report([
      'dateRanges' => [self::ranges($month)[0]],
      'dimensions' => [['name' => 'pageReferrer'], ['name' => 'searchTerm']],
      'metrics' => [['name' => 'eventCount']],
      'dimensionFilter' => self::all([
        self::filter('eventName', 'EXACT', 'view_search_results'),
        self::filter('hostName', 'EXACT', $host),
      ]),
      'orderBys' => [['metric' => ['metricName' => 'eventCount'], 'desc' => TRUE]],
      'limit' => '5000',
    ]) as $row) {
      [$from, $term] = $row['dimensions'] + ['', ''];
      if (strtolower((string) parse_url($from, PHP_URL_HOST)) !== $host || $term === '' || $term === '(not set)') {
        continue;
      }
      $path = Brief::path((string) parse_url($from, PHP_URL_PATH));
      $out[$path][mb_strtolower($term)] = ($out[$path][mb_strtolower($term)] ?? 0) + (int) $row['metrics'][0];
    }
    return $out;
  }

  /**
   * What people searched for on a site, this month and the month before.
   *
   * @return array<int, array{0: string, 1: string, 2: int}>
   *   Term, "month" or "before", times.
   */
  public function terms(string $host, string $month): array {
    return array_map(static fn($row) => [$row['dimensions'][0] ?? '', $row['dimensions'][1] ?? 'month', (int) $row['metrics'][0]], $this->report([
      'dateRanges' => array_slice(self::ranges($month), 0, 2),
      'dimensions' => [['name' => 'searchTerm']],
      'metrics' => [['name' => 'eventCount']],
      'dimensionFilter' => self::all([
        self::filter('eventName', 'EXACT', 'view_search_results'),
        self::filter('hostName', 'EXACT', $host),
      ]),
      'orderBys' => [['metric' => ['metricName' => 'eventCount'], 'desc' => TRUE]],
      'limit' => '10000',
    ]));
  }

  /**
   * People who visited each page in the 12 months to the end of a month (A08).
   *
   * @return array<string, int>
   *   By path.
   */
  public function year(string $host, string $month): array {
    $out = [];
    foreach ($this->report([
      'dateRanges' => [['startDate' => date('Y-m-01', strtotime("$month-01 -11 months")), 'endDate' => date('Y-m-t', strtotime("$month-01"))]],
      'dimensions' => [['name' => 'pagePath']],
      'metrics' => [['name' => 'totalUsers']],
      'dimensionFilter' => self::filter('hostName', 'EXACT', $host),
      'orderBys' => [['metric' => ['metricName' => 'totalUsers'], 'desc' => TRUE]],
      'limit' => '100000',
    ]) as $row) {
      $path = Brief::path($row['dimensions'][0] ?? '');
      $out[$path] = ($out[$path] ?? 0) + (int) $row['metrics'][0];
    }
    return $out;
  }

  /**
   * How many people started and finished a task, by month and by device.
   *
   * @param array{start: string, finish: string} $task
   *   Addresses, already checked by the form.
   *
   * @return array{starts: array<string, int>, finishes: array<string, int>}
   *   Keys: month, before, year, mobile, desktop.
   */
  public function task(array $task, string $host, string $month): array {
    [$start_host, $start] = self::address($task['start'], $host);
    $on_start = [self::filter('hostName', 'EXACT', $start_host), self::path('pagePath', $start)];
    [$finish_host, $finish] = self::address($task['finish'], $start_host);
    if (self::county($finish_host)) {
      // Another County page: people who opened it from the start page.
      $done = [
        self::filter('eventName', 'EXACT', 'page_view'),
        self::filter('hostName', 'EXACT', $finish_host),
        self::path('pagePath', $finish),
        self::filter('pageReferrer', 'CONTAINS', $start_host . $start),
      ];
      if (preg_match('/\.[a-z]{3,4}$/', $finish)) {
        // A form or document is a download, not a page.
        $done = [...$on_start, self::filter('eventName', 'EXACT', 'file_download'), self::filter('linkUrl', 'CONTAINS', $finish)];
      }
    }
    else {
      // Another website: Google counts the click that leaves the site.
      $done = [...$on_start, self::filter('eventName', 'EXACT', 'click'), self::filter('linkUrl', 'CONTAINS', preg_replace('~^https?://(www\.)?~i', '', rtrim($task['finish'], '/')))];
    }
    return [
      'starts' => $this->people(self::all([...$on_start, self::filter('eventName', 'EXACT', 'page_view')]), $month),
      'finishes' => $this->people(self::all($done), $month),
    ];
  }

  /**
   * People, by month and (for this month) by device.
   */
  private function people(array $filter, string $month): array {
    $out = ['month' => 0, 'before' => 0, 'year' => 0, 'mobile' => 0, 'desktop' => 0];
    foreach ($this->report([
      'dateRanges' => self::ranges($month),
      'dimensions' => [['name' => 'deviceCategory']],
      'metrics' => [['name' => 'totalUsers']],
      'dimensionFilter' => $filter,
    ]) as $row) {
      [$device, $when] = $row['dimensions'] + ['', 'month'];
      $out[$when] = ($out[$when] ?? 0) + (int) $row['metrics'][0];
      if ($when === 'month' && isset($out[$device])) {
        $out[$device] += (int) $row['metrics'][0];
      }
    }
    return $out;
  }

  private static function path(string $field, string $path): array {
    // With and without the last slash.
    return $path === '/' ? self::filter($field, 'EXACT', '/') : ['orGroup' => ['expressions' => [self::filter($field, 'EXACT', $path), self::filter($field, 'EXACT', "$path/")]]];
  }

  /**
   * [host, path] of an address or a path.
   */
  public static function address(string $address, string $host): array {
    $to = strtolower((string) parse_url($address, PHP_URL_HOST));
    return [$to !== '' ? $to : $host, Brief::path((string) parse_url($address, PHP_URL_PATH))];
  }

  /**
   * Whether the County's Analytics covers a host.
   */
  public static function county(string $host): bool {
    return $host === 'mecknc.gov' || str_ends_with($host, '.mecknc.gov');
  }

}
