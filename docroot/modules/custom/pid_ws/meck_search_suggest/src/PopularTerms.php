<?php

declare(strict_types=1);

namespace Drupal\meck_search_suggest;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\State\StateInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;

/**
 * SearchStax Popular Search API reader (lock 3.4, D5, D9).
 *
 * Called from Hero search's cron and its "Get suggestions" / "Re-rank"
 * buttons; at most one call an hour, and none for 24 hours after a 401 or
 * 403 (no Popular Search permission). The result is kept in State
 * (meck_search_suggest.popular) as its own list: it is never written into
 * the Hero search GA4 suggestion rows or counts. Nothing is ever approved or
 * shown automatically. Failures log one warning without values.
 */
class PopularTerms {

  /**
   * State key.
   */
  public const STATE = 'meck_search_suggest.popular';

  /**
   * Hero search's suggestion cache tag (invalidated on every save).
   */
  public const HERO_TAG = 'meck_hero_search_suggestions';

  /**
   * Upstream timeout in seconds.
   */
  public const TIMEOUT = 5;

  /**
   * Seconds between calls.
   */
  public const MIN_GAP = 3600;

  /**
   * Seconds without a retry after 401/403.
   */
  public const BLOCKED = 86400;

  /**
   * Age after which a good list counts as unavailable (7 days).
   */
  public const STALE = 604800;

  /**
   * Seconds between cron refreshes (once a night).
   */
  public const CRON_GAP = 82800;

  /**
   * Most terms kept.
   */
  public const MAX = 50;

  public function __construct(
    protected SuggestSettings $settings,
    protected ClientInterface $httpClient,
    protected StateInterface $state,
    protected TimeInterface $time,
    protected CacheTagsInvalidatorInterface $invalidator,
    protected LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * The saved state (status, fetched, tried, blocked_until, terms).
   */
  public function last(): array {
    $last = $this->state->get(self::STATE, []);
    return is_array($last) ? $last : [];
  }

  /**
   * TRUE when the popular-search entries are all set.
   */
  public function configured(): bool {
    return $this->settings->popular() !== NULL;
  }

  /**
   * "Endpoint responds": entries set, latest fetch ok and under 7 days old.
   */
  public function available(): bool {
    $last = $this->last();
    return $this->configured()
      && ($last['status'] ?? '') === 'ok'
      && (int) ($last['fetched'] ?? 0) >= $this->time->getRequestTime() - self::STALE;
  }

  /**
   * The SearchStax terms with their view counts, most viewed first.
   *
   * @return array<int, array{term: string, count: int}>
   *   Terms; empty when unavailable.
   */
  public function terms(): array {
    if (!$this->available()) {
      return [];
    }
    return array_values(array_filter((array) ($this->last()['terms'] ?? []), 'is_array'));
  }

  /**
   * Nightly refresh from cron (about once a day).
   */
  public function cron(): bool {
    $tried = (int) ($this->last()['tried'] ?? 0);
    if ($this->time->getRequestTime() - $tried < self::CRON_GAP) {
      return FALSE;
    }
    return $this->refresh();
  }

  /**
   * Calls the Popular Search API (max one call an hour) and saves the list.
   *
   * @return bool
   *   TRUE when a call was made and the list was saved as ok.
   */
  public function refresh(): bool {
    $entries = $this->settings->popular();
    if ($entries === NULL) {
      return FALSE;
    }
    $now = $this->time->getRequestTime();
    $last = $this->last();
    if ($now < (int) ($last['blocked_until'] ?? 0) || $now - (int) ($last['tried'] ?? 0) < self::MIN_GAP) {
      return FALSE;
    }
    $new = ['tried' => $now, 'blocked_until' => 0];
    try {
      $response = $this->httpClient->request('GET', static::requestUrl($entries['url'], $entries['app_id']), [
        RequestOptions::HEADERS => [
          // The Discovery key alone. With "Token" SearchStax refuses it.
          'Authorization' => $entries['key'],
          'Accept' => 'application/json',
        ],
        RequestOptions::CONNECT_TIMEOUT => self::TIMEOUT,
        RequestOptions::TIMEOUT => self::TIMEOUT,
        RequestOptions::ALLOW_REDIRECTS => FALSE,
        RequestOptions::HTTP_ERRORS => TRUE,
      ]);
      $data = json_decode((string) $response->getBody(), TRUE);
      if (!is_array($data)) {
        throw new \UnexpectedValueException('Not JSON.');
      }
      // SearchStax also answers "200" when it refuses, such as "Lacks
      // Popular Search permission".
      if (($data['success'] ?? TRUE) === FALSE) {
        $new['blocked_until'] = $now + self::BLOCKED;
        throw new \UnexpectedValueException('Refused.');
      }
      $new += ['status' => 'ok', 'fetched' => $now, 'terms' => static::parse($data)];
    }
    catch (\Throwable $e) {
      $code = $e instanceof RequestException && $e->getResponse() ? $e->getResponse()->getStatusCode() : 0;
      if ($code === 401 || $code === 403) {
        $new['blocked_until'] = $now + self::BLOCKED;
      }
      $new += ['status' => 'failed', 'fetched' => (int) ($last['fetched'] ?? 0), 'terms' => []];
      $this->loggerFactory->get('meck_search_suggest')->warning('SearchStax popular searches could not be read (HTTP status @status). The SearchStax list on the Hero search page shows as unavailable.', [
        '@status' => $code ?: 'none',
      ]);
    }
    $this->state->set(self::STATE, $new);
    $this->invalidator->invalidateTags([SuggestSettings::TAG_POPULAR, self::HERO_TAG]);
    return $new['status'] === 'ok';
  }

  /**
   * The request URL: the app ID fills {app_id} when the URL has it, else it
   * is added as the app_id query parameter.
   */
  public static function requestUrl(string $url, string $app_id): string {
    foreach (['{app_id}', '{appId}', '{app}'] as $token) {
      if (str_contains($url, $token)) {
        return str_replace($token, rawurlencode($app_id), $url);
      }
    }
    return $url . (str_contains($url, '?') ? '&' : '?') . 'app_id=' . rawurlencode($app_id);
  }

  /**
   * Terms and view counts from a Popular Search API answer.
   *
   * Reads the first list of rows that have a term (term, query, keyword,
   * search_term or search) and a count (count, views, searches, total or
   * hits). Terms are plain text, at most 100 characters, merged
   * case-insensitively (counts added up), most viewed first, at most MAX.
   *
   * @return array<int, array{term: string, count: int}>
   *   Terms.
   */
  public static function parse(array $data): array {
    $rows = static::rows($data);
    $groups = [];
    foreach ($rows as $row) {
      $term = NULL;
      foreach (['term', 'query', 'keyword', 'search_term', 'searchTerm', 'search'] as $k) {
        if (isset($row[$k]) && is_scalar($row[$k])) {
          $term = (string) $row[$k];
          break;
        }
      }
      $count = 0;
      foreach (['count', 'views', 'searches', 'total', 'hits', 'search_count'] as $k) {
        if (isset($row[$k]) && is_numeric($row[$k])) {
          $count = max(0, (int) $row[$k]);
          break;
        }
      }
      $term = $term === NULL ? '' : html_entity_decode(strip_tags($term), ENT_QUOTES | ENT_HTML5, 'UTF-8');
      $term = mb_substr(Autosuggest::clean($term), 0, 100);
      if ($term === '') {
        continue;
      }
      $key = mb_strtolower($term);
      $groups[$key] ??= ['term' => $term, 'count' => 0];
      $groups[$key]['count'] += $count;
    }
    $out = array_values($groups);
    usort($out, static fn(array $a, array $b): int => [$b['count'], mb_strtolower($a['term'])] <=> [$a['count'], mb_strtolower($b['term'])]);
    return array_slice($out, 0, self::MAX);
  }

  /**
   * The first list of associative rows found in the answer (depth first).
   */
  protected static function rows(array $data, int $depth = 0): array {
    if ($depth > 4) {
      return [];
    }
    if (array_is_list($data) && $data !== [] && is_array($data[0])) {
      return array_filter($data, 'is_array');
    }
    foreach ($data as $value) {
      if (is_array($value)) {
        $rows = static::rows($value, $depth + 1);
        if ($rows !== []) {
          return $rows;
        }
      }
    }
    return [];
  }

}
