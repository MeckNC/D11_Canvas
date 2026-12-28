<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Core\Path\PathValidatorInterface;
use GuzzleHttp\ClientInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Checks one link and finds evidence for a replacement (A10).
 *
 * Deterministic: the scanner, never a model, decides a link is broken
 * (v3.1: "Do not let the model invent link failures"). A replacement is
 * only offered with evidence: a chain of permanent redirects (301/308) that
 * ends on a working page on the same site, or a Drupal redirect already set
 * up for an internal path. Otherwise there is no replacement.
 */
final class LinkChecker {

  /**
   * Per-run cache: URL => result.
   */
  private array $seen = [];

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly PathValidatorInterface $pathValidator,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * Whether a link is one to check at all.
   */
  public static function checkable(string $href): bool {
    $href = trim($href);
    return $href !== '' && !str_starts_with($href, '#')
      && !preg_match('#^(mailto|tel|sms|javascript|data|about|blob):#i', $href);
  }

  /**
   * Checks a link found on a page.
   *
   * @param string $href
   *   The href as written.
   * @param string $pageUrl
   *   The page it is on (to resolve relative links).
   *
   * @return array{url: string, internal: bool, status: string, code: int, error: string, chain: array, replacement: string, evidence: string}
   *   status: ok, redirect, broken or error.
   */
  public function check(string $href, string $pageUrl): array {
    $url = $this->absolute(trim($href), $pageUrl);
    if (isset($this->seen[$url])) {
      return $this->seen[$url];
    }
    $result = $this->isInternal($url) ? $this->internal($url) : $this->external($url);
    return $this->seen[$url] = $result;
  }

  /**
   * An internal link: the router, then Drupal redirects.
   */
  private function internal(string $url): array {
    $parts = parse_url($url);
    $path = ($parts['path'] ?? '/') ?: '/';
    $out = $this->blank($url, TRUE);
    // Language prefixes (/es/...) are handled by the path validator.
    if ($this->pathValidator->getUrlIfValidWithoutAccessCheck($path . (isset($parts['query']) ? '?' . $parts['query'] : ''))) {
      $out['status'] = 'ok';
      $out['code'] = 200;
      return $out;
    }
    // PDFs, photos and other files are served by the web server and have no
    // Drupal route, so the router says nothing about them.
    if ($this->isFile($path)) {
      $out['status'] = 'ok';
      $out['code'] = 200;
      return $out;
    }
    $out['status'] = 'broken';
    $out['code'] = 404;
    $out['error'] = 'No page at this address on this site';
    if (\Drupal::hasService('redirect.repository')) {
      try {
        $redirect = \Drupal::service('redirect.repository')->findMatchingRedirect(ltrim($path, '/'), [], \Drupal::languageManager()->getDefaultLanguage()->getId());
        if ($redirect) {
          $target = $redirect->getRedirectUrl()->setAbsolute(FALSE)->toString();
          $target = is_object($target) ? $target->getGeneratedUrl() : (string) $target;
          if ($target !== '' && $this->pathValidator->getUrlIfValidWithoutAccessCheck($target)) {
            $out['replacement'] = $target;
            $out['evidence'] = sprintf('Drupal redirect %d on this site sends %s to %s (%d).', $redirect->id(), $path, $target, $redirect->getStatusCode());
          }
        }
      }
      catch (\Throwable) {
      }
    }
    return $out;
  }

  /**
   * Whether a path is a file in the web root, such as a PDF or a photo.
   */
  private function isFile(string $path): bool {
    $path = rawurldecode($path);
    $base = rtrim(base_path(), '/');
    if ($base !== '' && str_starts_with($path, $base . '/')) {
      $path = substr($path, strlen($base));
    }
    return !str_contains($path, "\0") && !in_array('..', explode('/', $path), TRUE)
      && is_file(\Drupal::root() . $path);
  }

  /**
   * An external link: HEAD (GET when refused), redirects followed by hand.
   */
  private function external(string $url): array {
    $out = $this->blank($url, FALSE);
    $current = $url;
    $permanent = TRUE;
    for ($hop = 0; $hop < 6; $hop++) {
      [$code, $location, $error] = $this->request($current);
      $out['chain'][] = ['url' => $current, 'code' => $code];
      if ($code === 0) {
        $out['status'] = 'error';
        $out['error'] = $error ?: 'No response';
        return $out;
      }
      if ($code >= 300 && $code < 400 && $location !== '') {
        $permanent = $permanent && in_array($code, [301, 308], TRUE);
        $current = $this->absolute($location, $current);
        continue;
      }
      $out['code'] = $code;
      if ($code >= 200 && $code < 300) {
        if ($hop === 0) {
          $out['status'] = 'ok';
          return $out;
        }
        $out['status'] = 'redirect';
        if ($permanent && $this->sameSite($url, $current)) {
          $out['replacement'] = $current;
          $out['evidence'] = sprintf('%s answers with a permanent redirect (%s) to %s, which works (%d).',
            $url, implode(' → ', array_map(static fn($h) => $h['code'], array_slice($out['chain'], 0, -1))), $current, $code);
        }
        else {
          $out['evidence'] = sprintf('Redirects to %s (%s); not used as a fix: %s.', $current, $permanent ? 'permanent' : 'temporary',
            $permanent ? 'it leaves the original site' : 'the redirect is temporary');
        }
        return $out;
      }
      // Some online forms are apps that answer 404 to every address and then
      // show the page in the browser (marriage certificates, seen Dec. 28,
      // 2026). A program cannot tell, so they are not called broken.
      if ($code === 404 && $this->isApp($current)) {
        $out['status'] = 'ok';
        return $out;
      }
      // 401/403: the page exists but needs a sign-in or blocks robots.
      $out['status'] = in_array($code, [401, 403, 429], TRUE) ? 'ok' : (in_array($code, [404, 410], TRUE) ? 'broken' : 'error');
      $out['error'] = $out['status'] === 'ok' ? '' : "HTTP $code";
      return $out;
    }
    $out['status'] = 'error';
    $out['error'] = 'Too many redirects';
    return $out;
  }

  /**
   * Whether an address opens an app that needs JavaScript to show anything.
   */
  private function isApp(string $url): bool {
    try {
      $html = $this->httpClient->request('GET', $url, ['http_errors' => FALSE, 'timeout' => 15, 'connect_timeout' => 8, 'stream' => TRUE])->getBody()->read(60000);
    }
    catch (\Throwable) {
      return FALSE;
    }
    return self::looksLikeApp($html);
  }

  /**
   * A page with an empty place for an app, and no words of its own.
   */
  public static function looksLikeApp(string $html): bool {
    if (!preg_match('~<(?:div|main|app-root)\b[^>]*(?:\bid=["\']?(?:root|app|__next|main)["\' >])|<app-root\b|enable JavaScript to run this app~i', $html)) {
      return FALSE;
    }
    $words = strip_tags((string) preg_replace('~<(script|style|noscript|head)\b.*?</\1>~is', ' ', $html));
    return mb_strlen(trim((string) preg_replace('/\s+/', ' ', $words))) < 60;
  }

  /**
   * One request, retried once on timeouts and server errors.
   *
   * @return array{0: int, 1: string, 2: string}
   *   Status code (0 when none), Location header, error.
   */
  private function request(string $url): array {
    $error = '';
    foreach (['HEAD', 'GET', 'GET'] as $i => $method) {
      try {
        $response = $this->httpClient->request($method, $url, [
          'allow_redirects' => FALSE,
          'http_errors' => FALSE,
          'timeout' => 15,
          'connect_timeout' => 8,
          'headers' => ['User-Agent' => 'Mozilla/5.0 (compatible; MecklenburgCounty-LinkCheck/1.0; +https://www.mecknc.gov)'],
          'stream' => $method === 'GET',
        ]);
        $code = $response->getStatusCode();
        // Servers that refuse HEAD, or a server error worth one more try.
        if (($method === 'HEAD' && in_array($code, [403, 404, 405, 501], TRUE)) || ($code >= 500 && $i < 2)) {
          if ($code >= 500 && $i === 1) {
            usleep(1500000);
          }
          continue;
        }
        return [$code, $response->getHeaderLine('Location'), ''];
      }
      catch (\Throwable $e) {
        $error = mb_strimwidth($e->getMessage(), 0, 200, '…');
        if ($i === 1) {
          usleep(1500000);
        }
      }
    }
    return [isset($code) ? $code : 0, '', $error];
  }

  /**
   * Whether two URLs are on the same site (www and http/https ignored; any
   * two mecknc.gov sites count as the same).
   */
  public static function sameSite(string $a, string $b): bool {
    $host = static fn(string $u) => preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST)));
    [$ha, $hb] = [$host($a), $host($b)];
    $county = static fn(string $h) => $h === 'mecknc.gov' || str_ends_with($h, '.mecknc.gov');
    return $ha !== '' && ($ha === $hb || ($county($ha) && $county($hb)));
  }

  /**
   * An absolute URL for an href on a page.
   */
  public function absolute(string $href, string $base): string {
    if (preg_match('#^https?://#i', $href)) {
      return $href;
    }
    if (str_starts_with($href, '//')) {
      return 'https:' . $href;
    }
    $b = parse_url($base) ?: [];
    $origin = ($b['scheme'] ?? 'https') . '://' . ($b['host'] ?? $this->host()) . (isset($b['port']) ? ':' . $b['port'] : '');
    if (str_starts_with($href, '/')) {
      return $origin . $href;
    }
    $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');
    return $origin . $dir . $href;
  }

  /**
   * Whether a URL is on this site.
   */
  public function isInternal(string $url): bool {
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    return $host === '' || $host === strtolower($this->host());
  }

  /**
   * This site's host name.
   */
  private function host(): string {
    $request = $this->requestStack->getCurrentRequest();
    $host = $request ? $request->getHost() : '';
    if ($host === '' || $host === 'default' || $host === 'localhost') {
      $base = (string) (getenv('DRUSH_OPTIONS_URI') ?: '');
      $host = (string) (parse_url($base, PHP_URL_HOST) ?: $host);
    }
    return $host;
  }

  /**
   * An empty result.
   */
  private function blank(string $url, bool $internal): array {
    return ['url' => $url, 'internal' => $internal, 'status' => '', 'code' => 0, 'error' => '', 'chain' => [], 'replacement' => '', 'evidence' => ''];
  }

}
