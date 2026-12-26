<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\meck_ai_core\Gate;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;
use GuzzleHttp\ClientInterface;

/**
 * A12, page speed: Google PageSpeed Insights for each page's live address.
 *
 * Google can only open public pages, so this tests the live site's page at
 * the same path, also when it runs on the IDE. Google's record of real
 * Chrome visits decides the level when the page has enough of them; if not,
 * Google's one test visit (a phone) does. Reads only: it changes nothing.
 */
class Speed {

  public const AGENT = 'A12';
  public const KEY = 'meck_ai_quality.pagespeed_key';
  public const HOST = 'meck_ai_quality.pagespeed_host';
  public const TABLE = 'meck_ai_speed';
  public const QUEUE = 'meck_ai_quality_speed';

  public const NONE = 0;
  public const SLOW = 1;
  public const FAIR = 2;
  public const GOOD = 3;

  private const API = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

  /**
   * Google's three measures of how a visit feels.
   */
  private const MEASURES = ['LARGEST_CONTENTFUL_PAINT_MS', 'INTERACTION_TO_NEXT_PAINT', 'CUMULATIVE_LAYOUT_SHIFT_SCORE'];

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly Connection $database,
    private readonly Gate $gate,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AliasManagerInterface $aliases,
    private readonly TimeInterface $time,
  ) {}

  /**
   * The saved Google key, or ''. Never shown or logged.
   */
  private function key(): string {
    return $this->stored(self::KEY);
  }

  private function stored(string $id): string {
    return \Drupal::hasService('meck_keys.store') ? trim((string) \Drupal::service('meck_keys.store')->get($id)) : '';
  }

  public function configured(): bool {
    return $this->key() !== '' && $this->host() !== '';
  }

  /**
   * This site's live host name, or ''.
   */
  public function host(): string {
    $saved = $this->stored(self::HOST);
    if ($saved !== '') {
      return $saved;
    }
    $request = \Drupal::request()->getHost();
    if (str_ends_with($request, '.ahdev.cloud')) {
      // An Acquia Cloud IDE: its name is an ID, not a site. It holds a copy
      // of the County's main site.
      return 'www.mecknc.gov';
    }
    $host = class_exists('\Drupal\meck_optimize\LiveSite') ? (string) \Drupal\meck_optimize\LiveSite::host($request) : '';
    if ($host === '' && \Drupal::hasService('meck_keys.store') && \Drupal::service('meck_keys.store')->isParent()) {
      // The parent site is the County's main site.
      $host = 'www.mecknc.gov';
    }
    return $host;
  }

  /**
   * Validates the key box (never quotes the value).
   */
  public static function validateKey(string $value): ?string {
    return preg_match('/^[A-Za-z0-9_\-]{20,100}$/', trim($value)) ? NULL : (string) t('A Google API key is letters, numbers, "-" and "_" (20 to 100 characters).');
  }

  /**
   * Validates the live address box.
   */
  public static function validateHost(string $value): ?string {
    return preg_match('/^([a-z0-9-]+\.)*mecknc\.gov$/', trim($value)) ? NULL : (string) t('Enter a host name on mecknc.gov, such as www.mecknc.gov, without https://.');
  }

  /**
   * Published pages to test, longest unchecked first.
   *
   * @return int[]
   */
  public function due(int $limit, int $older = 0): array {
    $query = $this->database->select('node_field_data', 'n')->fields('n', ['nid'])
      ->condition('n.status', 1)->condition('n.default_langcode', 1)
      ->range(0, $limit);
    $query->leftJoin(self::TABLE, 's', 's.nid = n.nid');
    $query->addExpression('COALESCE(s.checked, 0)', 'last');
    if ($older) {
      $query->where('COALESCE(s.checked, 0) < :older', [':older' => $older]);
    }
    return array_map('intval', $query->orderBy('last')->orderBy('n.changed', 'DESC')->execute()->fetchCol());
  }

  /**
   * Tests one page and stores the result.
   *
   * @return array{level: int, note: string}
   *
   * @throws \RuntimeException
   *   When Google refuses every request (a bad key or no quota left), so a
   *   run can stop.
   */
  public function check(NodeInterface $node): array {
    [$ok, $reason] = $this->gate->check(self::AGENT, 'speed.read', ['entity_type' => 'node', 'entity_id' => $node->id()]);
    if (!$ok) {
      throw new \RuntimeException($reason);
    }
    if (!$this->configured()) {
      throw new \RuntimeException('no Google key is saved on Keys and settings');
    }
    $front = (string) \Drupal::config('system.site')->get('page.front');
    $path = $this->aliases->getAliasByPath('/node/' . $node->id());
    if ($front === '/node/' . $node->id() || $front === $path) {
      $path = '/';
    }
    $url = 'https://' . $this->host() . $path;
    $response = $this->httpClient->request('GET', self::API, [
      'query' => ['url' => $url, 'strategy' => 'mobile', 'category' => 'performance'],
      // In a header, so the key is never in an address that gets logged.
      'headers' => ['X-goog-api-key' => $this->key()],
      'http_errors' => FALSE,
      'timeout' => 120,
    ]);
    $status = $response->getStatusCode();
    $data = json_decode((string) $response->getBody(), TRUE) ?: [];
    if (in_array($status, [401, 403, 429], TRUE) || ($status === 400 && preg_match('/api key/i', (string) ($data['error']['message'] ?? '')))) {
      throw new \RuntimeException("Google refused the request ($status): " . mb_strimwidth(str_replace($this->key(), '[key]', (string) ($data['error']['message'] ?? '')), 0, 200, '…'));
    }
    $result = $status === 200 ? self::read($data) : ['level' => self::NONE, 'score' => NULL, 'note' => 'Google could not open this page on the live site.'];
    $this->database->merge(self::TABLE)->key('nid', (int) $node->id())->fields([
      'checked' => $this->time->getCurrentTime(),
      'level' => $result['level'],
      'score' => $result['score'],
      'data' => json_encode(['url' => $url] + $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    ])->execute();
    return ['level' => $result['level'], 'note' => $result['note'] ?? ''];
  }

  /**
   * Reads Google's answer.
   *
   * @return array{level: int, score: int|null, source: string, measures: array, causes: string[]}
   */
  public static function read(array $data): array {
    $score = $data['lighthouseResult']['categories']['performance']['score'] ?? NULL;
    $out = ['level' => self::NONE, 'score' => is_numeric($score) ? (int) round(100 * $score) : NULL, 'source' => '', 'measures' => [], 'causes' => []];
    $visits = $data['loadingExperience'] ?? [];
    // "origin_fallback": the whole site's numbers, not this page's.
    if (empty($visits['origin_fallback']) && isset($visits['metrics']) && in_array($visits['overall_category'] ?? '', ['FAST', 'AVERAGE', 'SLOW'], TRUE)) {
      $out['level'] = ['FAST' => self::GOOD, 'AVERAGE' => self::FAIR, 'SLOW' => self::SLOW][$visits['overall_category']];
      $out['source'] = 'visits';
      foreach (self::MEASURES as $id) {
        if (is_numeric($visits['metrics'][$id]['percentile'] ?? NULL)) {
          $out['measures'][$id] = (int) $visits['metrics'][$id]['percentile'];
        }
      }
    }
    elseif ($out['score'] !== NULL) {
      $out['level'] = $out['score'] >= 90 ? self::GOOD : ($out['score'] >= 50 ? self::FAIR : self::SLOW);
      $out['source'] = 'test';
      foreach (['largest-contentful-paint' => ['LARGEST_CONTENTFUL_PAINT_MS', 1], 'cumulative-layout-shift' => ['CUMULATIVE_LAYOUT_SHIFT_SCORE', 100]] as $audit => [$id, $times]) {
        $value = $data['lighthouseResult']['audits'][$audit]['numericValue'] ?? NULL;
        if (is_numeric($value)) {
          $out['measures'][$id] = (int) round($value * $times);
        }
      }
    }
    $savings = [];
    foreach ($data['lighthouseResult']['audits'] ?? [] as $audit) {
      $save = max([(float) ($audit['details']['overallSavingsMs'] ?? 0), ...array_map('floatval', array_values((array) ($audit['metricSavings'] ?? [])))]);
      if ($save >= 100 && ($audit['score'] ?? 1) < 0.9 && !empty($audit['title'])) {
        $savings[mb_substr((string) $audit['title'], 0, 120)] = $save;
      }
    }
    arsort($savings);
    $out['causes'] = array_slice(array_keys($savings), 0, 3);
    return $out;
  }

  /**
   * Stored results by node ID.
   *
   * @return array<int, array>
   */
  public function results(array $nids): array {
    // The table comes with an update (drush updb).
    if (!$nids || !$this->database->schema()->tableExists(self::TABLE)) {
      return [];
    }
    $out = [];
    foreach ($this->database->select(self::TABLE, 's')->fields('s')->condition('nid', $nids, 'IN')->execute() as $row) {
      $out[(int) $row->nid] = ['checked' => (int) $row->checked, 'level' => (int) $row->level] + (json_decode((string) $row->data, TRUE) ?: []);
    }
    return $out;
  }

  public function forget(int $nid): void {
    if ($this->database->schema()->tableExists(self::TABLE)) {
      $this->database->delete(self::TABLE)->condition('nid', $nid)->execute();
    }
  }

  /**
   * Good, Fair, Slow or No data.
   */
  public static function label(int $level): string {
    return (string) match ($level) {
      self::GOOD => t('Good'),
      self::FAIR => t('Fair'),
      self::SLOW => t('Slow'),
      default => t('No data'),
    };
  }

  /**
   * A result in sentences, for the page's Review tab.
   *
   * @return string[]
   */
  public static function explain(array $r): array {
    $when = \Drupal\meck_component_base\ApDate::date($r['checked']);
    if ($r['level'] === self::NONE) {
      return [(string) t('No data as of @date. The page may not be on the live site at this address: @url', ['@date' => $when, '@url' => $r['url'] ?? ''])];
    }
    $lines = [($r['source'] ?? '') === 'visits'
      ? (string) t('@level for real visitors on phones over the last 28 days, as of @date.', ['@level' => self::label($r['level']), '@date' => $when])
      : (string) t('@level in one Google test visit on a phone, @date: @score out of 100. The page does not have enough visits for real numbers.', ['@level' => self::label($r['level']), '@date' => $when, '@score' => $r['score']])];
    foreach ($r['measures'] ?? [] as $id => $value) {
      $lines[] = match ($id) {
        'LARGEST_CONTENTFUL_PAINT_MS' => (string) t('Main content shows in @n seconds (good is 2.5 or less).', ['@n' => round($value / 1000, 1)]),
        'INTERACTION_TO_NEXT_PAINT' => (string) t('Responds to a tap in @n milliseconds (good is 200 or less).', ['@n' => $value]),
        default => (string) t('Layout shift is @n (good is 0.1 or less).', ['@n' => round($value / 100, 2)]),
      };
    }
    if (!empty($r['causes'])) {
      $lines[] = (string) t('What Google says would help most: @list', ['@list' => implode('; ', $r['causes'])]);
    }
    return $lines;
  }

}
