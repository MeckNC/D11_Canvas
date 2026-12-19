<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Core\Site\Settings;
use GuzzleHttp\ClientInterface;

/**
 * Read-only Acquia Optimize (formerly Monsido) API client.
 *
 * Settings, in the environment's secrets file (never in git):
 *
 * @code
 * $settings['meck_ai_optimize'] = [
 *   'token' => '...',              // API user token (Optimize > Admin > API users).
 *   'domain_id' => '12345',        // This site's domain in Optimize.
 *   'base_url' => 'https://app1.us.monsido.com/api',  // Optional; region.
 *   'max_tickets' => 100,          // Optional; per monthly run.
 * ];
 * @endcode
 *
 * Endpoints (Monsido API): /domains/{id}/links (status=dead),
 * /domains/{id}/links/{link}/pages, /domains/{id}/accessibility/checks
 * and /domains/{id}/accessibility/checks/{check}/pages, paged with page
 * and page_size.
 */
class Optimize {

  private const PAGE_SIZE = 100;

  /**
   * Most pages of results read per list (safety limit).
   */
  private const MAX_PAGES = 50;

  public function __construct(
    private readonly ClientInterface $httpClient,
  ) {}

  /**
   * Whether a token and domain are set.
   */
  public function configured(): bool {
    $s = Settings::get('meck_ai_optimize', []);
    return !empty($s['token']) && !empty($s['domain_id']);
  }

  /**
   * A setting.
   */
  public function setting(string $key, mixed $default = NULL): mixed {
    return Settings::get('meck_ai_optimize', [])[$key] ?? $default;
  }

  /**
   * Broken (dead) links in Optimize's last crawl.
   *
   * @return array<int, array>
   */
  public function deadLinks(): array {
    return $this->all('links', ['status' => 'dead', 'page_type' => 'html']);
  }

  /**
   * Pages a link is on.
   */
  public function linkPages(int|string $linkId): array {
    return $this->all("links/$linkId/pages");
  }

  /**
   * Accessibility checks with errors.
   */
  public function accessibilityChecks(): array {
    return array_values(array_filter($this->all('accessibility/checks', ['type' => 'error']), static function ($c) {
      $pages = $c['pages_count'] ?? $c['pages'] ?? $c['count'] ?? NULL;
      return $pages === NULL || (int) $pages > 0;
    }));
  }

  /**
   * Pages that fail an accessibility check.
   */
  public function checkPages(int|string $checkId): array {
    return $this->all("accessibility/checks/$checkId/pages");
  }

  /**
   * Every item of a paged list under the domain.
   */
  private function all(string $path, array $query = []): array {
    $items = [];
    for ($page = 1; $page <= self::MAX_PAGES; $page++) {
      $batch = $this->get($path, $query + ['page' => $page, 'page_size' => self::PAGE_SIZE]);
      $list = array_is_list($batch) ? $batch : ($batch['data'] ?? $batch['items'] ?? []);
      $items = array_merge($items, $list);
      if (count($list) < self::PAGE_SIZE) {
        break;
      }
    }
    return $items;
  }

  /**
   * One GET; returns decoded JSON or throws.
   */
  private function get(string $path, array $query): array {
    $base = rtrim((string) $this->setting('base_url', 'https://app1.us.monsido.com/api'), '/');
    $url = $base . '/domains/' . rawurlencode((string) $this->setting('domain_id')) . '/' . $path . '?' . http_build_query($query);
    $response = $this->httpClient->request('GET', $url, [
      'headers' => [
        'Authorization' => 'Bearer ' . $this->setting('token'),
        'Accept' => 'application/json',
      ],
      'timeout' => 30,
      'http_errors' => FALSE,
    ]);
    $code = $response->getStatusCode();
    if ($code >= 400) {
      throw new \RuntimeException("Acquia Optimize answered HTTP $code for $path");
    }
    $json = json_decode((string) $response->getBody(), TRUE);
    if (!is_array($json)) {
      throw new \RuntimeException("Acquia Optimize sent something that is not JSON for $path");
    }
    return $json;
  }

}
