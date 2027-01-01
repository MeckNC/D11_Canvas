<?php

/**
 * @file
 * Shows what each kind of old component holds in a copied site (fetch.sh).
 *
 *   php kinds.php ~/site-import/bocc/export.txt [kinds] [letters] [examples]
 */

[, $file] = $argv;
$only = $argv[2] ?? '.';
$letters = (int) ($argv[3] ?? 60);
$examples = (int) ($argv[4] ?? 3);
$seen = $count = [];
foreach (file($file) as $line) {
  $d = json_decode(gzinflate(base64_decode(substr($line, 3))), TRUE);
  if ($d['kind'] === 'media' && preg_match("/$only/", 'media')) {
    $parts = [['configuration' => ['id' => 'media ' . $d['bundle']] + $d]];
  }
  elseif ($d['kind'] === 'node') {
    $parts = [['configuration' => ['id' => 'fields ' . $d['type']] + $d['fields']]];
    foreach ($d['layout'] as $s) {
      $parts[] = ['configuration' => ['id' => 'layout ' . $s['layoutId'], 's' => $s['layoutSettings']]];
      $parts = array_merge($parts, array_values($s['components']));
    }
  }
  else {
    continue;
  }
  foreach ($parts as $c) {
    $conf = $c['configuration'];
    $kind = $conf['id'];
    if (!preg_match("/$only/", $kind)) {
      continue;
    }
    $count[$kind] = ($count[$kind] ?? 0) + 1;
    $walk = function ($v, string $path) use (&$walk, &$seen, $kind, $letters): void {
      if (is_string($v) && preg_match('/^[\[{]/', $v) && is_array($json = json_decode($v, TRUE))) {
        $v = $json;
      }
      if (is_array($v)) {
        foreach ($v as $k => $x) {
          $walk($x, $path . '.' . (ctype_digit((string) $k) ? '#' : (preg_match('/^[0-9a-f-]{36}$/', (string) $k) ? 'UUID' : $k)));
        }
        return;
      }
      $v = is_bool($v) ? ($v ? 'TRUE' : 'FALSE') : (string) $v;
      $seen[$kind][$path][mb_substr(preg_replace('/\s+/', ' ', $v), 0, $letters)] = 1;
    };
    $walk($conf, '');
  }
}
ksort($seen);
foreach ($seen as $kind => $paths) {
  echo "== $kind x$count[$kind]\n";
  foreach ($paths as $path => $values) {
    if (!preg_match('/^\.(id|provider|label_display|label|context_mapping.*)$/', $path)) {
      echo " $path (" . count($values) . '): ' . implode(' | ', array_slice(array_keys($values), 0, $examples)) . "\n";
    }
  }
}
