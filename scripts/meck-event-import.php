<?php

/**
 * @file
 * Imports a live county calendar's events into Meck Event (meck_event).
 *
 *   drush php:script scripts/meck-event-import.php -- --dry-run
 *   drush php:script scripts/meck-event-import.php -- --apply
 *
 * Options:
 *   --source=   Live site to read (default https://calendar.mecknc.gov).
 *   --dry-run   Read and report; save nothing (the default).
 *   --apply     Save.
 *   --upcoming  Only events that end today or later (default: events from
 *               July 1, 2026, on; Mike's rule, Dec. 31, 2026).
 *   --all       Every event, whatever its date.
 *   --limit=N   Only the N events that start soonest (Dec. 19, 2026: a few
 *               sample events for a test site).
 *   --again     Also events that are published here already.
 *   --categories=A|B  Only events in these live categories. Adds no category.
 *
 * An event is published only when it passes the publishing checks (Mike's rule,
 * Dec. 28, 2026). One that does not stays a draft, with its list.
 *
 * Reads the live site's JSON:API (node--event, taxonomy_term--events_category,
 * media--acquia_dam_image). Installs the Events category vocabulary when it is
 * missing and copies its terms (same UUIDs). Events keep their live UUID and
 * address, so running again updates them instead of making copies. Images
 * link the same Acquia DAM asset. Program type, age group and facility are
 * matched by term or node title on this site, when it has them.
 */

use Drupal\Core\Config\FileStorage;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;

require_once __DIR__ . '/lib/MeckImportRules.php';

$args = $extra ?? [];
$opt = static function (string $name, $default = NULL) use ($args) {
  foreach ($args as $a) {
    if ($a === "--$name") {
      return TRUE;
    }
    if (str_starts_with($a, "--$name=")) {
      return substr($a, strlen($name) + 3);
    }
  }
  return $default;
};
$source = rtrim((string) $opt('source', 'https://calendar.mecknc.gov'), '/');
$apply = (bool) $opt('apply', FALSE);
$all = (bool) $opt('all', FALSE);
$limit = max(0, (int) $opt('limit', 0));
$etm = \Drupal::entityTypeManager();
$http = \Drupal::httpClient();
$upcoming = (bool) $opt('upcoming', FALSE);
$today = (new \DateTimeImmutable('today', new \DateTimeZone('America/New_York')))->getTimestamp();
// Events that end at this moment or later come over.
$from = $upcoming ? $today : MeckImportRules::since();
$report = [];
$only = array_filter(array_map('trim', explode('|', mb_strtolower((string) $opt('categories', '')))));
// Live categories whose name is another one here.
$same = ['bocc commissioner meeting' => 'Board of County Commissioners'];

echo ($apply ? 'APPLY' : 'DRY RUN') . ": events from $source" . ($all ? ' (all)' : ($upcoming ? ' (ending today or later)' : ' (from ' . MeckImportRules::SINCE . ' on)')) . "\n";

if (!$etm->getStorage('node_type')->load('meck_event')) {
  echo "This site has no Meck Event content type; nothing to do.\n";
  exit(1);
}

// ------------------------------------------------------------ JSON:API.
$get = static function (string $url) use ($http): array {
  for ($try = 1; ; $try++) {
    try {
      $r = $http->get($url, ['timeout' => 60, 'headers' => ['Accept' => 'application/vnd.api+json']]);
      return json_decode((string) $r->getBody(), TRUE) ?: [];
    }
    catch (\GuzzleHttp\Exception\TransferException $e) {
      if ($try >= 4) {
        throw $e;
      }
      sleep(5 * 3 ** ($try - 1));
    }
  }
};
$list = static function (string $path) use ($get, $source): array {
  $items = [];
  $url = $source . $path;
  while ($url) {
    $r = $get($url);
    $items = array_merge($items, $r['data'] ?? []);
    $url = $r['links']['next']['href'] ?? NULL;
  }
  return $items;
};

// ------------------------------------------------- Events category terms.
$vocab = Vocabulary::load('events_category');
if (!$vocab) {
  $data = (new FileStorage(DRUPAL_ROOT . '/../config/default'))->read('taxonomy.vocabulary.events_category');
  if (!$data) {
    echo "No events_category vocabulary in config/default.\n";
    exit(1);
  }
  echo "Events category vocabulary: " . ($apply ? 'installed' : 'would be installed') . ".\n";
  if ($apply) {
    $vocab = Vocabulary::create($data);
    $vocab->save();
  }
}
$terms = $list('/jsonapi/taxonomy_term/events_category?page[limit]=50&sort=weight,name');
$term_ids = [];
$wanted = [];
$made = 0;
foreach ($terms as $t) {
  $name = mb_strtolower(trim($t['attributes']['name']));
  if ($only && !in_array($name, $only, TRUE)) {
    continue;
  }
  $wanted[$t['id']] = TRUE;
  $found = $etm->getStorage('taxonomy_term')->loadByProperties(['uuid' => $t['id']]);
  $term = $found ? reset($found) : NULL;
  if (!$term) {
    $byname = $etm->getStorage('taxonomy_term')->loadByProperties(['vid' => 'events_category', 'name' => $same[$name] ?? trim($t['attributes']['name'])]);
    $term = $byname ? reset($byname) : NULL;
  }
  if (!$term && $only) {
    $report[] = '  ! no category "' . trim($t['attributes']['name']) . '" here';
  }
  elseif (!$term && $apply) {
    $term = Term::create([
      'vid' => 'events_category',
      'uuid' => $t['id'],
      'name' => trim($t['attributes']['name']),
      'weight' => (int) ($t['attributes']['weight'] ?? 0),
      'status' => (int) ($t['attributes']['status'] ?? 1),
    ]);
    $term->save();
    $made++;
  }
  elseif (!$term) {
    $made++;
  }
  $term_ids[$t['id']] = $term?->id();
}
echo 'Event categories on the live site: ' . count($terms) . ", new here: $made.\n";

// ----------------------------------------------------------- Events.
$filter = $all ? '' : '&filter[upcoming][condition][path]=field_event_datetime.end_value&filter[upcoming][condition][operator]=%3E%3D&filter[upcoming][condition][value]=' . $from;
try {
  $events = $list('/jsonapi/node/event?sort=drupal_internal__nid&page[limit]=50&filter[status]=1' . $filter);
}
catch (\Throwable $e) {
  // Some sites refuse a filter on the Smart Date field: read all and filter here.
  $events = $list('/jsonapi/node/event?sort=drupal_internal__nid&page[limit]=50&filter[status]=1');
}
$events = array_values(array_filter($events, static function (array $e) use ($all, $from): bool {
  if ($all) {
    return TRUE;
  }
  foreach ((array) ($e['attributes']['field_event_datetime'] ?? []) as $d) {
    $end = $d['end_value'] ?? $d['value'] ?? NULL;
    if ($end !== NULL && (is_numeric($end) ? (int) $end : strtotime((string) $end)) >= $from) {
      return TRUE;
    }
  }
  return FALSE;
}));
if ($only) {
  $events = array_values(array_filter($events, static fn(array $e): bool => isset($wanted[$e['relationships']['field_event_category']['data']['id'] ?? ''])));
}
if ($limit) {
  $first = static function (array $e) use ($today): int {
    $starts = [];
    foreach ((array) ($e['attributes']['field_event_datetime'] ?? []) as $d) {
      $v = $d['value'] ?? NULL;
      $t = $v === NULL ? NULL : (is_numeric($v) ? (int) $v : strtotime((string) $v));
      $end = $d['end_value'] ?? $v;
      $te = $end === NULL ? NULL : (is_numeric($end) ? (int) $end : strtotime((string) $end));
      if ($t !== NULL && ($te === NULL || $te >= $today)) {
        $starts[] = $t;
      }
    }
    return $starts ? min($starts) : PHP_INT_MAX;
  };
  usort($events, static fn($a, $b) => $first($a) <=> $first($b));
  $events = array_slice($events, 0, $limit);
}
echo 'Events to import: ' . count($events) . "\n";

// Local helpers.
$ts = static fn($v) => $v === NULL || $v === '' ? NULL : (is_numeric($v) ? (int) $v : strtotime((string) $v));
$media_cache = [];
$image = static function (?array $rel) use ($get, $source, $etm, $apply, &$media_cache, &$report): ?int {
  $d = $rel['data'] ?? NULL;
  if (!$d || ($d['type'] ?? '') !== 'media--acquia_dam_image') {
    return NULL;
  }
  if (array_key_exists($d['id'], $media_cache)) {
    return $media_cache[$d['id']];
  }
  try {
    $m = $get("$source/jsonapi/media/acquia_dam_image/{$d['id']}")['data']['attributes'] ?? [];
  }
  catch (\Throwable $e) {
    $report[] = "  ! image {$d['id']} could not be read";
    return $media_cache[$d['id']] = NULL;
  }
  $asset = $m['acquia_dam_asset_id'] ?? NULL;
  if (empty($asset['asset_id'])) {
    return $media_cache[$d['id']] = NULL;
  }
  $found = $etm->getStorage('media')->loadByProperties(['bundle' => 'acquia_dam_image', 'acquia_dam_asset_id.asset_id' => $asset['asset_id']]);
  $media = $found ? reset($found) : NULL;
  if (!$media && $apply) {
    $media = Media::create([
      'bundle' => 'acquia_dam_image',
      'name' => $m['name'] ?? $asset['asset_id'],
      'acquia_dam_asset_id' => ['asset_id' => $asset['asset_id'], 'version_id' => $asset['version_id'] ?? NULL, 'external_id' => $asset['external_id'] ?? NULL],
      'status' => 1,
      'uid' => 1,
    ]);
    $media->save();
  }
  return $media_cache[$d['id']] = $media ? (int) $media->id() : NULL;
};
// A term or node here with the live item's name (program type, age group,
// facility), looked up through the live JSON:API.
$by_name = static function (?array $rel, string $entity_type) use ($get, $source, $etm, &$report): array {
  $out = [];
  $data = $rel['data'] ?? [];
  $data = isset($data['id']) ? [$data] : (array) $data;
  foreach ($data as $d) {
    [$t, $bundle] = explode('--', $d['type']) + [1 => ''];
    try {
      $a = $get("$source/jsonapi/$t/$bundle/{$d['id']}")['data']['attributes'] ?? [];
    }
    catch (\Throwable $e) {
      continue;
    }
    $label = trim((string) ($a['name'] ?? $a['title'] ?? ''));
    $key = $entity_type === 'node' ? 'title' : 'name';
    $found = $label === '' ? [] : $etm->getStorage($entity_type)->loadByProperties([$key => $label]);
    if ($found) {
      $out[] = ['target_id' => reset($found)->id()];
    }
    else {
      $report[] = "  - no local $entity_type \"$label\" ($bundle)";
    }
  }
  return $out;
};
$fields = \Drupal::service('entity_field.manager')->getFieldDefinitions('node', 'meck_event');
$formats = array_keys(filter_formats());
$fmt = static fn(string $want) => in_array('simple', $formats, TRUE) ? 'simple' : (in_array($want, $formats, TRUE) ? $want : 'basic_html');
// No old classes or styles (Mike's rule, Jan. 1, 2027), and no empty ends.
$strip = static fn(string $html): string => trim((string) preg_replace(['/\s(?:class|style|id|data-[\w-]+)="[^"]*"/i', '~</?(?:span|font)\b[^>]*>~i', '~(?:<br\s*/?>|&nbsp;|\s)+(?=</p>)~i', '~<p>\s*</p>~i'], '', $html));
// Typos in place names (Mike, Jan. 1, 2027). The live calendar needs the same.
$places = ['Govenment' => 'Government', 'CMCG' => 'CMGC'];
$seen = [];
// A web address as the words of a link fails the accessibility check.
$words = [
  'Agendas for meetings can be found at:&nbsp;<br>https://mecklenburg.legistar.com/Calendar.aspx on' => 'Agendas for meetings can be found on the <a href="https://mecklenburg.legistar.com/Calendar.aspx">meeting calendar</a> on',
];
$clean = static fn(string $html): string => $strip(strtr($html, $words));
$gate = \Drupal::hasService('meck_publish_checks.gate') ? \Drupal::service('meck_publish_checks.gate') : NULL;
if ($apply) {
  // A sandbox may have no user 1: the first administrator who can sign in.
  $roles = \Drupal::entityQuery('user_role')->condition('is_admin', TRUE)->execute();
  $ids = $roles ? \Drupal::entityQuery('user')->accessCheck(FALSE)->condition('status', 1)->condition('roles', $roles, 'IN')->sort('uid')->range(0, 1)->execute() : [];
  $admin = \Drupal\user\Entity\User::load(1) ?? ($ids ? \Drupal\user\Entity\User::load(reset($ids)) : NULL);
  if ($admin) {
    \Drupal::service('account_switcher')->switchTo($admin);
  }
  if ($gate) {
    // The command line skips the gate by itself. Here it must decide.
    $gate->enforce = TRUE;
  }
  if (\Drupal::hasService('meck_canvas.auto_translate')) {
    // No AI translation until someone asks for it.
    \Drupal::service('meck_canvas.auto_translate')->only([]);
  }
}

$created = $updated = 0;
foreach ($events as $e) {
  $a = $e['attributes'];
  $r = $e['relationships'] ?? [];
  $found = $etm->getStorage('node')->loadByProperties(['uuid' => $e['id']]);
  $node = $found ? reset($found) : NULL;
  $is_new = !$node;
  $when = [];
  foreach ((array) ($a['field_event_datetime'] ?? []) as $d) {
    $start = $ts($d['value'] ?? NULL);
    $end = $ts($d['end_value'] ?? NULL) ?? $start;
    if ($start) {
      $when[] = ['value' => $start, 'end_value' => $end, 'duration' => (int) ($d['duration'] ?? round(($end - $start) / 60)), 'rrule' => NULL, 'rrule_index' => NULL, 'timezone' => (string) ($d['timezone'] ?? '')];
    }
  }
  $cat = $r['field_event_category']['data']['id'] ?? NULL;
  // The same event twice on the live calendar comes over once.
  $same_event = mb_strtolower(trim((string) $a['title'])) . json_encode(array_map(static fn(array $w): array => [$w['value'], $w['end_value']], $when)) . json_encode($a['field_event_address'] ?? NULL);
  if ($when && isset($seen[$same_event])) {
    $report[] = "  - listed twice: " . trim((string) $a['title']) . ' ' . date('Y-m-d', $when[0]['value']) . ($node ? ' (delete /node/' . $node->id() . ')' : '');
    continue;
  }
  $seen[$same_event] = TRUE;
  $values = [
    'title' => trim((string) $a['title']),
    'status' => 1,
    'field_event_datetime' => $when,
    'field_date_time' => array_map(static fn($d) => ['value' => substr((string) $d['value'], 0, 19), 'end_value' => substr((string) ($d['end_value'] ?? $d['value']), 0, 19)], (array) ($a['field_date_time'] ?? [])),
    'field_date_time_description' => $a['field_date_time_description'] ?? NULL,
    'field_dates' => array_map(static fn($d) => ['value' => $d], (array) ($a['field_dates'] ?? [])),
    'field_event_address' => is_array($a['field_event_address'] ?? NULL) ? array_map(static fn($v) => is_string($v) ? strtr($v, $places) : $v, $a['field_event_address']) : NULL,
    'field_details' => isset($a['field_details']['value']) ? ['value' => $clean((string) $a['field_details']['value']), 'summary' => $a['field_details']['summary'] ?? '', 'format' => $fmt((string) ($a['field_details']['format'] ?? 'full_html'))] : NULL,
    'field_summary' => isset($a['field_summary']) ? ['value' => $clean((string) (is_array($a['field_summary']) ? ($a['field_summary']['value'] ?? '') : $a['field_summary'])), 'format' => $fmt('filtered_html')] : NULL,
    'field_public_notice' => (int) !empty($a['field_public_notice']),
    'field_exclude_from_search' => (int) !empty($a['field_exclude_from_search']),
    'field_event_category' => $cat && !empty($term_ids[$cat]) ? ['target_id' => $term_ids[$cat]] : NULL,
  ];
  if ($apply) {
    $values['field_image'] = ($mid = $image($r['field_image'] ?? NULL)) ? ['target_id' => $mid] : NULL;
    $values['field_program_type'] = $by_name($r['field_program_type'] ?? NULL, 'taxonomy_term');
    $values['field_age_group'] = $by_name($r['field_age_group'] ?? NULL, 'taxonomy_term');
    $values['field_facility'] = $by_name($r['field_facility'] ?? NULL, 'node');
  }
  $first = $when ? date('Y-m-d H:i', $when[0]['value']) : 'no date';
  $catname = $cat ? (($t = $term_ids[$cat] ?? NULL) ? Term::load($t)?->label() : 'category (new)') : 'no category';
  echo sprintf("  %s %s | %s | %s\n", $is_new ? 'new ' : 'upd ', $first, $values['title'], $catname);
  if (!$apply) {
    $is_new ? $created++ : $updated++;
    continue;
  }
  if ($is_new) {
    $node = Node::create(['type' => 'meck_event', 'uuid' => $e['id'], 'uid' => \Drupal::currentUser()->id(), 'langcode' => 'en']);
  }
  foreach ($values as $f => $v) {
    if (isset($fields[$f]) || in_array($f, ['title', 'status'], TRUE)) {
      $node->set($f, $v);
    }
  }
  if (!empty($a['path']['alias'])) {
    $node->set('path', ['alias' => $a['path']['alias'], 'pathauto' => 0]);
  }
  $checked = $gate && $gate->applies($node);
  if ($checked && !$is_new && $gate->state($node) === 'published' && !$opt('again', FALSE)) {
    // On the site already. --again brings it over once more.
    continue;
  }
  if ($node->hasField('moderation_state')) {
    $node->set('moderation_state', $checked ? 'draft' : 'published');
  }
  $node->setNewRevision(TRUE);
  $node->setRevisionLogMessage("Imported from $source");
  try {
    if ($checked) {
      $node->setUnpublished();
    }
    $node->save();
    $is_new ? $created++ : $updated++;
    if ($checked) {
      $nid = (int) $node->id();
      $latest = static function () use ($etm, $nid) {
        $s = $etm->getStorage('node');
        $s->resetCache([$nid]);
        return $s->loadRevision($s->getLatestRevisionId($nid));
      };
      $runner = \Drupal::service('meck_publish_checks.runner');
      $needs = $runner->submit($nid);
      $runner->process($nid);
      if ($gate->allowed($latest())) {
        $gate->move($latest(), 'published', 'Published after the publishing checks passed.');
      }
      if ($gate->state($latest()) !== 'published') {
        $report[] = "  ! not published: {$values['title']} (/node/$nid) " . json_encode($needs ?: (\Drupal::service('meck_publish_checks.store')->run($nid)['message'] ?? ''));
      }
    }
  }
  catch (\Throwable $ex) {
    $report[] = "  ! {$a['title']}: " . $ex->getMessage();
  }
}

echo ($apply ? '' : 'Would make ') . "$created new, " . ($apply ? '' : 'would update ') . "$updated updated.\n";
foreach (array_unique($report) as $line) {
  echo "$line\n";
}
echo $apply ? "Re-index: drush search-api:index content\n" : "Dry run only; run again with --apply to save.\n";
