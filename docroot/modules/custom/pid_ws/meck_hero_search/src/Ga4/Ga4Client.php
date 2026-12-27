<?php

declare(strict_types=1);

namespace Drupal\meck_hero_search\Ga4;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Site\Settings;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Drupal\meck_hero_search\Suggestion\SuggestionStore;

/**
 * GA4 Data API runReport for site-search terms (read only).
 *
 * Signs a service-account JWT (RS256, analytics.readonly scope), trades it
 * for a short-lived access token (kept in memory for this request only) and
 * calls properties/{id}:runReport with dimension searchTerm, metric
 * eventCount, filter eventName = view_search_results. Errors come back as
 * Ga4Exception in plain words; nothing here logs or returns the key.
 */
final class Ga4Client {

  public const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';
  public const TOKEN_URI = 'https://oauth2.googleapis.com/token';
  public const API = 'https://analyticsdata.googleapis.com/v1beta';

  /**
   * Access token for this request only, keyed by client e-mail.
   *
   * @var array<string, string>
   */
  protected array $tokens = [];

  public function __construct(
    protected ClientInterface $http,
    protected TimeInterface $time,
  ) {}

  /**
   * Google endpoints. Test sandboxes may point these at a mock server.
   *
   * Settings.php: $settings['meck_hero_search']['ga4_endpoints'] =
   * ['token' => ..., 'api' => ...]. Unset on real sites.
   */
  protected function endpoints(): array {
    $all = Settings::get('meck_hero_search', []);
    $e = is_array($all) && is_array($all['ga4_endpoints'] ?? NULL) ? $all['ga4_endpoints'] : [];
    return [
      'token' => (string) ($e['token'] ?? self::TOKEN_URI),
      'api' => rtrim((string) ($e['api'] ?? self::API), '/'),
    ];
  }

  /**
   * The runReport request body.
   */
  public static function body(int $days, int $limit, array $hosts = []): array {
    $event = [
      'filter' => [
        'fieldName' => 'eventName',
        'stringFilter' => ['matchType' => 'EXACT', 'value' => 'view_search_results'],
      ],
    ];
    // 1.5.0: "Search terms from" an address list (Meck Search page).
    $filter = $hosts === [] ? $event : [
      'andGroup' => [
        'expressions' => [
          $event,
          [
            'filter' => [
              'fieldName' => 'hostName',
              'inListFilter' => ['values' => array_values($hosts), 'caseSensitive' => FALSE],
            ],
          ],
        ],
      ],
    ];
    return [
      'dateRanges' => [Ga4Range::dateRange($days)],
      'dimensions' => [['name' => 'searchTerm']],
      'metrics' => [['name' => 'eventCount']],
      'dimensionFilter' => $filter,
      'orderBys' => [['metric' => ['metricName' => 'eventCount'], 'desc' => TRUE]],
      'limit' => (string) $limit,
    ];
  }

  /**
   * Top site-search terms for the last $days days, duplicates merged.
   *
   * @param array{client_email: string, private_key: string} $key
   *   From Ga4Credentials::get() or ::parse().
   * @param string $property
   *   GA4 property ID.
   * @param int $days
   *   Days back, 1 to 730.
   * @param int $limit
   *   Terms to return after merging (Google is asked for more, so merging
   *   "Jobs" and "jobs" still leaves $limit terms).
   *
   * @return array{terms: array<int, array{term: string, count: int}>, rows: int}
   *   Merged terms, most searched first, and the raw row count.
   *
   * @throws \Drupal\meck_hero_search\Ga4\Ga4Exception
   *   With a plain-language message.
   */
  public function topTerms(array $key, string $property, int $days, int $limit = 25, array $hosts = []): array {
    if (!Ga4Settings::validProperty($property)) {
      throw new Ga4Exception('The Property ID must be the GA4 property number (6 to 12 digits), for example 307552172.');
    }
    $token = $this->token($key);
    $url = $this->endpoints()['api'] . '/properties/' . $property . ':runReport';
    $ask = min(1000, max(100, $limit * 4));
    try {
      $response = $this->http->request('POST', $url, [
        'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
        'json' => self::body($days, $ask, $hosts),
        'timeout' => 20,
        'http_errors' => TRUE,
      ]);
    }
    catch (\Throwable $e) {
      throw $this->plain($e, 'api', $property, $key);
    }
    $data = json_decode((string) $response->getBody(), TRUE);
    if (!is_array($data)) {
      throw new Ga4Exception('Google Analytics sent back something that is not a report. Try again later.');
    }
    $rows = [];
    foreach ((array) ($data['rows'] ?? []) as $row) {
      $term = (string) ($row['dimensionValues'][0]['value'] ?? '');
      if ($term === '' || $term === '(not set)' || $term === '(other)') {
        continue;
      }
      $rows[] = ['term' => $term, 'count' => (int) ($row['metricValues'][0]['value'] ?? 0)];
    }
    return [
      'terms' => array_slice(SuggestionStore::merge($rows), 0, $limit),
      'rows' => (int) ($data['rowCount'] ?? count($rows)),
    ];
  }

  /**
   * The runReport body for page views by host and path (1.7.0).
   */
  public static function pagesBody(int $days, int $limit, array $hosts): array {
    $filter = [
      'filter' => [
        'fieldName' => 'hostName',
        'inListFilter' => ['values' => array_values($hosts), 'caseSensitive' => FALSE],
      ],
    ];
    return [
      'dateRanges' => [Ga4Range::dateRange($days)],
      'dimensions' => [['name' => 'hostName'], ['name' => 'pagePath']],
      'metrics' => [['name' => 'screenPageViews']],
      'dimensionFilter' => $filter,
      'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => TRUE]],
      'limit' => (string) $limit,
    ];
  }

  /**
   * The pages body limited to one content type (1.8.0).
   *
   * Uses the event-scoped custom dimension "contentType", which the Meck
   * dataLayer module (meck_datalayer) pushes on every node page and GTM
   * forwards to GA4 (registered in GA4 as customEvent:contentType).
   */
  public static function typedPagesBody(int $days, int $limit, array $hosts, string $content_type): array {
    $body = self::pagesBody($days, $limit, $hosts);
    $body['dimensionFilter'] = [
      'andGroup' => [
        'expressions' => [
          $body['dimensionFilter'],
          ['filter' => ['fieldName' => 'customEvent:contentType', 'stringFilter' => ['matchType' => 'EXACT', 'value' => $content_type]]],
        ],
      ],
    ];
    return $body;
  }

  /**
   * Most-viewed pages of one content type on the given sites (1.8.0).
   *
   * Same as topPages(), filtered on the dataLayer contentType (for example
   * meck_park). Throws when the property has no contentType dimension yet;
   * callers fall back to topPages().
   *
   * @return array<int, array{host: string, path: string, views: int}>
   *   Most viewed first.
   */
  public function topPagesOfType(array $key, string $property, int $days, array $hosts, string $content_type, int $limit = 2000): array {
    $this->typedBody = self::typedPagesBody(max(1, min(730, $days)), max(10, min(10000, $limit)), array_values(array_filter(array_map('strtolower', $hosts))), $content_type);
    try {
      return $this->topPages($key, $property, $days, $hosts, $limit);
    }
    finally {
      $this->typedBody = NULL;
    }
  }

  /**
   * A typed body for the next topPages() request (topPagesOfType()).
   */
  protected ?array $typedBody = NULL;

  /**
   * Most-viewed pages on the given sites (1.7.0).
   *
   * For "Popular parks" and the like: Meck Listing Filter matches these
   * paths to its listings. Read on a daily schedule, never per visit.
   *
   * @param array{client_email: string, private_key: string} $key
   *   From Ga4Credentials::get().
   * @param string $property
   *   GA4 property ID.
   * @param int $days
   *   Days back, 1 to 730.
   * @param string[] $hosts
   *   Host names to include (at least one).
   * @param int $limit
   *   Rows to ask for (up to 10000).
   *
   * @return array<int, array{host: string, path: string, views: int}>
   *   Most viewed first; paths without the query string.
   *
   * @throws \Drupal\meck_hero_search\Ga4\Ga4Exception
   *   With a plain-language message.
   */
  public function topPages(array $key, string $property, int $days, array $hosts, int $limit = 2000): array {
    if (!Ga4Settings::validProperty($property)) {
      throw new Ga4Exception('The Property ID must be the GA4 property number (6 to 12 digits), for example 307552172.');
    }
    $hosts = array_values(array_filter(array_map('strtolower', $hosts)));
    if (!$hosts) {
      throw new Ga4Exception('No site address to ask Google Analytics about.');
    }
    $token = $this->token($key);
    $url = $this->endpoints()['api'] . '/properties/' . $property . ':runReport';
    try {
      $response = $this->http->request('POST', $url, [
        'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
        'json' => $this->typedBody ?? self::pagesBody(max(1, min(730, $days)), max(10, min(10000, $limit)), $hosts),
        'timeout' => 20,
        'http_errors' => TRUE,
      ]);
    }
    catch (\Throwable $e) {
      throw $this->plain($e, 'api', $property, $key);
    }
    $data = json_decode((string) $response->getBody(), TRUE);
    if (!is_array($data)) {
      throw new Ga4Exception('Google Analytics sent back something that is not a report. Try again later.');
    }
    $views = [];
    foreach ((array) ($data['rows'] ?? []) as $row) {
      $host = strtolower((string) ($row['dimensionValues'][0]['value'] ?? ''));
      $path = (string) ($row['dimensionValues'][1]['value'] ?? '');
      $path = '/' . trim((string) strtok($path, '?#'), '/');
      if ($host === '' || $path === '' || $host === '(not set)') {
        continue;
      }
      $id = $host . $path;
      $views[$id] = [
        'host' => $host,
        'path' => $path,
        'views' => ($views[$id]['views'] ?? 0) + (int) ($row['metricValues'][0]['value'] ?? 0),
      ];
    }
    $views = array_values($views);
    usort($views, static fn(array $a, array $b): int => $b['views'] <=> $a['views']);
    return $views;
  }

  /**
   * Any runReport request (1.15.5, for the A11 analytics agent). Totals only.
   *
   * @param array{client_email: string, private_key: string} $key
   *   From Ga4Credentials::get().
   * @param string $property
   *   GA4 property ID.
   * @param array $body
   *   The runReport body.
   *
   * @return array<int, array{dimensions: string[], metrics: float[]}>
   *   The rows. With named date ranges, the last dimension is the name.
   *
   * @throws \Drupal\meck_hero_search\Ga4\Ga4Exception
   *   With a plain-language message.
   */
  public function report(array $key, string $property, array $body): array {
    if (!Ga4Settings::validProperty($property)) {
      throw new Ga4Exception('The Property ID must be the GA4 property number (6 to 12 digits), for example 307552172.');
    }
    $token = $this->token($key);
    try {
      $response = $this->http->request('POST', $this->endpoints()['api'] . '/properties/' . $property . ':runReport', [
        'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
        'json' => $body,
        'timeout' => 30,
        'http_errors' => TRUE,
      ]);
    }
    catch (\Throwable $e) {
      throw $this->plain($e, 'api', $property, $key);
    }
    $data = json_decode((string) $response->getBody(), TRUE);
    if (!is_array($data)) {
      throw new Ga4Exception('Google Analytics sent back something that is not a report. Try again later.');
    }
    return array_map(static fn(array $row): array => [
      'dimensions' => array_map(static fn($d): string => (string) ($d['value'] ?? ''), (array) ($row['dimensionValues'] ?? [])),
      'metrics' => array_map(static fn($m): float => (float) ($m['value'] ?? 0), (array) ($row['metricValues'] ?? [])),
    ], (array) ($data['rows'] ?? []));
  }

  /**
   * A signed JWT assertion for the token endpoint.
   */
  public function assertion(array $key, string $aud): string {
    $now = $this->time->getCurrentTime();
    $b64 = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $head = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = $b64((string) json_encode([
      'iss' => $key['client_email'],
      'scope' => self::SCOPE,
      'aud' => $aud,
      'iat' => $now,
      'exp' => $now + 3600,
    ]));
    $signature = '';
    if (!openssl_sign($head . '.' . $claims, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
      while (openssl_error_string() !== FALSE) {
        // Not shown or logged.
      }
      throw new Ga4Exception('The key could not sign the request. Paste the whole JSON key file again.');
    }
    return $head . '.' . $claims . '.' . $b64($signature);
  }

  /**
   * Access token (memory only).
   */
  protected function token(array $key): string {
    if (isset($this->tokens[$key['client_email']])) {
      return $this->tokens[$key['client_email']];
    }
    $uri = $this->endpoints()['token'];
    try {
      $response = $this->http->request('POST', $uri, [
        'form_params' => [
          'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
          'assertion' => $this->assertion($key, self::TOKEN_URI),
        ],
        'timeout' => 20,
        'http_errors' => TRUE,
      ]);
    }
    catch (Ga4Exception $e) {
      throw $e;
    }
    catch (\Throwable $e) {
      throw $this->plain($e, 'token', '', $key);
    }
    $data = json_decode((string) $response->getBody(), TRUE);
    $token = is_array($data) ? (string) ($data['access_token'] ?? '') : '';
    if ($token === '') {
      throw new Ga4Exception('Google did not send an access token. Try again later.');
    }
    return $this->tokens[$key['client_email']] = $token;
  }

  /**
   * Turns an HTTP problem into plain words (no key, no full e-mail).
   */
  protected function plain(\Throwable $e, string $step, string $property, array $key): Ga4Exception {
    if ($e instanceof ConnectException || ($e instanceof RequestException && !$e->hasResponse())) {
      return new Ga4Exception('Could not reach Google (' . $this->clean(substr($e->getMessage(), 0, 160), $key) . '). Check the server\'s internet access and try again.');
    }
    $code = 0;
    $status = '';
    $message = '';
    if ($e instanceof RequestException && $e->getResponse()) {
      $code = $e->getResponse()->getStatusCode();
      $data = json_decode((string) $e->getResponse()->getBody(), TRUE);
      if (is_array($data)) {
        if (is_array($data['error'] ?? NULL)) {
          $status = (string) ($data['error']['status'] ?? '');
          $message = (string) ($data['error']['message'] ?? '');
        }
        else {
          $status = (string) ($data['error'] ?? '');
          $message = (string) ($data['error_description'] ?? '');
        }
      }
    }
    $google = trim($status . ($message !== '' ? ': ' . $message : ''));
    $google = $google === '' ? 'HTTP ' . $code : $this->clean($google, $key);
    if ($step === 'token') {
      if (in_array($status, ['invalid_grant', 'invalid_client', 'unauthorized_client'], TRUE)) {
        return new Ga4Exception('Google did not accept the key (' . $google . '). The key may have been deleted or replaced in Google Cloud. Create a new JSON key for the service account and paste it again.');
      }
      return new Ga4Exception('Google would not sign in with the key (' . $google . ').');
    }
    return match (TRUE) {
      $code === 401 || $status === 'UNAUTHENTICATED' => new Ga4Exception('Google Analytics did not accept the sign-in (' . $google . '). Paste the key again.'),
      $code === 403 || $status === 'PERMISSION_DENIED' => new Ga4Exception('Google Analytics refused access to property ' . $property . ' (' . $google . '). In GA4 Admin > Property access management, add the service account as a Viewer, or check the Property ID.'),
      $code === 404 || $code === 400 || $status === 'INVALID_ARGUMENT' || $status === 'NOT_FOUND' => new Ga4Exception('Google Analytics could not run the report for property ' . $property . ' (' . $google . '). Check the Property ID.'),
      $code === 429 || $status === 'RESOURCE_EXHAUSTED' => new Ga4Exception('Google Analytics quota is used up for now (' . $google . '). Try again in an hour.'),
      default => new Ga4Exception('Google Analytics returned an error (' . $google . '). Try again later.'),
    };
  }

  /**
   * Removes the e-mail and anything key-like from Google's text.
   */
  protected function clean(string $text, array $key): string {
    $text = str_replace((string) ($key['client_email'] ?? "\0"), 'the service account', $text);
    $text = (string) preg_replace('/-----BEGIN[^-]*-----.*?(-----END[^-]*-----|$)/s', '[key removed]', $text);
    $text = (string) preg_replace('/[A-Za-z0-9+\/_=-]{120,}/', '[removed]', $text);
    return mb_substr(trim($text), 0, 300);
  }

}
