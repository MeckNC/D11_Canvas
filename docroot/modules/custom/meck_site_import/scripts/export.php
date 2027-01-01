<?php

/**
 * @file
 * Runs on a live site over SSH (fetch.sh): prints its published pages.
 *
 * Every published page with its fields and its layout as saved, and the media,
 * terms and pages it uses. Reads only, and saves nothing. No unpublished
 * pages, no fields for staff. One JSON line each, starting with "EX".
 */

$db = \Drupal::database();
$schema = $db->schema();
$all = '';
$out = static function (string $kind, array $d) use (&$all): void {
  $json = json_encode(['kind' => $kind] + $d, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
  $all .= $json;
  print('EX ' . base64_encode(gzdeflate($json, 9)) . "\n");
};
$site = \Drupal::config('system.site');
$out('site', ['name' => $site->get('name'), 'front' => $site->get('page.front')]);
$alias = [];
foreach ($db->query("SELECT path, alias FROM {path_alias} WHERE status = 1 ORDER BY id") as $r) {
  $alias[$r->path] = $r->alias;
}
// Layouts hold objects: turned into arrays without loading any class.
$plain = static function (mixed $v) use (&$plain): mixed {
  if (is_object($v) || is_array($v)) {
    $o = [];
    foreach ((array) $v as $k => $x) {
      $o[preg_replace('/^\0[^\0]*\0/', '', (string) $k)] = $plain($x);
    }
    return $o;
  }
  return $v;
};
$layout = [];
if ($schema->tableExists('node__layout_builder__layout')) {
  foreach ($db->query("SELECT entity_id, layout_builder__layout_section s FROM {node__layout_builder__layout} WHERE deleted = 0 ORDER BY entity_id, delta") as $r) {
    $layout[(int) $r->entity_id][] = $plain(@unserialize($r->s, ['allowed_classes' => FALSE]));
  }
}
$rows = static function (string $prefix) use ($db, $schema): array {
  $found = [];
  foreach ($schema->findTables($prefix . '__%') as $table) {
    $field = substr($table, strlen($prefix) + 2);
    if (!str_starts_with($table, $prefix . '__') || $field === 'layout_builder__layout' || preg_match('/note|internal|schedul|owner|moderation|workflow|revision|comment/i', $field)) {
      continue;
    }
    foreach ($db->query("SELECT * FROM {" . $table . "} WHERE deleted = 0 ORDER BY entity_id, delta") as $r) {
      $row = [];
      foreach ((array) $r as $k => $v) {
        if (str_starts_with($k, $field . '_') && $v !== NULL) {
          $row[substr($k, strlen($field) + 1)] = $v;
        }
      }
      $found[(int) $r->entity_id][$field][] = $row;
    }
  }
  return $found;
};
$fields = $rows('node');
foreach ($db->query("SELECT d.*, n.uuid FROM {node_field_data} d JOIN {node} n ON n.nid = d.nid WHERE d.default_langcode = 1 AND d.status = 1 ORDER BY d.nid") as $r) {
  $nid = (int) $r->nid;
  $out('node', [
    'nid' => $nid,
    'uuid' => $r->uuid,
    'type' => $r->type,
    'title' => $r->title,
    'created' => (int) $r->created,
    'alias' => $alias["/node/$nid"] ?? "/node/$nid",
    'fields' => $fields[$nid] ?? [],
    'layout' => $layout[$nid] ?? [],
  ]);
}
// What the pages use, by UUID or by number.
$pages = $all;
preg_match_all('/(?:target_id|media_id|mid|media|image|fid|id|tid)[\\\\"]*:[\\\\"]*(\d+)/i', $pages, $m);
$ids = array_flip(array_map('intval', $m[1]));
foreach ($db->query("SELECT t.tid, t.vid, t.name, d.uuid FROM {taxonomy_term_field_data} t JOIN {taxonomy_term_data} d ON d.tid = t.tid WHERE t.default_langcode = 1") as $r) {
  if (isset($ids[(int) $r->tid]) || str_contains($pages, (string) $r->uuid)) {
    $out('term', (array) $r);
  }
}
$files = [];
foreach ($db->query("SELECT fid, uri, filename, filemime FROM {file_managed}") as $r) {
  $files[(int) $r->fid] = (array) $r;
}
$media = $rows('media');
foreach ($db->query("SELECT d.mid, d.bundle, d.name, m.uuid FROM {media_field_data} d JOIN {media} m ON m.mid = d.mid WHERE d.default_langcode = 1 AND d.status = 1") as $r) {
  if (!isset($ids[(int) $r->mid]) && !str_contains($pages, (string) $r->uuid)) {
    continue;
  }
  $f = $media[(int) $r->mid] ?? [];
  foreach ($f as $name => $items) {
    foreach ($items as $i => $item) {
      if (isset($item['target_id'], $files[(int) $item['target_id']])) {
        $f[$name][$i]['file'] = $files[(int) $item['target_id']];
      }
    }
  }
  $out('media', (array) $r + ['fields' => $f]);
}
$out('end', []);
