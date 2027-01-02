<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

use Drupal\Core\Site\Settings;

/**
 * Reads what scripts/fetch.sh copied from one live site.
 */
final class Source {

  /**
   * Paths that are not the same as the site's folder name.
   */
  private const PREFIX = ['parks' => 'parkandrec', 'hlc' => 'hl', 'county' => ''];

  private array $nodes = [];
  private array $media = [];
  private array $terms = [];
  private array $site = [];
  private array $mediaByUuid = [];
  private array $paths = [];
  private array $anchors = [];

  private function __construct(public readonly string $key, private readonly string $dir, public readonly string $host) {
    $all = '';
    foreach (file("$dir/export.txt", FILE_IGNORE_NEW_LINES) ?: [] as $line) {
      $json = (string) @gzinflate((string) base64_decode(substr($line, 3), TRUE));
      $d = json_decode($json, TRUE);
      if (!is_array($d)) {
        throw new \RuntimeException('A line of the export could not be read. Copy the site again.');
      }
      match ($d['kind']) {
        'node' => $this->nodes[(int) $d['nid']] = $d,
        'media' => $this->media[(int) $d['mid']] = $d,
        'term' => $this->terms[(int) $d['tid']] = $d,
        'site' => $this->site = $d,
        default => NULL,
      };
      if ($d['kind'] === 'node') {
        $all .= $json;
      }
      $ended = $d['kind'] === 'end';
    }
    if (empty($ended)) {
      throw new \RuntimeException('The export is not complete. Copy the site again.');
    }
    foreach ($this->media as $mid => $m) {
      $this->mediaByUuid[$m['uuid']] = $mid;
    }
    foreach ($this->nodes as $nid => $n) {
      $json = (string) json_encode($n);
      $fixed = Answers::typos($this->key, (int) $nid, $json);
      if ($fixed !== $json) {
        $this->nodes[$nid] = json_decode($fixed, TRUE);
      }
      // Some live titles start with a hidden zero-width character.
      $this->nodes[$nid]['title'] = trim((string) preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', (string) ($this->nodes[$nid]['title'] ?? '')));
      $this->nodes[$nid]['title'] = Answers::title($this->key, (int) $nid, $this->nodes[$nid]['title']);
      $this->paths[self::path($n['alias'])] = $nid;
      $this->paths["/node/$nid"] = $nid;
    }
    $front = self::path((string) ($this->site['front'] ?? ''));
    if (isset($this->paths[$front])) {
      $this->paths['/'] = $this->paths[$front];
    }
    preg_match_all('/#([A-Za-z][\w-]*)/', $all, $m);
    $this->anchors = array_fill_keys(array_map('strtolower', $m[1]), TRUE);
  }

  /**
   * The folder the copies are in, outside the site and the repository.
   */
  public static function folder(): string {
    return (string) Settings::get('meck_site_import_folder', '/home/ide/site-import');
  }

  /**
   * The sites copied so far.
   *
   * @return string[]
   *   Site keys, such as "bocc".
   */
  public static function sites(): array {
    return array_map(static fn(string $f): string => basename(dirname($f)), glob(self::folder() . '/*/export.txt') ?: []);
  }

  public static function load(string $key): self {
    $dir = self::folder() . "/$key";
    if (!preg_match('/^[a-z0-9]+$/', $key) || !is_file("$dir/export.txt")) {
      throw new \RuntimeException("Site \"$key\" has not been copied yet.");
    }
    return new self($key, $dir, trim((string) file_get_contents("$dir/host.txt")));
  }

  /**
   * The path the site's pages are under here, such as "/bocc".
   *
   * None when this is the site itself and not the sandbox, which holds all:
   * $settings['meck_site_import_own_site'] = 'bocc';
   */
  public function prefix(): string {
    if (Settings::get('meck_site_import_own_site') === $this->key) {
      return '';
    }
    $p = self::PREFIX[$this->key] ?? $this->key;
    return $p === '' ? '' : "/$p";
  }

  /**
   * The new address of one of the site's pages.
   */
  public function newPath(int $nid): string {
    $alias = (string) $this->nodes[$nid]['alias'];
    return $this->prefix() . '/' . ltrim($alias, '/');
  }

  public function nodes(): array {
    return $this->nodes;
  }

  public function node(int $nid): ?array {
    return $this->nodes[$nid] ?? NULL;
  }

  /**
   * The site's front page.
   */
  public function front(): ?array {
    return $this->nodes[$this->paths['/'] ?? 0] ?? NULL;
  }

  /**
   * A media item by its number or UUID.
   */
  public function media(int|string $id): ?array {
    return $this->media[is_int($id) || ctype_digit($id) ? (int) $id : ($this->mediaByUuid[$id] ?? 0)] ?? NULL;
  }

  /**
   * A media item by its public number in the DAM.
   */
  public function damMedia(string $external_id): ?array {
    foreach ($this->media as $m) {
      if (strtolower((string) ($m['fields']['acquia_dam_asset_id'][0]['external_id'] ?? '')) === $external_id) {
        return $m;
      }
    }
    return NULL;
  }

  public function term(int $tid): ?array {
    return $this->terms[$tid] ?? NULL;
  }

  /**
   * Whether some link on the site goes to this spot of a page.
   */
  public function isAnchor(string $id): bool {
    return isset($this->anchors[strtolower($id)]);
  }

  /**
   * A link as it should be here.
   *
   * @return array{0: string, 1: string}
   *   The address (empty: no link), and a note when it could not be matched to
   *   a page.
   */
  public function link(string $href): array {
    $url = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5));
    $url = (string) preg_replace('~^(internal:|base:)~', '', $url);
    if (preg_match('~^entity:node/(\d+)~', $url, $m)) {
      $url = "/node/$m[1]";
    }
    if ($url === '' || preg_match('~^(#|mailto:|tel:)~i', $url)) {
      return [preg_match('~^(mailto|tel):~i', $url) ? (string) preg_replace('/\s+/', '', str_replace('%20', '', $url)) : $url, ''];
    }
    if (preg_match('/^[\w.+-]+@[\w-]+\.[\w.-]+$/', $url)) {
      return ["mailto:$url", ''];
    }
    // "Email us" that only worked for people with Gmail.
    if (preg_match('~^https://mail\.google\.com/mail/.*[?&]to=([^&]+)~i', $url, $m)) {
      return ['mailto:' . rawurldecode($m[1]), ''];
    }
    if (str_starts_with($url, '//')) {
      $url = "https:$url";
    }
    if (!preg_match('~^(?:https?://([^/?#]+))?([^?#]*)([?#].*)?$~i', $url, $m)) {
      return [$url, 'This link is not complete'];
    }
    $host = strtolower($m[1]);
    $moved = Answers::moved($url);
    if ($moved !== NULL) {
      return $this->link($moved);
    }
    if (Answers::dead($url)) {
      return ['', ''];
    }
    if ($host !== '' && $host !== $this->host) {
      return [preg_replace('~^http://([a-z0-9.-]+\.)?mecknc\.gov~i', 'https://$1mecknc.gov', str_replace(' ', '%20', $url)), ''];
    }
    if ($host === '' && !str_starts_with($m[2], '/')) {
      return preg_match('~^[a-z0-9-]+(\.[a-z0-9-]+)+(/|$)~i', $m[2]) ? ["https://$url", ''] : [$url, 'This link is not complete'];
    }
    $nid = $this->paths[self::path(rawurldecode($m[2]))] ?? NULL;
    if ($nid !== NULL) {
      return [Answers::leave($this->key, (int) $nid) !== NULL ? '' : $this->newPath($nid) . ($m[3] ?? ''), ''];
    }
    $answer = Answers::link($this->key, self::path(rawurldecode($m[2])));
    if ($answer !== NULL) {
      return $answer === '' ? ['', ''] : $this->link($answer . ($m[3] ?? ''));
    }
    $full = "https://$this->host" . str_replace(' ', '%20', $m[2]) . ($m[3] ?? '');
    return [$full, "This link stays on the live site, because its page is not among the site's published pages"];
  }

  /**
   * A published page by the number or UUID in a saved link.
   */
  public function linkedNode(array $entity): ?int {
    $id = (int) ($entity['id'] ?? 0);
    return isset($this->nodes[$id]) ? $id : NULL;
  }

  /**
   * How to reach the person a page is about, from the page itself.
   *
   * @return array{email?: string, phone?: string, social?: array}
   *   As the Commissioner cards keep them.
   */
  public function contact(string $path): array {
    if ($path === '') {
      return [];
    }
    $prefix = $this->prefix();
    $path = $prefix !== '' && str_starts_with($path, "$prefix/") ? substr($path, strlen($prefix)) : $path;
    $nid = $this->paths[self::path(rawurldecode($path))] ?? NULL;
    $html = $nid !== NULL ? $this->html($nid) : NULL;
    if ($html === NULL) {
      return [];
    }
    $previous = libxml_use_internal_errors(TRUE);
    $dom = new \DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $out = [];
    $sites = ['facebook.com' => 'facebook', 'x.com' => 'x', 'twitter.com' => 'x', 'linkedin.com' => 'linkedin', 'instagram.com' => 'instagram', 'threads.net' => 'threads', 'threads.com' => 'threads', 'youtube.com' => 'youtube'];
    foreach ((new \DOMXPath($dom))->query('//main//article//a[@href]') as $a) {
      $href = trim($a->getAttribute('href'));
      $host = (string) preg_replace('/^(www|m)\./', '', strtolower((string) parse_url($href, PHP_URL_HOST)));
      if (preg_match('/^mailto:([^?]+)/i', $href, $m)) {
        $out['email'] ??= trim($m[1]);
      }
      elseif (preg_match('/^tel:/i', $href)) {
        $digits = (string) preg_replace('/\D/', '', $href);
        if (preg_match('/^1?(\d{3})(\d{3})(\d{4})$/', $digits, $m)) {
          $out['phone'] ??= "$m[1]-$m[2]-$m[3]";
        }
      }
      // A page, not a post or a video.
      elseif (isset($sites[$host]) && !preg_match('~/(watch|embed|status|posts|videos|playlist|share)\b~i', $href)) {
        $network = $sites[$host];
        $out['social'][$network] ??= ['network' => $network, 'url' => (string) preg_replace('~^http:~i', 'https:', $href)];
      }
    }
    if (isset($out['social'])) {
      $out['social'] = array_slice(array_values($out['social']), 0, 4);
    }
    return $out;
  }

  /**
   * The live page as a visitor saw it, or NULL.
   */
  public function html(int $nid): ?string {
    $f = "$this->dir/html/$nid.html";
    return is_file($f) && filesize($f) > 500 ? (string) file_get_contents($f) : NULL;
  }

  /**
   * One of the live site's stylesheets, or NULL.
   */
  public function css(string $name): ?string {
    $f = "$this->dir/css/$name.css";
    return preg_match('/^[0-9a-f]{32}$/', $name) && is_file($f) ? (string) file_get_contents($f) : NULL;
  }

  /**
   * The address a stylesheet came from, by its file name here.
   */
  public function cssPath(string $name): string {
    foreach (@file("$this->dir/css.txt", FILE_IGNORE_NEW_LINES) ?: [] as $path) {
      if (md5($path) === $name) {
        return $path;
      }
    }
    return '/';
  }

  private static function path(string $path): string {
    return '/' . strtolower(trim($path, '/ '));
  }

}
