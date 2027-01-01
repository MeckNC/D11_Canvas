<?php

/**
 * @file
 * Builds (or refreshes) www.mecknc.gov's content on this site with Meck components.
 *
 * Usage:
 *   drush php:script scripts/meck-www-sync.php
 *   drush php:script scripts/meck-www-sync.php -- --only=/About --dry-run
 *
 * Options:
 *   --dry-run   Print what each page would become; save nothing.
 *   --only=     One live path (for example /About); repeatable as a comma list.
 *   --draft     Save as draft revisions instead of published.
 *   --source=   Another county site to read instead of www, for example
 *               https://hl.mecknc.gov (same Datum JSON:API and markup).
 *   --types=    Which live types become which local types, as live:local
 *               pairs (default page, service, global, facility and news to
 *               their Meck types; facility only when the source is www), for
 *               example facility:meck_historic_property.
 *   --path-prefix=  Give the built nodes new addresses: the prefix plus the
 *               last part of the live address (for example /historic-properties
 *               turns /facility/potts-barber-shop into
 *               /historic-properties/potts-barber-shop); links between built
 *               pages follow. Two live pages with the same last part get the
 *               part before it too (for example /historic-properties/
 *               matthews-school).
 *   --new-only  Build only pages this site does not have yet; leave the
 *               ones built before (and edited since) as they are.
 *   --skip-parents  Leave out live pages that have other built pages under
 *               their address (hub pages such as hl.mecknc.gov's town and
 *               neighborhood pages); links to them point at the live site.
 *   --path-from-title  With --path-prefix: the prefix plus the page title
 *               (for example /facility/valerie-c-woodard-community-resource-
 *               center) instead of the last part of the live address.
 *   --with-home  Also build the live homepage (/home or /Home) as a page and,
 *               unless --dry-run, make it this site's front page. For a
 *               department site copied as is (Parks, Dec. 2026); www's own
 *               homepage is designed separately, so it is skipped by default.
 *   --login-link=  A one-time login link (drush uli) for the source site,
 *               for a site whose pages are behind its login (hub). Used
 *               once; its session reads the rest. Published pages only.
 *   --skip-category=  Leave out live pages whose terms are all in this
 *               comma list (for example hl.mecknc.gov's area hubs and list
 *               pages, tagged only "Designated Historic Landmarks",
 *               "Historic Landmark" or "Charlotte").
 *   --wayback   When a live page cannot be read (a 5xx error, such as a page
 *               that crashes on the live site), read its layout from the
 *               newest Wayback Machine (web.archive.org) snapshot instead.
 *               Titles, terms and images still come from the live JSON:API.
 *               --wayback=only reads every page from the Wayback Machine.
 *               The report says which pages came from a snapshot, and when
 *               it was taken.
 *
 * Paths named in --only are built even when they are on the built-in skip
 * list (www's widget pages such as /weather), Dec. 2026.
 *
 * Historic properties from hl.mecknc.gov:
 *   drush php:script scripts/meck-www-sync.php -- --source=https://hl.mecknc.gov --types=facility:meck_historic_property --path-prefix=/historic-properties --skip-parents --skip-category="Designated Historic Landmarks,Historic Landmark,Charlotte"
 *
 * Two public sources, read-only:
 * - JSON:API (https://www.mecknc.gov/jsonapi): titles, URL aliases,
 *   summaries, the main image (matched to the same Acquia DAM asset), terms,
 *   and the facility and news fields.
 * - The rendered page: its Layout Builder sections (the JSON:API leaves the
 *   layout out), rebuilt with Meck components:
 *     gradient title band   -> the page title color field
 *     text, headings, lists -> Meck Text
 *     button-only blocks    -> Meck Button blocks (buttons in text: Meck Buttons)
 *     image and text        -> one Image Text block per run of them (image
 *                              left or right: the same DAM asset, found by
 *                              its Widen ID; heading with its accent color,
 *                              text, up to two Meck Buttons); without the
 *                              Image Text module, two columns as before
 *     text banner           -> Meck Text on a colored band
 *     hero with text box    -> Gradient Hero (the page's main image)
 *     services listings     -> a Card container with Meck Services Cards,
 *                              live from the services index, filtered by the
 *                              term that gives exactly www's services (needs
 *                              scripts/meck-www-terms.php run first); a
 *                              listing with no such term stays as cards
 *     cards that are mostly links to services
 *                           -> hand-picked Meck Services Cards (services
 *                              live; other cards as manual cards)
 *     cards                 -> a Card container, one Meck Text per card
 *     quick-link buttons    -> Quick links
 *     department listings   -> Quick links (a snapshot of the live items)
 *     YouTube video         -> YouTube
 *     go.mecknc.gov forms   -> Meck Text (Full HTML) with the form script
 *     forms.mecknc.gov forms pasted in as source -> the form's embed script
 *                              (an Embed code block), Dec. 2026
 *     other embedded scripts -> reported, to place by hand
 *
 * Re-running updates the same nodes (matched by URL alias); nothing is
 * duplicated. Pages that hold Meck Facility Cards or Meck Historic Property
 * Cards (placed by hand or by scripts/meck-facility-listing.php) are kept as
 * they are. The homepage (unless --with-home), test pages and the 404 page
 * are skipped.
 *
 * What comes over (Mike's rules, Dec. 31, 2026; lib/MeckImportRules.php):
 * news from July 1, 2026, on; of the global pages, Subscribe on every site
 * and the two policy pages on www only. Links to what stays behind are
 * updated, not redirected. --only does not change these rules.
 */

use Drupal\Component\Uuid\Php as Uuid;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\media\Entity\Media;
use Drupal\meck_quick_links\QuickLinksData;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;

require_once __DIR__ . '/lib/MeckImportRules.php';
$rules = MeckImportRules::load();

$args = (array) ($extra ?? []);
$dry = in_array('--dry-run', $args, TRUE);
$draft = in_array('--draft', $args, TRUE);
$only = [];
$source = 'https://www.mecknc.gov';
$type_map = [];
$prefix = '';
$skip_parents = in_array('--skip-parents', $args, TRUE);
$new_only = in_array('--new-only', $args, TRUE);
// --wayback (fallback) or --wayback=only (Dec. 2026).
$wayback = in_array('--wayback', $args, TRUE) ? 'fallback' : (in_array('--wayback=only', $args, TRUE) ? 'only' : '');
$from_title = in_array('--path-from-title', $args, TRUE);
$with_home = in_array('--with-home', $args, TRUE);
$skip_terms = [];
foreach ($args as $a) {
  if (str_starts_with($a, '--source=')) {
    $source = rtrim(substr($a, 9), '/');
  }
  if (str_starts_with($a, '--types=')) {
    foreach (explode(',', substr($a, 8)) as $pair) {
      [$l, $b] = array_map('trim', explode(':', $pair, 2)) + [1 => ''];
      if ($l !== '' && $b !== '') {
        $type_map[$l] = $b;
      }
    }
  }
  if (str_starts_with($a, '--skip-category=')) {
    $skip_terms = array_filter(array_map(fn($t) => mb_strtolower(trim($t, " \"'")), explode(',', substr($a, 16))));
  }
  if (str_starts_with($a, '--path-prefix=')) {
    $prefix = '/' . trim(substr($a, 14), ' /');
  }
  if (str_starts_with($a, '--only=')) {
    $only = array_filter(array_map(fn($p) => '/' . trim($p, " /"), explode(',', substr($a, 7))));
  }
}

define('WWW', $source);
$types = $type_map ?: [
  'page' => 'meck_page',
  'service' => 'meck_service',
  'global' => 'meck_global',
  'facility' => 'meck_facility',
  'news' => 'meck_news',
];
// Facilities are created only on www (docs/search-and-content-plan.md). A
// department site's "facility" pages are something else (hl's landmarks are
// Meck Historic Property pages, made with --types), so the default leaves
// them out off www (Dec. 2026: they had become 147 Meck Facility pages).
if (!$type_map && !preg_match('~^https://(www\.)?mecknc\.gov/?$~i', $source)) {
  unset($types['facility']);
}
// The local address of a built page (the live one unless --path-prefix).
// Filled once the live items are known (see "Local addresses" below).
$path_map = [];
$map_path = static function (string $path) use ($prefix, &$path_map): string {
  if ($prefix === '' || $prefix === '/') {
    return $path;
  }
  return $path_map[strtolower($path)] ?? ($prefix . '/' . strtolower(basename(rtrim($path, '/'))));
};
$home_paths = ['/Home', '/home'];
$skip_paths = array_merge($with_home ? [] : $home_paths, ['/404', '/personalization-test-page']);
// www pages built around embedded widgets or with no layout: not wanted
// here (www only: other sites use some of the same addresses).
if (WWW === 'https://www.mecknc.gov') {
  $skip_paths = array_merge($skip_paths, [
    '/MeckTV',
    '/weather',
    '/facility/charlotte-mecklenburg-government-center',
    '/facility/northwest-public-health-department',
  ]);
}
$skip_titles = ['Test Page', 'Personalization Test Page', 'Personalize Campaign Test'];
// Title band and section colors on www => Meck palette refs.
$colors = [
  'purple' => 'county_2020/purple',
  'blue' => 'county_2020/blue',
  'red' => 'county_2020/poppy_red_adjusted',
  'poppy-red' => 'county_2020/poppy_red_adjusted',
  'poppy-red-adjusted' => 'county_2020/poppy_red_adjusted',
  'teal' => 'county_2020/teal',
  'gold' => 'county_2020/gold',
  'green' => 'county_2020/green',
  'logo-blue' => 'county_2020/logo_blue',
  'overlay-gray' => 'county_2020/overlay_gray',
  'white' => '',
  'none' => '',
];

$uuid = new Uuid();
$etm = \Drupal::entityTypeManager();
$http = \Drupal::httpClient();
// --login-link= a one-time login link (drush uli) for the source site, for a
// site whose pages are behind its login (hub.mecknc.gov, Dec. 2026). The
// link is used once to start a session, and every read after it sends that
// session's cookie. Only published pages are copied, as without it.
foreach ($args as $a) {
  if (str_starts_with($a, '--login-link=')) {
    $link = substr($a, 13);
    if (parse_url($link, PHP_URL_HOST) !== parse_url($source, PHP_URL_HOST) || !str_contains($link, '/user/reset/')) {
      echo "The login link must be a one-time login link on $source.\n";
      exit(1);
    }
    $jar = new \GuzzleHttp\Cookie\CookieJar();
    $http = \Drupal::service('http_client_factory')->fromOptions(['cookies' => $jar]);
    // The link logs in and lands on /user/N/edit. (On hub a logged-in /user
    // answers 403, so the landing page is the check, Dec. 2026.)
    $in = $http->get($link, ['timeout' => 60, 'http_errors' => FALSE, 'allow_redirects' => ['track_redirects' => TRUE]]);
    $where = $in->getHeader('X-Guzzle-Redirect-History');
    if (!$jar->count() || $in->getStatusCode() !== 200 || !preg_match('~/user/\d+(/edit)?(\?|$)~', (string) end($where))) {
      echo "The login link did not log in (used already, or expired). Make a new one with drush uli.\n";
      exit(1);
    }
    echo "Logged in to $source with the one-time link.\n";
  }
}
$report = [];

// ---------------------------------------------------------------- Helpers.
// Live sites sometimes answer 503 or time out under load (hl.mecknc.gov,
// Dec. 2026): try up to four times, waiting 5, 15 and 45 seconds.
$get = static function (string $url, int $tries = 4) use ($http): string {
  for ($try = 1; ; $try++) {
    try {
      // template.mecknc.gov (the site copied for new sites) has no certificate
      // of its own name (Dec. 2026).
      return (string) $http->get($url, ['timeout' => 60, 'headers' => ['Accept' => '*/*'], 'verify' => !preg_match('#^https://template\.mecknc\.gov/#i', $url)])->getBody();
    }
    catch (\GuzzleHttp\Exception\TransferException $e) {
      $status = $e instanceof \GuzzleHttp\Exception\RequestException && $e->getResponse() ? $e->getResponse()->getStatusCode() : 0;
      if ($try >= $tries || ($status && $status < 500 && $status !== 429)) {
        throw $e;
      }
      $wait = 5 * 3 ** ($try - 1);
      fwrite(STDERR, "  ($url: " . ($status ?: 'no answer') . ", retrying in {$wait}s)\n");
      sleep($wait);
    }
  }
};
// The rendered live page, or with --wayback its newest Wayback Machine
// snapshot (the original HTML, "id_"), when the live page fails or always.
$read_page = static function (string $live_path) use ($get, $wayback): string {
  $snapshot = static function () use ($get, $live_path): string {
    $url = WWW . $live_path;
    $found = json_decode($get('https://archive.org/wayback/available?url=' . rawurlencode(preg_replace('#^https?://#', '', $url))), TRUE);
    $ts = (string) ($found['archived_snapshots']['closest']['timestamp'] ?? '');
    if (!preg_match('/^\d{14}$/', $ts) || ($found['archived_snapshots']['closest']['status'] ?? '') !== '200') {
      throw new \RuntimeException("no Wayback Machine snapshot of $url");
    }
    echo "  ($live_path read from the Wayback Machine, snapshot of " . substr($ts, 0, 4) . '-' . substr($ts, 4, 2) . '-' . substr($ts, 6, 2) . ")\n";
    return $get("https://web.archive.org/web/{$ts}id_/$url");
  };
  if ($wayback === 'only') {
    return $snapshot();
  }
  try {
    return $get(WWW . $live_path);
  }
  catch (\GuzzleHttp\Exception\TransferException $e) {
    $status = $e instanceof \GuzzleHttp\Exception\RequestException && $e->getResponse() ? $e->getResponse()->getStatusCode() : 0;
    if ($wayback === '' || ($status && $status < 500)) {
      throw $e;
    }
    return $snapshot();
  }
};
// A JSON:API list URL with page[offset] and page[limit] set.
$page_url = static function (string $url, int $offset, int $limit): string {
  $parts = parse_url($url);
  parse_str($parts['query'] ?? '', $query);
  $query['page'] = ['offset' => $offset, 'limit' => $limit];
  $base = preg_replace('/\?.*$/s', '', $url);
  return $base . '?' . http_build_query($query);
};
// A JSON:API list, page by page. A page the live site cannot serve (one
// broken item makes hl.mecknc.gov answer 503 for its whole page of 50,
// Dec. 2026) is fetched again in pages of 10, then one item at a time, and
// only the items that still fail are left out (listed in the report).
$jsonapi = static function (string $path) use ($get, $page_url, &$report): array {
  $out = ['data' => [], 'included' => []];
  $add = static function (array $r) use (&$out): void {
    $out['data'] = array_merge($out['data'], $r['data'] ?? []);
    $out['included'] = array_merge($out['included'], $r['included'] ?? []);
  };
  // The items in [$offset, $offset + $limit), in smaller pages; FALSE at
  // the end of the list.
  $fetch_range = static function (string $url, int $offset, int $limit) use (&$fetch_range, $get, $page_url, $add, &$report): bool {
    $step = $limit > 10 ? 10 : 1;
    for ($o = $offset; $o < $offset + $limit; $o += $step) {
      $sub = $page_url($url, $o, $step);
      try {
        $r = json_decode($get($sub, $step === 1 ? 2 : 1), TRUE) ?: [];
      }
      catch (\GuzzleHttp\Exception\TransferException $e) {
        if ($step > 1) {
          if (!$fetch_range($url, $o, $step)) {
            return FALSE;
          }
          continue;
        }
        $report[] = "  ! Left out item $o of " . preg_replace('/\?.*$/s', '', $url) . ': the live site could not serve it (' . $e->getCode() . ').';
        continue;
      }
      $add($r);
      // The end of the list: no next page. Not a short page: JSON:API leaves
      // out items the reader may not see (unpublished), so a page can hold
      // fewer than asked for in the middle of the list (hl.mecknc.gov stopped
      // at item 119 of its facilities, Dec. 2026: 279 properties left out).
      if (empty($r['links']['next']['href'])) {
        return FALSE;
      }
    }
    return TRUE;
  };
  $url = WWW . $path;
  $offset = 0;
  while ($url) {
    try {
      $r = json_decode($get($url), TRUE) ?: [];
    }
    catch (\GuzzleHttp\Exception\TransferException $e) {
      $status = $e instanceof \GuzzleHttp\Exception\RequestException && $e->getResponse() ? $e->getResponse()->getStatusCode() : 0;
      if ($status && $status < 500) {
        throw $e;
      }
      parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
      $offset = (int) ($q['page']['offset'] ?? $offset);
      $limit = (int) ($q['page']['limit'] ?? 50);
      if (!$fetch_range($url, $offset, $limit)) {
        break;
      }
      $url = $page_url($url, $offset + $limit, $limit);
      continue;
    }
    $add($r);
    $url = $r['links']['next']['href'] ?? '';
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $offset = (int) ($q['page']['offset'] ?? 0);
  }
  return $out;
};
$abs = static function (string $href, array $local) use ($map_path, $rules) : string {
  // Links to pages that stay behind go to their new address.
  $href = $rules->href(trim($href), MeckImportRules::host(WWW));
  if ($href === '' || preg_match('~^(https?:|mailto:|tel:|#)~i', $href)) {
    return $href;
  }
  if (str_starts_with($href, '//')) {
    return 'https:' . $href;
  }
  if (str_starts_with($href, '/')) {
    $path = strtok($href, '?#');
    // Pages this script builds keep their local path; others point at www.
    if (in_array(strtolower($path), $local, TRUE)) {
      $rest = substr($href, strlen($path));
      return $map_path($path) . $rest;
    }
    return WWW . $href;
  }
  return $href;
};
$hasClass = static fn(\DOMElement $e, string $c): bool => in_array($c, preg_split('/\s+/', (string) $e->getAttribute('class')), TRUE);
$classMatch = static function (\DOMElement $e, string $regex): ?string {
  foreach (preg_split('/\s+/', (string) $e->getAttribute('class')) as $c) {
    if (preg_match($regex, $c, $m)) {
      return $m[1] ?? $c;
    }
  }
  return NULL;
};
// Screen-reader notices the live site's scripts add to links ("(opens in a
// new tab)", "(link is external)", ...): the D11 components print their own,
// so copying them doubled the notice (Parks Icon card titles, Dec. 2026).
const MECK_SYNC_NOTICE = '/\s*\((?:opens in a new (?:tab|window)(?: or window)?|link is external|link sends email|link is a phone number)\)/iu';
$text = static fn(?\DOMNode $n): string => $n ? trim(preg_replace(['/\s+/u', MECK_SYNC_NOTICE], [' ', ''], $n->textContent)) : '';

// ------------------------------------------------------ Services listings.
// A service URL as the index keeps it, for comparing.
$norm_url = static fn(string $u): string => strtolower(rtrim(preg_replace('~^http://~i', 'https://', trim($u)), '/'));
// Every indexed service: URL => [age_groups|program_types|service_types => [term UUID => TRUE]].
$services_index = NULL;
$services_of = static function () use (&$services_index, $norm_url, &$report): array {
  if ($services_index !== NULL) {
    return $services_index;
  }
  $services_index = [];
  $index = \Drupal::entityTypeManager()->getStorage('search_api_index')->load('content');
  if (!$index) {
    return $services_index;
  }
  $fields = ['uuid_3' => 'age_groups', 'uuid_7' => 'program_types', 'uuid_8' => 'service_types'];
  for ($offset = 0; $offset < 5000; $offset += 200) {
    $q = $index->query();
    $q->addCondition('type', 'service');
    $q->range($offset, 200);
    $q->setOption('search_api_bypass_access', TRUE);
    try {
      $found = $q->execute()->getResultItems();
    }
    catch (\Throwable $e) {
      // No working search server here (Stage, for example): no services
      // filters, so the listing is left to place by hand.
      $report[] = '  ! Search index unavailable, services listings need placing by hand: ' . $e->getMessage();
      break;
    }
    foreach ($found as $item) {
      $u = $item->getField('url', FALSE);
      $url = $u ? $norm_url((string) ($u->getValues()[0] ?? '')) : '';
      if ($url === '') {
        continue;
      }
      $services_index[$url] ??= [];
      foreach ($fields as $field => $key) {
        $f = $item->getField($field, FALSE);
        foreach ($f ? $f->getValues() : [] as $id) {
          $services_index[$url][$key][(string) $id] = TRUE;
        }
      }
    }
    if (count($found) < 200) {
      break;
    }
  }
  return $services_index;
};
// The Meck Services Cards filter that returns exactly these service URLs:
// one Service type, Age group or Program type term (this site's, with
// www's UUID), or NULL.
$services_filter = static function (array $urls) use ($services_of, $norm_url): ?array {
  if (!$urls || !\Drupal::hasService('meck_services_cards.source')) {
    return NULL;
  }
  $want = array_values(array_unique(array_map($norm_url, $urls)));
  sort($want);
  $index = $services_of();
  $candidates = NULL;
  foreach ($want as $url) {
    if (!isset($index[$url])) {
      return NULL;
    }
    $tags = [];
    foreach ($index[$url] as $key => $ids) {
      foreach (array_keys($ids) as $id) {
        $tags["$key|$id"] = TRUE;
      }
    }
    $candidates = $candidates === NULL ? $tags : array_intersect_key($candidates, $tags);
  }
  $order = ['service_types' => 0, 'age_groups' => 1, 'program_types' => 2];
  $arg = ['age_groups' => 0, 'program_types' => 1, 'service_types' => 3];
  $keys = array_keys($candidates ?? []);
  usort($keys, fn($a, $b) => $order[explode('|', $a)[0]] <=> $order[explode('|', $b)[0]]);
  $source = \Drupal::service('meck_services_cards.source');
  $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  foreach ($keys as $candidate) {
    [$key, $id] = explode('|', $candidate);
    // The block's filter form only keeps terms that exist here.
    if (!$terms->loadByProperties(['uuid' => $id])) {
      continue;
    }
    $args = ['all', 'all', 'all', 'all'];
    $args[$arg[$key]] = $id;
    $got = array_values(array_unique(array_map(fn($c) => $norm_url($c['url']), $source->cards($args))));
    sort($got);
    if ($got === $want) {
      return [$key => [$id]];
    }
  }
  return NULL;
};

// Clean HTML for Meck Text: allowed attributes only, absolute www links,
// Meck Buttons for buttons, no scripts, styles or inline SVG.
$clean = static function (\DOMNode $node, array $local) use ($abs, &$clean): string {
  $doc = new \DOMDocument();
  $doc->appendChild($doc->importNode($node, TRUE));
  $xp = new \DOMXPath($doc);
  foreach (iterator_to_array($xp->query('//script|//style|//svg|//noscript|//button[contains(@class,"close")]')) as $bad) {
    $bad->parentNode?->removeChild($bad);
  }
  $keep_attr = ['href', 'src', 'alt', 'title', 'target', 'rel', 'colspan', 'rowspan', 'scope', 'class', 'id'];
  foreach (iterator_to_array($xp->query('//*')) as $el) {
    $is_button = $el->nodeName === 'a' && preg_match('/\busa-button\b|\bbutton\b|\bbtn\b/', (string) $el->getAttribute('class'));
    $outline = $is_button && str_contains((string) $el->getAttribute('class'), 'outline');
    foreach (iterator_to_array($el->attributes) as $attr) {
      if (!in_array($attr->name, $keep_attr, TRUE)) {
        $el->removeAttribute($attr->name);
      }
    }
    if ($el->hasAttribute('href')) {
      $el->setAttribute('href', $abs($el->getAttribute('href'), $local));
    }
    if ($el->hasAttribute('src')) {
      $el->setAttribute('src', $abs($el->getAttribute('src'), []));
    }
    if ($el->hasAttribute('id')) {
      $el->removeAttribute('id');
    }
    $classes = array_values(array_filter(preg_split('/\s+/', (string) $el->getAttribute('class')), fn($c) => preg_match('/^(meckco-heading-\d|meckco-highlight|usa-list(--[a-z]+)?|usa-table(--[a-z]+)?)$/', $c)));
    if ($is_button) {
      $classes = ['meck-button', $outline ? 'meck-button--white' : 'meck-button--solid', 'meck-button--orange'];
    }
    $classes ? $el->setAttribute('class', implode(' ', $classes)) : $el->removeAttribute('class');
  }
  $html = $doc->saveHTML();
  // Drop empty wrappers and whitespace runs.
  $html = preg_replace(['~<(div|span|p)>\s*(&nbsp;|\xc2\xa0)?\s*</\1>~u', '/\s+/u'], ['', ' '], $html);
  return trim($html);
};

// The IDE media item for a www DAM image, matched by DAM asset ID.
$media_cache = [];
$dam_media = static function (?array $asset, string $name) use (&$media_cache, $etm, $dry, &$report): ?string {
  if (!$asset || empty($asset['asset_id'])) {
    return NULL;
  }
  $id = $asset['asset_id'];
  if (isset($media_cache[$id])) {
    return $media_cache[$id];
  }
  $storage = $etm->getStorage('media');
  $found = $storage->loadByProperties(['bundle' => 'acquia_dam_image', 'acquia_dam_asset_id.asset_id' => $id]);
  $media = $found ? reset($found) : NULL;
  if (!$media && !$dry) {
    try {
      $media = Media::create([
        'bundle' => 'acquia_dam_image',
        'name' => $name ?: $id,
        'acquia_dam_asset_id' => [
          'asset_id' => $id,
          'version_id' => $asset['version_id'] ?? NULL,
          'external_id' => $asset['external_id'] ?? NULL,
        ],
        'status' => 1,
        'uid' => 1,
      ]);
      $media->save();
    }
    catch (\Throwable $e) {
      $report[] = "  ! DAM image $id could not be linked: " . $e->getMessage();
      $media = NULL;
    }
  }
  return $media_cache[$id] = $media?->uuid();
};

// A DAM image media UUID for a Widen image URL (mecknc.widen.net/content/
// <external id>/...): this site's media with that external ID, else the DAM
// asset found by file name (and the same external ID), linked as media.
$widen_cache = [];
$dam_widen = static function (string $src) use (&$widen_cache, $etm, $dry, &$report): ?string {
  if (!preg_match('~widen\.net/content/([a-z0-9]+)/[^/]+/([^?#]+)~i', $src, $m)) {
    return NULL;
  }
  [, $ext, $file] = $m;
  if (array_key_exists($ext, $widen_cache)) {
    return $widen_cache[$ext];
  }
  $storage = $etm->getStorage('media');
  $found = $storage->loadByProperties(['bundle' => 'acquia_dam_image', 'acquia_dam_asset_id.external_id' => $ext]);
  if ($found) {
    return $widen_cache[$ext] = reset($found)->uuid();
  }
  if (!\Drupal::hasService('acquia_dam.client.factory')) {
    return $widen_cache[$ext] = NULL;
  }
  $base = pathinfo(rawurldecode($file), PATHINFO_FILENAME);
  try {
    $res = \Drupal::service('acquia_dam.client.factory')->getSiteClient()->search('fn:' . $base . '*', '-created_date', 20);
  }
  catch (\Throwable $e) {
    $report[] = "  ! DAM search failed for $base: " . $e->getMessage();
    return $widen_cache[$ext] = NULL;
  }
  $hit = NULL;
  foreach ($res['items'] ?? [] as $item) {
    if (($item['external_id'] ?? '') === $ext) {
      $hit = $item;
      break;
    }
  }
  if (!$hit) {
    $report[] = "  ! No DAM asset for image $ext ($base)";
    return $widen_cache[$ext] = NULL;
  }
  $found = $storage->loadByProperties(['bundle' => 'acquia_dam_image', 'acquia_dam_asset_id.asset_id' => $hit['id']]);
  if ($found) {
    return $widen_cache[$ext] = reset($found)->uuid();
  }
  if ($dry) {
    return $widen_cache[$ext] = NULL;
  }
  $media = Media::create([
    'bundle' => 'acquia_dam_image',
    'name' => $hit['filename'] ?? $base,
    'acquia_dam_asset_id' => ['asset_id' => $hit['id'], 'version_id' => $hit['version_id'] ?? NULL, 'external_id' => $ext],
    'status' => 1,
    'uid' => 1,
  ]);
  $media->save();
  return $widen_cache[$ext] = $media->uuid();
};

// A term in a vocabulary by name (created when missing).
$term_cache = [];
$term = static function (string $vid, string $name) use (&$term_cache, $etm, $dry): ?int {
  $key = "$vid|" . mb_strtolower($name);
  if (isset($term_cache[$key])) {
    return $term_cache[$key];
  }
  $found = $etm->getStorage('taxonomy_term')->loadByProperties(['vid' => $vid, 'name' => $name]);
  if ($found) {
    return $term_cache[$key] = (int) reset($found)->id();
  }
  if ($dry || !$etm->getStorage('taxonomy_vocabulary')->load($vid)) {
    return NULL;
  }
  $t = Term::create(['vid' => $vid, 'name' => $name]);
  $t->save();
  return $term_cache[$key] = (int) $t->id();
};

// ------------------------------------------------- Component builders.
$component = static function (string $plugin, string $label, array $config, string $region = 'column_one') use ($uuid): SectionComponent {
  return new SectionComponent($uuid->generate(), $region, [
    'id' => $plugin,
    'label' => mb_substr($label, 0, 120) ?: $plugin,
    'provider' => ['meck_button_block' => 'meck_buttons'][$plugin] ?? $plugin,
    'label_display' => '0',
  ] + $config);
};
$meckText = static fn(string $html, string $label, string $region = 'column_one') => $component('meck_text', $label, ['data' => [
  'text' => ['value' => $html, 'format' => 'full_html'],
  'bg_color' => '',
  'text_color' => '',
  'use_palette_colors' => FALSE,
]], $region);
// One live card as Meck Text: image, heading, body and a Meck button.
$cardHtml = static function (\DOMElement $li, array $local) use ($clean, $text, $abs): string {
  $xp = new \DOMXPath($li->ownerDocument);
  $img = $xp->query('.//img', $li)->item(0);
  $h = $xp->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//h6', $li)->item(0);
  $body = $xp->query(".//*[contains(@class,'usa-card__body')]", $li)->item(0);
  $heading = $text($h);
  $links = iterator_to_array($xp->query('.//a[@href]', $li));
  $html = $img ? $clean($img, $local) : '';
  $button = NULL;
  $heading_link = NULL;
  foreach ($links as $a) {
    $label = $text($a);
    $inside_heading = $h && ($a->contains($h) || $h->contains($a));
    if ($inside_heading || $label === '' || $label === $heading) {
      $heading_link ??= $abs($a->getAttribute('href'), $local);
    }
    else {
      $button ??= [$label, $abs($a->getAttribute('href'), $local)];
    }
  }
  if ($heading !== '') {
    $e = htmlspecialchars($heading);
    $html .= '<h3>' . ($heading_link ? '<a href="' . htmlspecialchars($heading_link) . '">' . $e . '</a>' : $e) . '</h3>';
  }
  if ($body) {
    // The body without its links' button markup.
    $html .= preg_replace('~^<div>|</div>$~', '', $clean($body, $local));
  }
  if ($button) {
    $html .= '<p><a class="meck-button meck-button--solid meck-button--orange" href="' . htmlspecialchars($button[1]) . '">' . htmlspecialchars($button[0]) . '</a></p>';
  }
  return $html;
};
// One live card as Image text card data (meck_image_text_card).
$cardData = static function (\DOMElement $li, array $local) use ($text, $abs, $dam_widen): array {
  $xp = new \DOMXPath($li->ownerDocument);
  $img = $xp->query('.//img', $li)->item(0);
  $h = $xp->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//h6', $li)->item(0);
  $body = $xp->query(".//*[contains(@class,'usa-card__body')]", $li)->item(0);
  $tag = $xp->query(".//*[contains(@class,'usa-tag') or contains(@class,'card__tag') or contains(@class,'tag')]", $li)->item(0);
  $heading = $text($h);
  $heading_link = '';
  $button = NULL;
  foreach ($xp->query('.//a[@href]', $li) as $a) {
    $label = $text($a);
    $inside_heading = $h && ($a->contains($h) || $h->contains($a));
    if ($inside_heading || $label === '' || $label === $heading || preg_match('/^(learn|read) more\W*$/i', $label)) {
      $heading_link = $heading_link ?: $abs($a->getAttribute('href'), $local);
    }
    else {
      $button ??= [$label, $abs($a->getAttribute('href'), $local), str_contains((string) $a->getAttribute('class'), 'outline')];
    }
  }
  $src = $img instanceof \DOMElement ? (string) $img->getAttribute('src') : '';
  return [
    'tag' => $tag ? mb_substr($text($tag), 0, 40) : '',
    'media_uuid' => $src !== '' ? (string) ($dam_widen($src) ?? '') : '',
    'title' => mb_substr($heading, 0, 100),
    'text' => mb_substr($body ? $text($body) : '', 0, 400),
    'link' => $button ? $button[1] : $heading_link,
    'action_text' => $button ? mb_substr($button[0], 0, 40) : 'Learn More',
    'action_style' => $button ? ($button[2] ? 'white:orange' : 'solid:orange') : 'link',
  ];
};
// Live cards as Image text card blocks (12 cards each); without that module,
// a Card container with one Meck Text per card.
$cardBlocks = static function (array $items, array $local, string $region = 'column_one') use ($cardData, $component, $services_of, $norm_url): array {
  $out = [];
  // Cards that are mostly links to services (www's hand-built service lists,
  // for example Services for Seniors): one hand-picked Meck Services Cards
  // block. A service shows live; any other card keeps its title, summary and
  // image as a manual card.
  if (\Drupal::service('plugin.manager.block')->hasDefinition('meck_services_cards') && count($items) >= 2) {
    $cards = array_values(array_filter(array_map(fn(\DOMElement $li) => $cardData($li, $local), $items), fn(array $c) => $c['title'] !== '' && $c['link'] !== ''));
    $index = $services_of();
    $live = count(array_filter($cards, fn(array $c) => isset($index[$norm_url($c['link'])])));
    if ($cards && $live * 2 >= count($cards)) {
      $rows = [];
      foreach (array_slice($cards, 0, 24) as $c) {
        $rows[] = ['url' => $c['link'], 'title' => $c['title'], 'summary' => $c['text'], 'media_uuid' => $c['media_uuid']];
      }
      $images = (bool) array_filter($cards, fn(array $c) => $c['media_uuid'] !== '');
      $out[] = $component('meck_services_cards', 'Services', [
        'source' => 'list',
        'rows' => $rows,
        'title' => '',
        'title_tag' => '2',
        'card_title_tag' => '3',
        'layout' => 'cards',
        'columns' => count($rows) >= 3 ? 3 : 2,
        'limit' => 0,
        'summary' => 'full',
        'display_images' => $images,
        'default_image' => '',
        'accent' => 'county_2027/county_blue',
        'show_facilities' => TRUE,
        'group_by' => 'none',
        'group_title_tag' => '2',
        'show_department_description' => FALSE,
        'show_department_image' => FALSE,
        'department_colors' => [],
        'service_types' => [],
        'program_types' => [],
        'age_groups' => [],
        'facilities' => [],
        'departments' => [],
        'link_title' => '',
        'link_url' => '',
      ], $region);
      return $out;
    }
  }
  foreach (array_chunk(array_values($items), 12) as $chunk) {
    $cards = array_map(fn(\DOMElement $li) => $cardData($li, $local), $chunk);
    $cards = array_values(array_filter($cards, fn(array $c) => $c['title'] !== ''));
    if (!$cards) {
      continue;
    }
    $out[] = $component('meck_image_text_card', $cards[0]['title'], ['data' => [
      'heading' => '',
      'heading_level' => '2',
      'intro' => '',
      'columns' => count($cards) >= 3 ? '3' : '2',
      'color' => 'county_2027/teal',
      'cards' => $cards,
      'more_text' => 'See More',
      'more_link' => '',
    ]], $region);
  }
  return $out;
};
$hasImageTextCard = \Drupal::service('plugin.manager.block')->hasDefinition('meck_image_text_card');
// Cards (when Meck Image text card is missing) as a two- or three-column
// section, one Meck Text per card, taking the columns in turn. Card
// containers are no longer made (Dec. 2026): card blocks set their own grid.
$cardSection = static function (array $items, array $local, string $bg = '') use ($cardHtml, $meckText, $text, $uuid): Section {
  $n = count($items) >= 3 ? 3 : 2;
  $s = new Section($n === 3 ? 'meck_three_column' : 'meck_two_column', [
    'label' => '',
    'bg_color' => $bg,
    'spacing_outer' => 'sm',
    'spacing_inner' => 'remove',
  ]);
  $s->setThirdPartySetting('lb_plus', 'uuid', $uuid->generate());
  $regions = ['column_one', 'column_two', 'column_three'];
  $xp = NULL;
  foreach (array_values($items) as $w => $li) {
    $xp ??= new \DOMXPath($li->ownerDocument);
    $h = $xp->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//h6', $li)->item(0);
    $c = $meckText($cardHtml($li, $local), $text($h) ?: 'Card', $regions[$w % $n]);
    $c->setWeight(intdiv($w, $n));
    $s->appendComponent($c);
  }
  return $s;
};
$quickLinks = static fn(array $tiles, string $heading = '') => $component('meck_quick_links', $heading ?: 'Links', ['data' => QuickLinksData::normalize([
  'heading' => $heading,
  'heading_level' => '2',
  'columns' => 'auto',
  'tiles' => $tiles,
  'browse_enabled' => FALSE,
] + QuickLinksData::defaults())]);
$youtube = static fn(string $url, string $title) => $component('responsive_youtube', $title ?: 'Video', [
  'video' => ['url' => $url, 'title' => $title] + \Drupal\responsive_youtube\VideoData::defaults(),
  'display' => \Drupal\responsive_youtube\VideoData::displayDefaults(),
  'width' => 'full',
]);
$section = static function (string $layout, array $components, string $bg = '', string $outer = 'sm', string $inner = 'remove', ?string $columns = NULL) use ($uuid): Section {
  $settings = ['label' => '', 'bg_color' => $bg, 'spacing_outer' => $outer, 'spacing_inner' => $inner];
  if ($columns) {
    $settings['columns'] = $columns;
  }
  $s = new Section($layout, $settings);
  $s->setThirdPartySetting('lb_plus', 'uuid', $uuid->generate());
  foreach (array_values($components) as $w => $c) {
    $c->setWeight($w);
    $s->appendComponent($c);
  }
  return $s;
};

// A live services listing (one Views block, possibly grouped by department)
// as a Card container with Meck Services Cards, or NULL when no single term
// gives exactly its services.
$servicesSection = static function (\DOMElement $block, \DOMXPath $xp, string $bg = '') use ($component, $uuid, $colors, $text, $classMatch, $services_filter): ?Section {
  $is = "contains(concat(' ', normalize-space(@class), ' '), ' meckco-services-listing ')";
  $listings = iterator_to_array($xp->query(".//*[$is]", $block));
  if (!$listings) {
    return NULL;
  }
  $urls = [];
  $dept_colors = [];
  $grouped = FALSE;
  $images = FALSE;
  $facilities = FALSE;
  $columns = 3;
  foreach ($listings as $listing) {
    $h = $xp->query(".//*[contains(@class,'meckco-services-listing-department-title')]//h2", $listing)->item(0);
    if ($h instanceof \DOMElement && $text($h) !== '') {
      $grouped = TRUE;
      $key = preg_replace('/^(?:primary|secondary)-color-/', '', (string) $classMatch($h, '/^((?:primary|secondary)-color-[a-z-]+)$/'));
      if ($key !== '' && ($colors[$key] ?? '') !== '') {
        $dept_colors[] = ['department' => $text($h), 'color' => $colors[$key]];
      }
    }
    foreach ($xp->query(".//li[contains(@class,'meckco-card')]", $listing) as $li) {
      $a = $xp->query(".//*[contains(@class,'meckco-card__container')]/a[@href]", $li)->item(0) ?? $xp->query('.//a[@href]', $li)->item(0);
      if ($a instanceof \DOMElement) {
        $href = trim($a->getAttribute('href'));
        $urls[] = str_starts_with($href, '/') ? WWW . $href : $href;
      }
      $images = $images || $xp->query('.//img', $li)->length > 0;
      $facilities = $facilities || $xp->query(".//*[contains(@class,'usa-card__footer')]//a[@href]", $li)->length > 0;
    }
    $grid = $xp->query(".//*[contains(@class,'meckco-card__grid-columns-desktop-')]", $listing)->item(0);
    if ($grid instanceof \DOMElement && ($n = $classMatch($grid, '/^meckco-card__grid-columns-desktop-(\d)$/'))) {
      $columns = max(2, min(4, (int) $n));
    }
  }
  $filter = $services_filter($urls);
  if ($filter === NULL) {
    return NULL;
  }
  $config = $filter + [
    'title' => '',
    'title_tag' => '2',
    'card_title_tag' => '3',
    'layout' => 'cards',
    'columns' => $columns,
    'limit' => 0,
    'summary' => 'full',
    'display_images' => $images,
    'default_image' => '',
    'accent' => 'county_2027/county_blue',
    'show_facilities' => $facilities,
    'group_by' => $grouped ? 'department' : 'none',
    'group_title_tag' => '2',
    'show_department_description' => FALSE,
    'show_department_image' => FALSE,
    'department_colors' => $dept_colors,
    'service_types' => [],
    'program_types' => [],
    'age_groups' => [],
    'facilities' => [],
    'departments' => [],
    'link_title' => '',
    'link_url' => '',
  ];
  $config = $filter + $config;
  // A one-column section: Meck Services Cards sets its own columns.
  $s = new Section('meck_one_column', [
    'label' => '',
    'bg_color' => $bg,
    'spacing_outer' => 'sm',
    'spacing_inner' => 'remove',
  ]);
  $s->setThirdPartySetting('lb_plus', 'uuid', $uuid->generate());
  $s->appendComponent($component('meck_services_cards', 'Services', $config, 'column_one'));
  return $s;
};

// ------------------------------------------------------- Layout parser.
// Turns one live page into Meck sections. Returns [sections, title color, notes].
$parse = static function (string $html, array $local, string $page_title = '') use ($component, $clean, $text, $hasClass, $classMatch, $colors, $meckText, $quickLinks, $cardHtml, $cardSection, $youtube, $section, $abs, $servicesSection, $dam_widen, $uuid, $cardBlocks, $hasImageTextCard): array {
  $dom = new \DOMDocument();
  libxml_use_internal_errors(TRUE);
  $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
  // Drop screen-reader-only notices and extlink icons from the live page.
  foreach (iterator_to_array((new \DOMXPath($dom))->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' usa-sr-only ') or contains(concat(' ', normalize-space(@class), ' '), ' visually-hidden ') or contains(concat(' ', normalize-space(@class), ' '), ' element-invisible ') or contains(concat(' ', normalize-space(@class), ' '), ' extlink ') or (self::svg and contains(concat(' ', normalize-space(@class), ' '), ' ext '))]")) as $sr) {
    if (preg_match(MECK_SYNC_NOTICE, ' ' . $sr->textContent . ' ') || trim($sr->textContent) === '' || $sr->nodeName === 'svg') {
      $sr->parentNode?->removeChild($sr);
    }
  }
  libxml_clear_errors();
  $xp = new \DOMXPath($dom);
  $cls = fn(string $c) => "contains(concat(' ', normalize-space(@class), ' '), ' $c ')";
  $main = $xp->query('//main')->item(0) ?? $dom->documentElement;
  // The page title prints from the node (title band); drop a copy of it.
  if ($page_title !== '') {
    $norm = static fn(string $t): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $t)));
    foreach (iterator_to_array($xp->query('.//h1', $main)) as $h1) {
      // A hero's heading stays: it becomes the Gradient Hero title (h1).
      if ($norm($h1->textContent) === $norm($page_title) && !$xp->query("ancestor::section[contains(concat(' ', normalize-space(@class), ' '), ' hero-with-textbox ')]", $h1)->length) {
        $h1->parentNode?->removeChild($h1);
      }
    }
  }
  $sections = [];
  $title_color = NULL;
  $notes = [];
  $color = function (?string $name) use ($colors): string {
    return $name !== NULL ? ($colors[$name] ?? '') : '';
  };
  $spacing = fn(\DOMElement $e, string $which) => $classMatch($e, "/^meckco-section--spacing-$which-([a-z]+)$/") ?? ($which === 'outer' ? 'sm' : 'remove');

  // Region children of a unit (one live section).
  $blocks_of = function (\DOMElement $unit) use ($xp): array {
    $regions = [];
    foreach ($xp->query(".//*[contains(@class,'-region')]", $unit) as $r) {
      // Outermost regions of this unit only.
      $p = $r->parentNode;
      $nested = FALSE;
      while ($p && $p !== $unit) {
        // Regions inside another region, or inside a listing's own markup.
        if ($p instanceof \DOMElement && (str_contains((string) $p->getAttribute('class'), '-region') || str_contains((string) $p->getAttribute('class'), 'views-element-container'))) {
          $nested = TRUE;
          break;
        }
        $p = $p->parentNode;
      }
      if (!$nested) {
        $regions[] = $r;
      }
    }
    $out = [];
    foreach ($regions as $r) {
      $kids = [];
      foreach ($r->childNodes as $c) {
        if ($c instanceof \DOMElement) {
          $kids[] = $c;
        }
      }
      // Unwrap one plain wrapper div.
      while (count($kids) === 1 && $kids[0]->nodeName === 'div' && trim((string) $kids[0]->getAttribute('class')) === '') {
        $inner = [];
        foreach ($kids[0]->childNodes as $c) {
          if ($c instanceof \DOMElement) {
            $inner[] = $c;
          }
        }
        if (!$inner) {
          break;
        }
        $kids = $inner;
      }
      $out[] = $kids;
    }
    return $out;
  };

  // Builds Meck components from a list of live blocks (one region).
  $services_done = [];
  $build_blocks = function (array $blocks, string $region = 'column_one', bool $sections_ok = TRUE) use (&$services_done, $component, &$notes, $clean, $text, $hasClass, $xp, $local, $abs, $meckText, $quickLinks, $cardHtml, $cardSection, $cardBlocks, $hasImageTextCard, $youtube, $servicesSection, $section): array {
    $out = [];
    $buffer = '';
    $label = '';
    $tiles = [];
    $cards = [];
    $flush = function () use (&$buffer, &$label, &$tiles, &$cards, &$out, $meckText, $quickLinks, $cardHtml, $cardSection, $cardBlocks, $hasImageTextCard, $text, $region, $sections_ok, $local) {
      if (trim(strip_tags($buffer, '<img><iframe>')) !== '') {
        $out[] = $meckText($buffer, $label ?: 'Text', $region);
      }
      if ($tiles) {
        $out[] = $quickLinks($tiles);
      }
      if ($cards && $hasImageTextCard) {
        array_push($out, ...$cardBlocks($cards, $local, $region));
      }
      elseif ($cards && $sections_ok) {
        $out[] = $cardSection($cards, $local);
      }
      elseif ($cards) {
        foreach ($cards as $li) {
          $out[] = $meckText($cardHtml($li, $local), 'Card', $region);
        }
      }
      $buffer = '';
      $label = '';
      $tiles = [];
      $cards = [];
    };
    foreach ($blocks as $b) {
      $class = (string) $b->getAttribute('class');
      // County form embeds (go.mecknc.gov) are kept as they are on www.
      $embeds = [];
      foreach ($xp->query('descendant-or-self::script[@src]', $b) as $sc) {
        $src = $abs((string) $sc->getAttribute('src'), []);
        if (preg_match('~^https?://go\.mecknc\.gov/~i', $src)) {
          $embeds[] = '<script type="text/javascript" src="' . htmlspecialchars($src) . '"></script>';
        }
      }
      // A form pasted in as its full source (forms.mecknc.gov, Dec. 2026): the
      // cleanup drops its scripts and leaves fields that send nothing, so the
      // form's own embed script goes in instead.
      foreach ($xp->query("descendant-or-self::form[contains(concat(' ', normalize-space(@class), ' '), ' jotform-form ')]", $b) as $form) {
        if (preg_match('~^https?://forms\.mecknc\.gov/submit/(\d+)~i', (string) $form->getAttribute('action'), $m)) {
          $embeds[] = '<script type="text/javascript" src="https://forms.mecknc.gov/jsform/' . $m[1] . '"></script>';
        }
      }
      if ($embeds) {
        $flush();
        // Dec. 2026: in an Embed code block when there is one (CKEditor would
        // drop the script from a Meck Text block on its next save).
        $out[] = \Drupal::service('plugin.manager.block')->hasDefinition('meck_embed_code')
          ? $component('meck_embed_code', 'County form', ['code' => '<div class="meck-embed">' . implode('', $embeds) . '</div>', 'note' => 'County form embed copied from the live page.'], $region)
          : $meckText('<div class="meck-embed">' . implode('', $embeds) . '</div>', 'County form', $region);
        continue;
      }
      // A block with a script but real content keeps its content (the script
      // is dropped by the cleanup); a script-only block is reported.
      $own_text = '';
      foreach ($xp->query('.//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::noscript)]', $b) as $t) {
        $own_text .= $t->nodeValue;
      }
      $has_content = mb_strlen(trim(preg_replace('/\s+/u', ' ', $own_text))) > 20 || $xp->query('.//img', $b)->length;
      if (in_array($b->nodeName, ['script', 'style', 'noscript'], TRUE) || ($xp->query('.//script', $b)->length && !$has_content)) {
        $notes[] = 'an embedded script or widget (place by hand)';
        continue;
      }
      if (str_contains($class, 'meckco-quick-link-button')) {
        if ($buffer !== '' || $cards) {
          $flush();
        }
        foreach ($xp->query('.//a[@href]', $b) as $a) {
          $tiles[] = ['label' => $text($a), 'link' => $abs($a->getAttribute('href'), $local)];
        }
        continue;
      }
      // A listing's own header (heading, intro, image) is page text.
      if (str_contains($class, 'views-element-container')) {
        foreach ($xp->query(".//*[contains(@class,'view-header')]", $b) as $vh) {
          if ($tiles || $cards) {
            $flush();
          }
          $label = $label ?: 'Listing intro';
          $buffer .= $clean($vh, $local);
          $vh->parentNode->removeChild($vh);
        }
      }
      // A services listing: live Meck Services Cards when a term matches it.
      if ($sections_ok && $xp->query("ancestor-or-self::*[contains(concat(' ', normalize-space(@class), ' '), ' meckco-services-listing ')] | descendant::*[contains(concat(' ', normalize-space(@class), ' '), ' meckco-services-listing ')]", $b)->length) {
        // The whole listing view (all its department groups) is one block.
        // The outermost views container: a grouped view nests one per group.
        $container = $b;
        for ($p = $b; $p instanceof \DOMElement; $p = $p->parentNode) {
          if (str_contains(' ' . $p->getAttribute('class') . ' ', ' views-element-container ')) {
            $container = $p;
          }
        }
        $key = (string) $container->getNodePath();
        if (isset($services_done[$key])) {
          // Already built with an earlier group of the same listing.
          if ($services_done[$key]) {
            continue;
          }
        }
        else {
          $services = $servicesSection($container, $xp);
          $services_done[$key] = (bool) $services;
          if ($services) {
            $flush();
            $out[] = $services;
            continue;
          }
        }
        $notes[] = 'a services listing with no single matching term (kept as cards; run scripts/meck-www-terms.php?)';
      }
      if ($b->nodeName === 'li' && str_contains($class, 'meckco-card') || $xp->query(".//li[contains(@class,'meckco-card')]", $b)->length) {
        if ($buffer !== '' || $tiles) {
          $flush();
        }
        $items = $b->nodeName === 'li' ? [$b] : iterator_to_array($xp->query(".//li[contains(@class,'meckco-card')]", $b));
        if ($b->nodeName !== 'li') {
          // Text and images around the cards (a heading, intro or picture).
          $rest = $b->cloneNode(TRUE);
          $rxp = new \DOMXPath($b->ownerDocument);
          foreach (iterator_to_array($rxp->query(".//li[contains(@class,'meckco-card')]", $rest)) as $li) {
            $li->parentNode->removeChild($li);
          }
          $rest_html = $clean($rest, $local);
          if (trim(strip_tags($rest_html, '<img>')) !== '') {
            $h = $rxp->query('.//h1|.//h2|.//h3|.//h4', $rest)->item(0);
            $label = $label ?: ($h ? mb_substr($text($h), 0, 80) : 'Intro');
            $buffer .= $rest_html;
            $flush();
          }
        }
        array_push($cards, ...$items);
        continue;
      }
      if (str_contains($class, 'views-element-container')) {
        $flush();
        $seen = [];
        $rows = iterator_to_array($xp->query(".//*[contains(@class,'views-row')]|.//li|.//article", $b));
        $anchors = [];
        foreach ($rows ?: [$b] as $row) {
          $a = $xp->query('.//a[@href]', $row)->item(0);
          if ($a) {
            $anchors[] = $a;
          }
        }
        foreach ($anchors as $a) {
          $href = $abs($a->getAttribute('href'), $local);
          $label_a = $text($a);
          if ($label_a === '' || isset($seen[$href]) || preg_match('/^(learn more|read more|more|view)$/i', $label_a)) {
            continue;
          }
          $seen[$href] = TRUE;
          $tiles[] = ['label' => mb_substr($label_a, 0, 80), 'link' => $href];
        }
        $flush();
        $notes[] = 'a department listing, rebuilt as Quick links (a snapshot)';
        continue;
      }
      if (str_contains($class, 'yt_container') || $xp->query(".//iframe[contains(@src,'youtube')]", $b)->length) {
        $flush();
        $iframe = $xp->query('.//iframe', $b)->item(0);
        if ($iframe && preg_match('~(?:embed/|v=)([A-Za-z0-9_-]{11})~', (string) $iframe->getAttribute('src'), $m)) {
          $out[] = $youtube('https://www.youtube.com/watch?v=' . $m[1], (string) $iframe->getAttribute('title'));
        }
        continue;
      }
      // Datum Text CTA: two halves (heading, text, button) side by side. It
      // becomes a 50/50 two-column section: Meck Text and a Meck Button block
      // in each column (or the same pieces one after another in a column).
      $cta = $hasClass($b, 'text-cta') ? $b : $xp->query(".//*[" . "contains(concat(' ', normalize-space(@class), ' '), ' text-cta ')" . "]", $b)->item(0);
      if ($cta instanceof \DOMElement && $xp->query(".//*[contains(@class,'left-container') or contains(@class,'right-container')]", $cta)->length) {
        $flush();
        $halves = [];
        foreach ($xp->query(".//*[contains(@class,'left-container') or contains(@class,'right-container')]", $cta) as $half) {
          if (!$half instanceof \DOMElement || str_contains((string) $half->getAttribute('class'), 'right-container__')) {
            continue;
          }
          $col = count($halves) === 0 ? 'column_one' : 'column_two';
          $buttons = [];
          foreach (iterator_to_array($xp->query(".//*[contains(@class,'text-cta__button')]//a[@href]", $half)) as $a) {
            $buttons[] = [
              'text' => mb_substr($text($a), 0, 60),
              'link' => $abs($a->getAttribute('href'), $local),
              'style' => str_contains((string) $a->getAttribute('class'), 'outline') ? 'white' : 'solid',
              'tone' => 'orange',
            ];
          }
          $copy = $half->cloneNode(TRUE);
          $cxp = new \DOMXPath($half->ownerDocument);
          foreach (iterator_to_array($cxp->query(".//*[contains(@class,'text-cta__button') or contains(@class,'separator')]", $copy)) as $drop) {
            $drop->parentNode?->removeChild($drop);
          }
          $h = $cxp->query('.//h2|.//h3|.//h4|.//h5', $copy)->item(0);
          $pieces = [];
          $html = $clean($copy, $local);
          if (trim(strip_tags($html)) !== '') {
            $pieces[] = $meckText($html, $h ? mb_substr($text($h), 0, 80) : 'Text', $sections_ok ? $col : $region);
          }
          if ($buttons) {
            $pieces[] = $component('meck_button_block', $buttons[0]['text'], ['buttons' => array_slice($buttons, 0, 2), 'align' => 'left'], $sections_ok ? $col : $region);
          }
          $halves[] = $pieces;
        }
        if ($sections_ok && count($halves) === 2) {
          $out[] = $section('meck_two_column', array_merge(...$halves), '', 'sm', 'remove', '50/50');
        }
        else {
          array_push($out, ...array_merge(...$halves));
        }
        continue;
      }
      // A block that is only buttons becomes a Meck Button block.
      $btns = iterator_to_array($xp->query(".//a[@href][contains(@class,'button') or contains(@class,'btn')]", $b));
      if ($btns) {
        $rest = $text($b);
        foreach ($btns as $a) {
          $rest = trim(str_replace($text($a), '', $rest));
        }
        if ($rest === '') {
          $flush();
          foreach (array_chunk($btns, 2) as $pair) {
            $buttons = [];
            foreach ($pair as $a) {
              $buttons[] = [
                'text' => mb_substr($text($a), 0, 60),
                'link' => $abs($a->getAttribute('href'), $local),
                'style' => str_contains((string) $a->getAttribute('class'), 'outline') ? 'white' : 'solid',
                'tone' => 'orange',
              ];
            }
            $out[] = $component('meck_button_block', $buttons[0]['text'], ['buttons' => $buttons, 'align' => 'left'], $region);
          }
          continue;
        }
      }
      // Anything else is text.
      if ($label === '') {
        $h = in_array($b->nodeName, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], TRUE) ? $b : $xp->query('.//h2|.//h3|.//h4', $b)->item(0);
        $label = $h ? mb_substr($text($h), 0, 80) : '';
      }
      if ($tiles || $cards) {
        $flush();
      }
      $buffer .= $clean($b, $local);
    }
    $flush();
    return $out;
  };

  $tops = [];
  foreach ($xp->query(".//div[" . $cls('usa-section') . "]", $main) as $s) {
    $p = $s->parentNode;
    $inside = FALSE;
    while ($p && $p !== $main) {
      if ($p instanceof \DOMElement && $hasClass($p, 'usa-section')) {
        $inside = TRUE;
        break;
      }
      $p = $p->parentNode;
    }
    if (!$inside) {
      $tops[] = $s;
    }
  }

  foreach ($tops as $top) {
    $bg = $color($classMatch($top, '/^bg-meckco-(?:color-)?([a-z-]+)$/'));
    // Gradient title band.
    $title = $xp->query(".//*[" . $cls('page-title') . "]", $top)->item(0);
    if ($title instanceof \DOMElement) {
      $title_color = $color($classMatch($title, '/^bg-meckco-gradient-color-([a-z-]+)$/')) ?: NULL;
      continue;
    }
    // Units: nested column sections, or the top section itself.
    $units = [];
    foreach ($xp->query(".//div[" . $cls('usa-section') . "]", $top) as $n) {
      $p = $n->parentNode;
      $direct = TRUE;
      while ($p && $p !== $top) {
        if ($p instanceof \DOMElement && $hasClass($p, 'usa-section')) {
          $direct = FALSE;
          break;
        }
        $p = $p->parentNode;
      }
      if ($direct) {
        $units[] = $n;
      }
    }
    if (!$units) {
      $units = [$top];
    }
    foreach ($units as $unit) {
      $outer = $spacing($unit, 'outer');
      $inner = $spacing($unit, 'inner');
      // Hero with a text box: a Gradient Hero (photo: the page's main image,
      // set when the node is built).
      $hero = $xp->query(".//section[" . $cls('hero-with-textbox') . "]", $unit)->item(0);
      if ($hero instanceof \DOMElement && \Drupal::service('plugin.manager.block')->hasDefinition('meck_gradient_hero')) {
        $rest = $text($unit);
        $hero_text = $text($hero);
        if (trim(str_replace($hero_text, '', $rest)) === '') {
          $box = $xp->query(".//*[contains(@class,'hero-with-textbox__content')]", $hero)->item(0);
          $tone = $box instanceof \DOMElement ? $classMatch($box, '/^bg-meckco-gradient-color-([a-z]+)/') : NULL;
          $gradients = ['purple' => 'dark_purple', 'blue' => 'dark_blue', 'gold' => 'dark_gold', 'green' => 'dark_green', 'teal' => 'dark_teal', 'orange' => 'dark_orange'];
          $h = $xp->query('.//h1|.//h2', $hero)->item(0);
          $summary = '';
          if ($box instanceof \DOMElement) {
            foreach ($xp->query('.//p', $box) as $p) {
              $summary .= ($summary !== '' ? "\n\n" : '') . $text($p);
            }
          }
          $sections[] = $section('meck_one_column', [$component('meck_gradient_hero', $text($h) ?: ($page_title ?: 'Hero'), [
            'media_uuid' => '',
            'title' => $text($h) ?: $page_title,
            'summary' => $summary,
            'button_uri' => '',
            'button_label' => '',
            'gradient' => $gradients[$tone ?? ''] ?? 'dark_blue',
            'gradient_side' => 'right',
          ])], '', $outer, $inner);
          continue;
        }
      }
      // Image and text.
      if ($hasClass($unit, 'image-text')) {
        $img = $xp->query(".//*[contains(@class,'image-text--image')]//img", $unit)->item(0);
        $content = $xp->query(".//*[contains(@class,'image-text--content')]", $unit)->item(0);
        $band = $xp->query(".//*[contains(@class,'image-text--background')]", $unit)->item(0);
        $band_bg = $band instanceof \DOMElement ? $color($classMatch($band, '/^bg-meckco-(?:color-)?([a-z-]+)$/')) : '';
        $left = str_contains((string) $unit->getAttribute('class'), 'pos-left');
        $heading = $content ? $xp->query('.//h1|.//h2|.//h3|.//h4|.//h5', $content)->item(0) : NULL;
        $img_html = $img ? $clean($img, $local) : '';
        $text_html = $content ? $clean($content, $local) : '';
        $a = $img_html !== '' ? $meckText($img_html, 'Image', $left ? 'column_one' : 'column_two') : NULL;
        $b = $meckText($text_html, $heading ? $text($heading) : 'Text', $left ? 'column_two' : 'column_one');
        // Column split (www variant-A_B: image share of 12 columns), and
        // www button classes as Meck Button styles.
        $split = '50';
        if (($v = $classMatch($unit, '/^image-text--variant-(\d+_\d+)$/')) !== NULL) {
          [$ca, $cb] = array_map('intval', explode('_', $v));
          $share = ($left ? $ca : $cb) / max(1, $ca + $cb) * 100;
          $split = $share < 45 ? '40' : ($share > 55 ? '60' : '50');
        }
        $btn_style = static function (\DOMElement $a): string {
          $c = ' ' . $a->getAttribute('class') . ' ';
          if (str_contains($c, 'outline') || str_contains($c, '--white')) {
            return 'white:red';
          }
          return str_contains($c, '--secondary') ? 'solid:red' : 'solid:blue';
        };
        $two = $section('meck_two_column', array_filter([$a, $b]), $band_bg, $outer, 'md', $left ? '33/67' : '67/33');
        // The same content as an Image Text Card, used when two or more image
        // and text sections come in a row.
        // Up to two buttons (www's image and text sections allow two).
        $buttons = $content ? array_slice(iterator_to_array($xp->query(".//a[@href][contains(@class,'button') or contains(@class,'btn')]", $content)), 0, 2) : [];
        $button = $buttons[0] ?? NULL;
        $button2 = $buttons[1] ?? NULL;
        $paras = [];
        if ($content) {
          foreach ($xp->query('.//p', $content) as $p) {
            if (($button && $p->contains($button)) || ($button2 && $p->contains($button2))) {
              continue;
            }
            if (($t = $text($p)) !== '') {
              $paras[] = $t;
            }
          }
        }
        $two->setThirdPartySetting('meck_www_sync', 'card', [
          'img' => $img instanceof \DOMElement ? (string) $img->getAttribute('src') : '',
          'title' => $heading ? $text($heading) : '',
          'text' => implode("\n\n", $paras),
          'link' => $button instanceof \DOMElement ? $abs($button->getAttribute('href'), $local) : '',
          'action' => $button instanceof \DOMElement ? $text($button) : '',
          'link2' => $button2 instanceof \DOMElement ? $abs($button2->getAttribute('href'), $local) : '',
          'action2' => $button2 instanceof \DOMElement ? $text($button2) : '',
          'style' => $button instanceof \DOMElement ? $btn_style($button) : '',
          'style2' => $button2 instanceof \DOMElement ? $btn_style($button2) : '',
          'side' => $left ? 'left' : 'right',
          'accent' => $heading instanceof \DOMElement ? ($colors[preg_replace('/^(?:primary|secondary)-color-/', '', (string) $classMatch($heading, '/^((?:primary|secondary)-color-[a-z-]+)$/'))] ?? '') : '',
          'split' => $split,
        ]);
        $sections[] = $two;
        continue;
      }
      // Text banner: text on a colored band.
      if ($hasClass($unit, 'text-banner') || $xp->query(".//*[" . $cls('text-banner') . "]", $unit)->length && !$xp->query(".//*[contains(@class,'-region')]", $unit)->length) {
        $banner = $hasClass($unit, 'text-banner') ? $unit : $xp->query(".//*[" . $cls('text-banner') . "]", $unit)->item(0);
        $band = $xp->query(".//*[contains(@class,'bg-meckco')]", $banner)->item(0);
        $band_bg = $band instanceof \DOMElement ? $color($classMatch($band, '/^bg-meckco-(?:color-)?([a-z-]+)$/')) : $bg;
        $sections[] = $section('meck_one_column', [$meckText($clean($banner, $local), 'Banner')], $band_bg, $outer, 'md');
        continue;
      }
      $regions = $blocks_of($unit);
      if (!$regions) {
        // No regions: treat the unit's own children as blocks.
        $kids = [];
        foreach ($unit->childNodes as $c) {
          if ($c instanceof \DOMElement) {
            $kids[] = $c;
          }
        }
        $regions = [$kids];
      }
      // Blocks that are themselves image-text or text-banner sections.
      $plain_regions = [];
      foreach ($regions as $ri => $blocks) {
        $keep = [];
        foreach ($blocks as $blk) {
          if ($hasClass($blk, 'image-text') || $hasClass($blk, 'text-banner')) {
            // Recurse through the unit handling above via a synthetic unit.
            if ($keep) {
              $plain_regions[$ri][] = $keep;
              $keep = [];
            }
            $plain_regions[$ri][] = $blk;
            continue;
          }
          $keep[] = $blk;
        }
        if ($keep) {
          $plain_regions[$ri][] = $keep;
        }
      }
      $region_names = ['column_one', 'column_two', 'column_three', 'column_four'];
      $n = count($regions);
      if ($n > 1) {
        $components = [];
        foreach ($regions as $ri => $blocks) {
          $components = array_merge($components, $build_blocks($blocks, $region_names[$ri] ?? 'column_one', FALSE));
        }
        if ($components) {
          $layout = [2 => 'meck_two_column', 3 => 'meck_three_column', 4 => 'meck_four_column'][$n] ?? 'meck_one_column';
          $sections[] = $section($layout, $components, $bg, $outer, $inner);
        }
        continue;
      }
      foreach ($plain_regions[0] ?? [] as $part) {
        if ($part instanceof \DOMElement) {
          // An image-text or text-banner inside a region: parse it as a unit.
          [$sub] = (function () use ($part) {
            return [$part];
          })();
          $html_sub = $sub->ownerDocument->saveHTML($sub);
          [$subs] = $GLOBALS['__meck_www_parse']('<main><div class="usa-section">' . $html_sub . '</div></main>', $local);
          array_push($sections, ...$subs);
          continue;
        }
        $run = [];
        foreach ($build_blocks($part) as $piece) {
          if ($piece instanceof Section) {
            if ($run) {
              $sections[] = $section('meck_one_column', $run, $bg, $outer, $inner);
              $run = [];
            }
            $piece->setLayoutSettings(['bg_color' => $bg] + $piece->getLayoutSettings());
            $sections[] = $piece;
            continue;
          }
          $run[] = $piece;
        }
        if ($run) {
          $sections[] = $section('meck_one_column', $run, $bg, $outer, $inner);
        }
      }
    }
  }
  // Image and text sections in a row: one Image Text block (or, without
  // that module, two or more as an Image Text Card block).
  $has_image_text = \Drupal::service('plugin.manager.block')->hasDefinition('meck_image_text');
  $has_cards = \Drupal::service('plugin.manager.block')->hasDefinition('meck_image_text_card');
  $grouped = [];
  $run = [];
  $flush_run = function () use (&$run, &$grouped, $has_image_text, $has_cards, $dam_widen, $component, $uuid, $section) {
    if ($run && $has_image_text) {
      $items = [];
      $splits = [];
      foreach ($run as $s) {
        $c = $s->getThirdPartySetting('meck_www_sync', 'card');
        $splits[] = $c['split'] ?? '50';
        $items[] = [
          'media_uuid' => $c['img'] !== '' ? ((string) $dam_widen($c['img'])) : '',
          'side' => $c['side'] ?? 'left',
          'title' => $c['title'],
          'accent' => '',
          'text' => $c['text'],
          'link' => $c['link'],
          'action_text' => $c['action'],
          'action_style' => ($c['style'] ?? '') ?: 'solid:red',
          'link2' => $c['link2'] ?? '',
          'action_text2' => $c['action2'] ?? '',
          'action_style2' => ($c['style2'] ?? '') ?: 'solid:red',
        ];
      }
      // The most common split of the run.
      $counts = array_count_values($splits);
      arsort($counts);
      $grouped[] = $section('meck_one_column', [$component('meck_image_text', $items[0]['title'] ?: 'Image text (2 col)', ['data' => [
        'heading' => '',
        'heading_level' => '2',
        'item_level' => '2',
        'split' => (string) array_key_first($counts),
        'items' => $items,
      ]])], '', 'sm', 'remove');
    }
    elseif (count($run) >= 2 && $has_cards) {
      $cards = [];
      foreach ($run as $s) {
        $c = $s->getThirdPartySetting('meck_www_sync', 'card');
        $cards[] = [
          'tag' => '',
          'media_uuid' => $c['img'] !== '' ? ((string) $dam_widen($c['img'])) : '',
          'title' => $c['title'],
          'text' => $c['text'],
          'link' => $c['link'],
          'action_text' => $c['action'] !== '' ? $c['action'] : 'Learn More',
          'action_style' => $c['action'] !== '' ? 'solid:orange' : 'link',
          'link2' => $c['link2'] ?? '',
          'action_text2' => $c['action2'] ?? '',
          'action_style2' => 'white:orange',
        ];
      }
      $columns = count($cards) >= 3 ? '3' : '2';
      // A one-column section: Meck Image text card sets its own columns.
      $cs = new Section('meck_one_column', [
        'label' => '',
        'bg_color' => '',
        'spacing_outer' => 'sm',
        'spacing_inner' => 'remove',
      ]);
      $cs->setThirdPartySetting('lb_plus', 'uuid', $uuid->generate());
      $cs->appendComponent($component('meck_image_text_card', 'Image text cards', ['data' => [
        'heading' => '',
        'heading_level' => '2',
        'intro' => '',
        'columns' => $columns,
        'color' => 'county_2027/teal',
        'cards' => $cards,
        'more_text' => 'See More',
        'more_link' => '',
      ]], 'column_one'));
      $grouped[] = $cs;
    }
    else {
      foreach ($run as $s) {
        $s->unsetThirdPartySetting('meck_www_sync', 'card');
        $grouped[] = $s;
      }
    }
    $run = [];
  };
  foreach ($sections as $s) {
    if ($s->getThirdPartySetting('meck_www_sync', 'card')) {
      $run[] = $s;
      continue;
    }
    $flush_run();
    $grouped[] = $s;
  }
  $flush_run();
  $sections = $grouped;
  return [$sections, $title_color, array_values(array_unique($notes))];
};
$GLOBALS['__meck_www_parse'] = $parse;

// ------------------------------------------------------- JSON:API read.
$items = $left_out = [];
foreach ($types as $live => $bundle) {
  // Sorted by node ID: without a sort the live order can shift between
  // pages and items fall through (2 of 868 news items, Dec. 2026).
  $res = $jsonapi("/jsonapi/node/$live?include=field_image&sort=drupal_internal__nid&page%5Blimit%5D=50");
  $included = [];
  foreach ($res['included'] as $inc) {
    $included[$inc['id']] = $inc;
  }
  foreach ($res['data'] as $d) {
    $a = $d['attributes'];
    $path = $a['path']['alias'] ?? NULL;
    $named = $only && in_array(strtolower($path), array_map('strtolower', $only), TRUE);
    if (!$path || (!$named && in_array(strtolower($path), array_map('strtolower', $skip_paths), TRUE)) || in_array($a['title'], $skip_titles, TRUE) || empty($a['status'])) {
      continue;
    }
    if ($only && !in_array(strtolower($path), array_map('strtolower', $only), TRUE)) {
      continue;
    }
    if ($live === 'news' && !MeckImportRules::keepNews($a)) {
      $rules->retire(MeckImportRules::host(WWW), $path, 'news');
      $left_out['news before ' . MeckImportRules::SINCE] = ($left_out['news before ' . MeckImportRules::SINCE] ?? 0) + 1;
      continue;
    }
    if ($live === 'global' && !MeckImportRules::keepGlobal($path, WWW)) {
      $report[] = "- $path: left out (global page not needed on this site)";
      continue;
    }
    $img = $d['relationships']['field_image']['data'] ?? NULL;
    $img = isset($img['id']) ? ($included[$img['id']] ?? NULL) : NULL;
    $items[] = [
      'live' => $live,
      'bundle' => $bundle,
      'path' => $path,
      'title' => $a['title'],
      'summary' => trim(html_entity_decode(strip_tags((string) ($a['field_summary'] ?? '')), ENT_QUOTES | ENT_HTML5)),
      'created' => strtotime((string) $a['created']) ?: NULL,
      'image' => $img ? ['asset' => $img['attributes']['acquia_dam_asset_id'] ?? NULL, 'name' => $img['attributes']['name'] ?? ''] : NULL,
      'attributes' => $a,
      'relationships' => $d['relationships'],
    ];
  }
}
foreach ($left_out as $what => $n) {
  $report[] = "- $n left out: $what";
}
// Every live page's title by address, before any is left out: a Meck
// Historic Property's Area is the title of the hub page above it.
$live_titles = [];
foreach ($items as $i) {
  $live_titles[strtolower(rtrim($i['path'], '/'))] = $i['title'];
}
// Hub pages (pages with others under their address) by lower-case title:
// on hl.mecknc.gov the areas (Matthews, South Inner, Uptown…), also used as
// categories, so a landmark outside the area folders still gets its area.
$hub_names = [];
$live_paths = array_keys($live_titles);
foreach ($live_titles as $path => $title) {
  foreach ($live_paths as $other) {
    if ($other !== $path && str_starts_with($other, $path . '/')) {
      $hub_names[mb_strtolower($title)] = $title;
      break;
    }
  }
}
foreach (['designated historic landmarks', 'historic landmark', 'historic properties', 'properties'] as $not_area) {
  unset($hub_names[$not_area]);
}
// Pages tagged only with --skip-category terms.
if ($skip_terms) {
  $names = [];
  $items = array_values(array_filter($items, function ($i) use ($skip_terms, $get, &$names, &$report) {
    $terms = [];
    foreach ($i['relationships'] as $rel) {
      foreach ((array) ($rel['data'] ?? []) as $ref) {
        if (!isset($ref['type'], $ref['id']) || !str_starts_with($ref['type'], 'taxonomy_term--')) {
          continue;
        }
        $vocab = substr($ref['type'], 15);
        if (!array_key_exists($ref['id'], $names)) {
          // A deleted term shows as id "missing" and answers 404
          // (news.mecknc.gov, Dec. 2026): no name, and the item stays.
          try {
            $r = $ref['id'] === 'missing' ? [] : json_decode($get(WWW . "/jsonapi/taxonomy_term/$vocab/{$ref['id']}?fields%5Btaxonomy_term--$vocab%5D=name"), TRUE);
          }
          catch (\GuzzleHttp\Exception\TransferException $e) {
            $r = [];
          }
          $names[$ref['id']] = $r['data']['attributes']['name'] ?? '';
        }
        $terms[] = mb_strtolower($names[$ref['id']]);
      }
    }
    if ($terms && !array_diff($terms, $skip_terms)) {
      $report[] = "- {$i['path']}: left out (tagged only " . implode(', ', array_unique($terms)) . ')';
      return FALSE;
    }
    return TRUE;
  }));
}
// Hub pages: live pages with other built pages under their address.
if ($skip_parents) {
  $all = array_map(fn($i) => strtolower(rtrim($i['path'], '/')), $items);
  $items = array_values(array_filter($items, function ($i) use ($all, &$report) {
    $p = strtolower(rtrim($i['path'], '/'));
    foreach ($all as $other) {
      if (str_starts_with($other, $p . '/')) {
        $report[] = "- {$i['path']}: left out (hub page with built pages under it)";
        return FALSE;
      }
    }
    return TRUE;
  }));
}
// Local addresses: the last part of the live address, or the last two
// when that part is not unique.
if ($prefix !== '' && $prefix !== '/') {
  $last = [];
  foreach ($items as $i) {
    $slug = $from_title
      ? trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(\Drupal::transliteration()->transliterate((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $i['title'])))), '-')
      : '';
    $slug = $slug !== '' ? $slug : strtolower(basename(rtrim($i['path'], '/')));
    $last[$slug][] = strtolower($i['path']);
  }
  foreach ($last as $slug => $paths) {
    foreach ($paths as $p) {
      $parts = explode('/', trim($p, '/'));
      $parent = count($parts) > 1 ? $parts[count($parts) - 2] . '-' : '';
      $path_map[$p] = $prefix . '/' . (count($paths) > 1 ? $parent : '') . $slug;
    }
  }
}
$local = array_map(fn($i) => strtolower($i['path']), $items);
echo ($dry ? '[dry run] ' : '') . count($items) . ' items from ' . WWW . " to build.\n";

// Term names of a relationship (one request per term set, cached).
$rel_names = static function (array $rel) use ($get): array {
  $names = [];
  foreach ((array) ($rel['data'] ?? []) as $ref) {
    if (!isset($ref['type'], $ref['id']) || !str_starts_with($ref['type'], 'taxonomy_term--')) {
      continue;
    }
    $vocab = substr($ref['type'], 15);
    static $cache = [];
    $key = $ref['id'];
    if (!isset($cache[$key])) {
      // A deleted term ("missing", or a 404) has no name.
      try {
        $r = $ref['id'] === 'missing' ? [] : json_decode($get(WWW . "/jsonapi/taxonomy_term/$vocab/{$ref['id']}?fields%5Btaxonomy_term--$vocab%5D=name"), TRUE);
      }
      catch (\GuzzleHttp\Exception\TransferException $e) {
        $r = [];
      }
      $cache[$key] = $r['data']['attributes']['name'] ?? NULL;
    }
    if ($cache[$key]) {
      $names[] = $cache[$key];
    }
  }
  return $names;
};

// ------------------------------------------------------- Build each item.
$title_refs = NULL;
if (\Drupal::hasService('meck_page_title_color.colors')) {
  try {
    $title_refs = \Drupal::service('meck_page_title_color.colors')->allowedRefs();
  }
  catch (\Throwable) {
    $title_refs = NULL;
  }
}
$alias_manager = \Drupal::service('path_alias.manager');
$built = 0;
foreach ($items as $item) {
  $live_path = $item['path'];
  $path = $map_path($live_path);
  try {
    $html = $read_page($live_path);
    [$sections, $title_color, $notes] = $parse($html, $local, $item['title']);
  }
  catch (\Throwable $e) {
    $report[] = "SKIPPED $path: " . $e->getMessage();
    continue;
  }

  // The node: matched by alias, so re-runs update it.
  $existing = $alias_manager->getPathByAlias($path);
  $node = preg_match('~^/node/(\d+)$~', $existing, $m) ? Node::load($m[1]) : NULL;
  if ($node && $node->bundle() !== $item['bundle']) {
    $report[] = "SKIPPED $path: an existing {$node->bundle()} node already uses this address.";
    continue;
  }
  // Pages given a hand-placed live listing (scripts/meck-facility-listing.php)
  // keep their layout; re-running the sync would put the snapshot back.
  $placed = [];
  if ($node && $node->hasField('layout_builder__layout')) {
    foreach ($node->get('layout_builder__layout')->getSections() as $s) {
      foreach ($s->getComponents() as $c) {
        if (in_array($c->getPluginId(), ['meck_facility_cards', 'meck_historic_property_cards'], TRUE)) {
          $placed[] = $c->getPluginId();
        }
      }
    }
  }
  if ($placed) {
    $report[] = "= $path: kept as is (has " . implode(', ', array_unique($placed)) . ')';
    continue;
  }
  $new = !$node;
  // --new-only: build only pages this site does not have yet; pages built
  // before (and edited since) are left exactly as they are.
  if ($new_only && !$new) {
    $report[] = '= ' . $path . ': already here, left as it is (--new-only).';
    continue;
  }
  if ($new) {
    $node = Node::create(['type' => $item['bundle'], 'uid' => 1]);
    $node->set('path', ['alias' => $path, 'pathauto' => 0]);
    if ($item['created']) {
      $node->setCreatedTime($item['created']);
    }
  }
  $node->setTitle($item['title']);
  if ($node->hasField('field_summary')) {
    $node->set('field_summary', $item['summary']);
  }
  if ($node->hasField('field_image') && $item['image']) {
    $uuid_img = $dam_media($item['image']['asset'], $item['image']['name']);
    if ($uuid_img && ($media = \Drupal::service('entity.repository')->loadEntityByUuid('media', $uuid_img))) {
      $node->set('field_image', ['target_id' => $media->id()]);
    }
  }
  // Terms (same vocabulary names on both sites).
  foreach ($item['relationships'] as $field => $rel) {
    if (!str_starts_with($field, 'field_') || !$node->hasField($field) || $field === 'field_image') {
      continue;
    }
    $def = $node->getFieldDefinition($field);
    if ($def->getType() !== 'entity_reference' || $def->getSetting('target_type') !== 'taxonomy_term') {
      continue;
    }
    $vids = array_keys((array) ($def->getSetting('handler_settings')['target_bundles'] ?? []));
    $ids = [];
    foreach ($rel_names($rel) as $name) {
      if ($vids && ($tid = $term($vids[0], $name))) {
        $ids[] = ['target_id' => $tid];
      }
    }
    $node->set($field, $ids);
  }
  // Meck Historic Property: Region from the hub page above the landmark on
  // hl.mecknc.gov (Matthews, South Inner…), or from its area category when
  // it is outside the area folders; Property type from the live categories
  // that are not areas or hubs (House, Church…); Designation "designated"
  // when not yet set. A live page with no area or no type keeps the page's
  // own; editors' other details are kept.
  if ($node->hasField('field_historic_area')) {
    // The hub page just above, else that folder in words ("west-inner"
    // becomes "West Inner"); nothing at the top of the landmarks.
    $area = '';
    $up = strtolower(rtrim($item['path'], '/'));
    $up = ($cut = strrpos($up, '/')) > 0 ? substr($up, 0, $cut) : '';
    if (isset($live_titles[$up])) {
      $area = $live_titles[$up];
    }
    elseif ($up !== '' && $up !== '/facility' && !preg_match('~/(designated-historic-landmarks|properties)$~', $up)) {
      $area = ucwords(str_replace('-', ' ', basename($up)));
    }
    // Outside the area folders (/facility/freeman-house): the category that
    // is an area (Matthews, Uptown…).
    if ($area === '') {
      foreach ($rel_names($item['relationships']['field_facility_category'] ?? []) as $name) {
        if (isset($hub_names[mb_strtolower($name)])) {
          $area = $hub_names[mb_strtolower($name)];
          break;
        }
      }
    }
    // No area found: keep what the page has (an editor's or an earlier run's).
    if ($area !== '' && ($tid = $term('meck_historic_area', $area))) {
      $node->set('field_historic_area', ['target_id' => $tid]);
    }
    if ($node->hasField('field_historic_property_type')) {
      $not_types = array_map('mb_strtolower', [...array_values($live_titles), 'Designated Historic Landmarks', 'Historic Landmark', 'Charlotte', 'County Facility']);
      $types = [];
      foreach ($rel_names($item['relationships']['field_facility_category'] ?? []) as $name) {
        if (!in_array(mb_strtolower($name), $not_types, TRUE) && ($tid = $term('meck_historic_property_type', $name))) {
          $types[] = ['target_id' => $tid];
        }
      }
      // No live type: keep what the page has (an editor's, or one from
      // scripts/meck-historic-gis.php).
      if ($types) {
        $node->set('field_historic_property_type', $types);
      }
    }
    if ($node->hasField('field_designation_status') && $node->get('field_designation_status')->isEmpty()) {
      $node->set('field_designation_status', 'designated');
    }
  }
  // Facility and news fields (same field names on both sites).
  foreach (['field_address', 'field_location', 'field_details', 'field_published_date'] as $field) {
    if (!$node->hasField($field) || !array_key_exists($field, $item['attributes']) || $item['attributes'][$field] === NULL) {
      continue;
    }
    $v = $item['attributes'][$field];
    if ($field === 'field_details' && is_array($v)) {
      $v = ['value' => $v['value'] ?? '', 'summary' => $v['summary'] ?? '', 'format' => 'full_html'];
    }
    if ($field === 'field_location' && is_array($v)) {
      $v = $v['value'] ?? ($v['latlon'] ?? json_encode($v));
    }
    if ($field === 'field_published_date' && is_string($v)) {
      $v = substr($v, 0, 19);
    }
    if ($field === 'field_address' && is_array($v)) {
      unset($v['langcode']);
    }
    try {
      $node->set($field, $v);
    }
    catch (\Throwable $e) {
      $report[] = "  ! $path: $field not copied (" . $e->getMessage() . ')';
    }
  }
  // Title band color and the layout.
  if ($node->hasField('field_page_title_color')) {
    $ref = ($title_color && ($title_refs === NULL || in_array($title_color, $title_refs, TRUE))) ? $title_color : NULL;
    $node->set('field_page_title_color', ['value' => $ref, 'hide_title' => 0]);
  }
  // Gradient Heroes use the page's main image.
  $main_media = $node->hasField('field_image') && ($m_entity = $node->get('field_image')->entity) ? $m_entity->uuid() : '';
  foreach ($sections as $s) {
    foreach ($s->getComponents() as $c) {
      $conf = $c->get('configuration');
      if (($conf['id'] ?? '') === 'meck_gradient_hero' && ($conf['media_uuid'] ?? '') === '' && $main_media !== '') {
        $conf['media_uuid'] = $main_media;
        $c->setConfiguration($conf);
      }
    }
  }
  if ($node->hasField('layout_builder__layout') && $sections) {
    $node->set('layout_builder__layout', $sections);
  }

  $count = [];
  foreach ($sections as $s) {
    if ($s->getLayoutId() === 'meck_card_container') {
      $count['card sections'] = ($count['card sections'] ?? 0) + 1;
    }
    foreach ($s->getComponents() as $c) {
      $id = $c->getPluginId();
      $count[$id] = ($count[$id] ?? 0) + 1;
    }
  }
  $summary = implode(', ', array_map(fn($k, $v) => "$v $k", array_keys($count), $count)) ?: 'fields only';
  $report[] = sprintf('%s %-52s %s: %d sections (%s)%s', $new ? '+' : '~', $path, $item['bundle'], count($sections), $summary, $notes ? '; note: ' . implode('; ', $notes) : '');

  if ($dry) {
    continue;
  }
  $state = $draft ? 'draft' : 'published';
  if ($node->hasField('moderation_state')) {
    $node->set('moderation_state', $state);
  }
  $draft ? $node->setUnpublished() : $node->setPublished();
  $node->setNewRevision(TRUE);
  $node->setRevisionUserId(1);
  $node->setRevisionLogMessage('Built from ' . preg_replace('~^https?://~', '', WWW) . ' by scripts/meck-www-sync.php');
  $node->save();
  // An unsaved Layout Builder draft would hide the new layout in the editor.
  $drafts = \Drupal::service('tempstore.shared')->get('layout_builder.section_storage.overrides');
  foreach (['default', 'full'] as $mode) {
    foreach (['', '.' . $node->language()->getId()] as $lang) {
      $drafts->delete('node.' . $node->id() . '.' . $mode . $lang);
    }
  }
  $built++;
}

echo implode("\n", $report) . "\n";
echo $dry ? "Dry run: nothing saved.\n" : "Saved $built nodes (" . ($draft ? 'drafts' : 'published') . ").\n";

// --with-home: the built homepage becomes the front page.
if ($with_home && !$dry) {
  $front = NULL;
  foreach ($home_paths as $home) {
    $alias = \Drupal::service('path_alias.repository')->lookupByAlias($map_path($home), 'en')
      ?? \Drupal::service('path_alias.repository')->lookupByAlias(strtolower($map_path($home)), 'en');
    if ($alias && preg_match('~^/node/\d+$~', $alias['path'])) {
      $front = $alias['path'];
      break;
    }
  }
  if ($front) {
    \Drupal::configFactory()->getEditable('system.site')->set('page.front', $front)->save();
    echo "Front page is now $front (the built homepage).\n";
  }
  else {
    echo "No built homepage found (looked for /home and /Home); the front page is unchanged.\n";
  }
}
