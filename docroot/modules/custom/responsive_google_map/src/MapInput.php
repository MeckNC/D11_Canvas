<?php

declare(strict_types=1);

namespace Drupal\responsive_google_map;

use Drupal\Component\Utility\Html;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Parses and validates what an editor pastes into the map field.
 *
 * Accepted input:
 * - The "Embed a map" code from Google Maps (an <iframe> whose src is
 *   https://www.google.com/maps/embed?pb=...). Only the src is kept; every
 *   other part of the pasted HTML is discarded.
 * - A Google Maps link: google.com/maps/place/..., /maps/search/...,
 *   /maps/@lat,lng,zoom, /maps/dir/..., maps.google.com/maps?q=..., an embed
 *   URL, or a maps.app.goo.gl / goo.gl/maps share link (resolved once, when
 *   the form is saved, to the google.com link it redirects to).
 * - An address or place name (plain text).
 *
 * Nothing pasted is ever printed as-is: the renderer rebuilds the embed URL
 * from the parsed values (a validated "pb" string or a query).
 */
final class MapInput {

  /**
   * Schemes that are never Google Maps links (named in the error message).
   */
  private const OTHER_SCHEMES = [
    'javascript', 'vbscript', 'data', 'file', 'blob', 'about', 'ftp', 'mailto',
    'tel', 'geo', 'intent', 'comgooglemaps', 'filesystem', 'view-source',
  ];

  /**
   * Hosts allowed for Google Maps links and embed URLs.
   */
  public const HOSTS = ['google.com', 'www.google.com', 'maps.google.com'];

  /**
   * Hosts of Google Maps share links (short links that redirect to Maps).
   */
  public const SHORT_HOSTS = ['maps.app.goo.gl', 'goo.gl'];

  /**
   * Maximum length of pasted input (the embed code is about 600 characters).
   */
  public const MAX_INPUT = 6000;

  /**
   * Maximum length of a link (and of the normalized value that is stored).
   */
  public const MAX_URL = 2048;

  /**
   * Maximum length of an address or place name.
   */
  public const MAX_QUERY = 300;

  /**
   * Iframe attributes Google's embed code uses; they are accepted and dropped.
   */
  public const IFRAME_ATTRIBUTES = [
    'src',
    'width',
    'height',
    'style',
    'frameborder',
    'allowfullscreen',
    'loading',
    'referrerpolicy',
    'title',
    'allow',
    'class',
    'id',
    'tabindex',
    'aria-hidden',
    'aria-label',
    'name',
    'border',
    'marginheight',
    'marginwidth',
    'scrolling',
  ];

  /**
   * Parses map input.
   *
   * @param string $input
   *   What the editor entered.
   * @param callable|null $resolver
   *   Optional callable that takes a short share link (https://maps.app.goo.gl
   *   /...) and returns the URL it redirects to, or NULL. Only used while
   *   validating a form; stored values never contain short links.
   *
   * @return array
   *   Either ['error' => TranslatableMarkup] or a parsed map with the keys:
   *   - kind: 'pb' (Google embed code), 'mymap' (a map made in Google My
   *     Maps, with its number in 'mid') or 'query' (place, address or
   *     coordinates).
   *   - canonical: the normalized value to store (re-parsed when rendering).
   *   - pb: the validated pb string (kind 'pb').
   *   - query: place name, address or "lat,lng" (kind 'query').
   *   - name: place name, when known (from the link or the embed code).
   *   - lat, lng: coordinates as strings, when known.
   *   - zoom: zoom level from the link (0 when unknown).
   *   - from: 'embed_code', 'url', 'short_url' or 'text'.
   */
  public static function parse(string $input, ?callable $resolver = NULL): array {
    $input = trim($input);
    if ($input === '') {
      return self::error('Enter a Google Maps link, the "Embed a map" code from Google Maps, or an address.');
    }
    if (mb_strlen($input) > self::MAX_INPUT) {
      return self::error('The map input is too long. Paste only the Google Maps link or the embed code.');
    }
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $input) || !mb_check_encoding($input, 'UTF-8')) {
      return self::error('The map input contains characters that are not allowed.');
    }
    if (str_contains($input, '<') || str_contains($input, '>')) {
      return self::parseEmbedCode($input, $resolver);
    }
    if (preg_match('#^([a-z][a-z0-9+.\-]*):#i', $input, $m)) {
      $scheme = strtolower($m[1]);
      if ($scheme === 'http' || $scheme === 'https') {
        return self::parseUrl($input, $resolver);
      }
      $rest = substr($input, strlen($m[0]));
      if (str_starts_with($rest, '//') || in_array($scheme, self::OTHER_SCHEMES, TRUE)) {
        return self::error('Only https links to Google Maps can be used. Links starting with "@scheme:" are not allowed.', ['@scheme' => $scheme]);
      }
    }
    if (str_starts_with($input, '//')) {
      return self::parseUrl('https:' . $input, $resolver);
    }
    // A bare domain such as "www.google.com/maps/..." or "example.com/map".
    if (!preg_match('/\s/', $input) && preg_match('#^(?:[a-z0-9-]+\.)+[a-z]{2,}(?:[/?\#:]|$)#i', $input)) {
      return self::parseUrl('https://' . $input, $resolver);
    }
    return self::parseText($input);
  }

  /**
   * Parses an address or place name.
   */
  private static function parseText(string $input): array {
    $query = trim((string) preg_replace('/\s+/u', ' ', $input));
    if (mb_strlen($query) > self::MAX_QUERY) {
      return self::error('An address or place name can be at most @max characters. To show a specific map view, paste a Google Maps link or embed code instead.', ['@max' => self::MAX_QUERY]);
    }
    if (!preg_match('/[\p{L}\p{N}]/u', $query)) {
      return self::error('Enter an address or place name, a Google Maps link, or the embed code.');
    }
    return self::result('query', $query, ['query' => $query, 'from' => 'text']);
  }

  /**
   * Parses Google's "Embed a map" code: exactly one iframe, nothing else.
   */
  private static function parseEmbedCode(string $html, ?callable $resolver): array {
    $generic = 'Paste only the embed code from Google Maps (Share, then "Embed a map", then "Copy HTML"), a Google Maps link, or an address.';
    // Reject active content before parsing; DOMDocument would move or drop
    // some of it, and none of it is ever legitimate in a map embed.
    if (preg_match('#<\s*/?\s*(script|style|object|embed|applet|svg|math|link|meta|base|form|input|button|textarea|frame|frameset|img|video|audio|template|noscript)\b#i', $html)) {
      return self::error('The embed code contains HTML that is not allowed. ' . $generic);
    }
    $dom = Html::load($html);
    $iframes = [];
    $other = [];
    foreach ($dom->getElementsByTagName('*') as $el) {
      $tag = strtolower($el->nodeName);
      if (in_array($tag, ['html', 'head', 'body', 'meta'], TRUE)) {
        continue;
      }
      if ($tag === 'iframe') {
        $iframes[] = $el;
      }
      else {
        $other[] = $tag;
      }
    }
    if (count($iframes) !== 1 || $other) {
      return self::error('The embed code must be a single Google Maps iframe and nothing else. ' . $generic);
    }
    /** @var \DOMElement $iframe */
    $iframe = $iframes[0];
    $bad = [];
    foreach ($iframe->attributes as $attribute) {
      $name = strtolower($attribute->nodeName);
      if (!in_array($name, self::IFRAME_ATTRIBUTES, TRUE)) {
        $bad[] = $name;
      }
    }
    if ($bad) {
      return self::error('The embed code has attributes that are not allowed (@list). Paste the code exactly as Google Maps gives it.', ['@list' => implode(', ', array_slice($bad, 0, 5))]);
    }
    $src = trim($iframe->getAttribute('src'));
    if ($src === '') {
      return self::error('The embed code has no map address (src). ' . $generic);
    }
    $result = self::parseUrl(str_starts_with($src, '//') ? 'https:' . $src : $src, NULL, 1);
    if (!isset($result['error'])) {
      $result['from'] = 'embed_code';
    }
    return $result;
  }

  /**
   * Parses a link.
   */
  private static function parseUrl(string $url, ?callable $resolver, int $depth = 0): array {
    if (strlen($url) > self::MAX_URL) {
      return self::error('The link is too long (more than @max characters).', ['@max' => self::MAX_URL]);
    }
    if (preg_match('/[\s"\'<>\\\\`]/', $url)) {
      return self::error('The link contains spaces or characters that are not allowed. Paste a Google Maps link, the embed code, or an address.');
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
      return self::error('This is not a valid link. Paste a Google Maps link, the embed code, or an address.');
    }
    $scheme = strtolower($parts['scheme']);
    if ($scheme !== 'https' && $scheme !== 'http') {
      return self::error('Only https links to Google Maps can be used.');
    }
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
      return self::error('Links with a user name, password or port are not allowed.');
    }
    $host = strtolower(rtrim($parts['host'], '.'));
    $path = $parts['path'] ?? '/';
    $raw_query = $parts['query'] ?? '';

    if (in_array($host, self::SHORT_HOSTS, TRUE)) {
      return self::parseShortUrl($host, $path, $resolver, $depth);
    }
    if (!in_array($host, self::HOSTS, TRUE)) {
      return self::error('Only Google Maps links (google.com/maps, maps.google.com or maps.app.goo.gl) can be used. "@host" is not allowed.', ['@host' => mb_substr($host, 0, 80)]);
    }
    $is_maps_host = $host === 'maps.google.com';
    if (!preg_match('#^/maps(/|$)#', $path) && !($is_maps_host && ($path === '/' || $path === ''))) {
      return self::error('This Google link is not a Google Maps link. It must start with google.com/maps.');
    }

    $params = [];
    parse_str($raw_query, $params);
    $param = static fn(string $key): string => isset($params[$key]) && is_string($params[$key]) ? trim($params[$key]) : '';

    // The "Embed a map" code: /maps/embed?pb=...
    if (preg_match('#^/maps/embed/?$#', $path)) {
      if (!preg_match('/(?:^|&)pb=([^&]*)/', $raw_query, $m) || $m[1] === '') {
        return self::error('This Google Maps embed link has no map data (pb). Copy the embed code again from Google Maps.');
      }
      $pb = $m[1];
      if (strlen($pb) > self::MAX_URL - 40 || !preg_match('/^![0-9A-Za-z!._~%\-:+,*]+$/', $pb)) {
        return self::error('The Google Maps embed data (pb) is not valid. Copy the embed code again from Google Maps.');
      }
      $extra = ['pb' => $pb, 'from' => 'url'] + self::pbDetails($pb);
      return self::result('pb', 'https://www.google.com/maps/embed?pb=' . $pb, $extra);
    }

    // A map made in Google My Maps: /maps/d/embed?mid=... (or viewer, edit).
    if (preg_match('#^/maps/d/(?:u/\d+/)?(?:embed|viewer|edit|view)/?$#', $path)) {
      if (!preg_match('/^[A-Za-z0-9_.-]{10,100}$/', $param('mid'))) {
        return self::error('This Google My Maps link has no map number (mid). In My Maps, use Share or "Embed on my site" and copy it again.');
      }
      return self::result('mymap', 'https://www.google.com/maps/d/embed?mid=' . $param('mid'), ['mid' => $param('mid'), 'from' => 'url']);
    }

    // Maps Embed API URLs (someone else's key is never kept).
    if (preg_match('#^/maps/embed/v1/(place|search|view|directions|streetview)/?$#', $path, $m)) {
      $query = match ($m[1]) {
        'directions' => $param('destination'),
        'view', 'streetview' => $param('center') ?: $param('location'),
        default => $param('q'),
      };
      return self::queryResult($query, '', (int) $param('zoom'));
    }

    $name = '';
    $lat = $lng = '';
    $zoom = 0;
    if (preg_match('#@(-?\d{1,2}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)(?:,(\d{1,2}(?:\.\d+)?)z)?#', $path, $m)) {
      [$lat, $lng] = [$m[1], $m[2]];
      $zoom = isset($m[3]) ? (int) $m[3] : 0;
    }
    $segments = array_values(array_filter(explode('/', $path), static fn(string $s): bool => $s !== ''));
    $decode = static fn(string $s): string => trim((string) preg_replace('/\s+/u', ' ', urldecode($s)));
    if (($segments[1] ?? '') === 'place' && isset($segments[2]) && !str_starts_with($segments[2], '@')) {
      $name = $decode($segments[2]);
    }
    elseif (($segments[1] ?? '') === 'search' && isset($segments[2]) && !str_starts_with($segments[2], '@')) {
      $name = $decode($segments[2]);
    }
    elseif (($segments[1] ?? '') === 'dir') {
      // The destination is the last stop: the last segment before "@..."
      // or "data=...".
      foreach (array_slice($segments, 2) as $segment) {
        if (str_starts_with($segment, '@') || str_starts_with($segment, 'data=') || str_starts_with($segment, 'am=')) {
          break;
        }
        $name = $decode($segment);
      }
      $name = $param('destination') ?: $name;
    }
    $query = $param('q') ?: $param('query') ?: $param('daddr') ?: $param('destination') ?: $name;
    foreach (['center', 'll'] as $key) {
      if ($lat === '' && preg_match('/^(-?\d{1,2}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)$/', $param($key), $m)) {
        [$lat, $lng] = [$m[1], $m[2]];
      }
    }
    foreach (['zoom', 'z'] as $key) {
      if ($zoom === 0 && ctype_digit($param($key))) {
        $zoom = (int) $param($key);
      }
    }
    if ($query === '' && $lat !== '') {
      $query = $lat . ',' . $lng;
    }
    $result = self::queryResult($query, $name, $zoom, $lat, $lng);
    if (!isset($result['error'])) {
      $result['from'] = $depth > 0 ? 'short_url' : 'url';
    }
    return $result;
  }

  /**
   * Resolves and parses a maps.app.goo.gl or goo.gl/maps share link.
   */
  private static function parseShortUrl(string $host, string $path, ?callable $resolver, int $depth): array {
    $pattern = $host === 'goo.gl' ? '#^/maps/[A-Za-z0-9_-]{4,64}/?$#' : '#^/[A-Za-z0-9_-]{4,64}/?$#';
    if (!preg_match($pattern, $path)) {
      return self::error('This short link is not a Google Maps share link.');
    }
    if ($depth > 0 || $resolver === NULL) {
      return self::error('Short share links cannot be used here. Open the link in your browser and paste the full google.com/maps address instead.');
    }
    $target = $resolver('https://' . $host . rtrim($path, '/'));
    if (!is_string($target) || $target === '') {
      return self::error('The short link could not be looked up. Open it in your browser and copy the full address from the address bar, paste the embed code, or enter the address instead.');
    }
    $result = self::parseUrl($target, NULL, $depth + 1);
    if (isset($result['error'])) {
      return self::error('The short link does not lead to a Google Maps place. Paste the full google.com/maps link, the embed code, or an address instead.');
    }
    return $result;
  }

  /**
   * Builds a 'query' result, or an error when there is nothing to show.
   */
  private static function queryResult(string $query, string $name, int $zoom, string $lat = '', string $lng = ''): array {
    $query = trim((string) preg_replace('/\s+/u', ' ', $query));
    if ($query === '') {
      return self::error('This Google Maps link does not point to a place. In Google Maps, search for the place, then use Share and "Copy link", or paste the embed code.');
    }
    if (mb_strlen($query) > self::MAX_QUERY || preg_match('/[\x00-\x1F\x7F<>]/', $query)) {
      return self::error('The place in this Google Maps link is not valid.');
    }
    $canonical = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($query);
    if ($lat !== '' && $query !== $lat . ',' . $lng) {
      $canonical .= '&center=' . rawurlencode($lat . ',' . $lng);
    }
    if ($zoom > 0) {
      $canonical .= '&zoom=' . min($zoom, 21);
    }
    return self::result('query', $canonical, [
      'query' => $query,
      'name' => $name,
      'lat' => $lat,
      'lng' => $lng,
      'zoom' => min(max($zoom, 0), 21),
    ]);
  }

  /**
   * Reads the place name and coordinates from an embed "pb" string.
   */
  public static function pbDetails(string $pb): array {
    $details = ['name' => '', 'lat' => '', 'lng' => ''];
    // The place name follows the place's feature ID: !1s0x...:0x...!2sName.
    if (preg_match('/!1s0x[0-9a-f]+(?:%3A|:)0x[0-9a-f]+!2s([^!]+)/i', $pb, $m)) {
      $name = trim((string) preg_replace('/\s+/u', ' ', rawurldecode(str_replace('+', ' ', $m[1]))));
      if (mb_check_encoding($name, 'UTF-8') && !preg_match('/[\x00-\x1F\x7F<>]/', $name) && mb_strlen($name) <= self::MAX_QUERY) {
        $details['name'] = $name;
      }
    }
    // Search-style embeds (/maps/embed?pb=!1m2!2m1!1sQuery).
    elseif (preg_match('/^!1m2!2m1!1s([^!]+)/', $pb, $m)) {
      $name = trim(rawurldecode(str_replace('+', ' ', $m[1])));
      if (mb_check_encoding($name, 'UTF-8') && !preg_match('/[\x00-\x1F\x7F<>]/', $name) && mb_strlen($name) <= self::MAX_QUERY) {
        $details['name'] = $name;
      }
    }
    if (preg_match('/!2d(-?\d{1,3}(?:\.\d+)?)!3d(-?\d{1,2}(?:\.\d+)?)/', $pb, $m)) {
      $details['lng'] = $m[1];
      $details['lat'] = $m[2];
    }
    return $details;
  }

  /**
   * Builds a successful result.
   */
  private static function result(string $kind, string $canonical, array $extra): array {
    return $extra + [
      'kind' => $kind,
      'canonical' => $canonical,
      'pb' => '',
      'mid' => '',
      'query' => '',
      'name' => '',
      'lat' => '',
      'lng' => '',
      'zoom' => 0,
      'from' => 'url',
    ];
  }

  /**
   * Builds an error result.
   */
  private static function error(string $message, array $args = []): array {
    // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
    return ['error' => new TranslatableMarkup($message, $args)];
  }

}
