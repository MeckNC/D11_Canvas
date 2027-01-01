<?php

/**
 * @file
 * Lists the live news and events that stay behind (before July 1, 2026).
 *
 *   drush php:script scripts/meck-retired-pages.php -- --dry-run
 *   drush php:script scripts/meck-retired-pages.php
 *
 * Reads each live site's JSON:API (sites in scripts/data/meo-sites.json, and
 * www, Parks, Historic Landmarks and AFM) and writes
 * scripts/data/meck-retired-pages.json. meck-www-sync.php and
 * meck-link-fixes.php use it to update links to those pages. Run it once,
 * shortly before the final import. Read-only on the live sites. When a site
 * can't be read, its earlier list is kept and the site is named at the end.
 */

require_once __DIR__ . '/lib/MeckImportRules.php';

$dry = in_array('--dry-run', (array) ($extra ?? []), TRUE);
$file = __DIR__ . '/data/meck-retired-pages.json';
$old = is_file($file) ? (json_decode((string) file_get_contents($file), TRUE)['sites'] ?? []) : [];
$sources = array_column(json_decode((string) file_get_contents(__DIR__ . '/data/meo-sites.json'), TRUE)['sites'], 'source');
$sources = array_merge($sources, ['https://www.mecknc.gov', 'https://parkandrec.mecknc.gov', 'https://hl.mecknc.gov', 'https://afm.mecknc.gov']);
foreach ((array) ($extra ?? []) as $a) {
  if (str_starts_with((string) $a, '--source=')) {
    $sources = [rtrim(substr((string) $a, 9), '/')];
  }
}
$http = \Drupal::httpClient();
$sites = $old;
$failed = [];
foreach (array_unique($sources) as $source) {
  $host = MeckImportRules::host($source);
  $found = [];
  try {
    foreach (['news' => 'field_published_date', 'event' => 'field_event_datetime'] as $type => $field) {
      $url = "$source/jsonapi/node/$type?sort=drupal_internal__nid&filter[status]=1&page[limit]=50&fields[node--$type]=path,created,$field";
      while ($url) {
        $r = json_decode((string) $http->get($url, ['timeout' => 60, 'headers' => ['Accept' => 'application/vnd.api+json']])->getBody(), TRUE, 512, JSON_THROW_ON_ERROR);
        foreach ($r['data'] ?? [] as $d) {
          $keep = $type === 'news' ? MeckImportRules::keepNews($d['attributes']) : MeckImportRules::keepEvent($d['attributes']);
          if (!$keep && !empty($d['attributes']['path']['alias'])) {
            $found[$type][] = $d['attributes']['path']['alias'];
          }
        }
        $url = $r['links']['next']['href'] ?? NULL;
      }
    }
  }
  catch (\Throwable $e) {
    $failed[] = "$host (" . substr($e->getMessage(), 0, 120) . ')';
    continue;
  }
  unset($sites[$host]);
  if ($found) {
    $sites[$host] = $found;
  }
  echo "  $host: " . count($found['news'] ?? []) . ' news, ' . count($found['event'] ?? []) . " events stay behind\n";
}
ksort($sites);
if (!$dry) {
  file_put_contents($file, json_encode(['since' => MeckImportRules::SINCE, 'sites' => $sites], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
}
echo $failed ? 'NOT READ (earlier list kept): ' . implode('; ', $failed) . "\n" : "All sites read.\n";
echo $dry ? "Dry run: nothing written.\n" : "Written: scripts/data/meck-retired-pages.json\n";
