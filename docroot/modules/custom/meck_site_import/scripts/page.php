<?php

/**
 * @file
 * Shows one copied page from top to bottom: sections, regions and components.
 *
 *   php page.php ~/site-import/bocc/export.txt 251,351 [letters]
 */

[, $file, $want] = $argv;
$letters = (int) ($argv[3] ?? 150);
$want = explode(',', $want);
foreach (file($file) as $line) {
  $d = json_decode(gzinflate(base64_decode(substr($line, 3))), TRUE);
  if ($d['kind'] !== 'node' || !in_array((string) $d['nid'], $want, TRUE)) {
    continue;
  }
  echo "#### $d[nid] $d[type] $d[alias] | $d[title]\n";
  foreach ($d['layout'] as $s) {
    $v = $s['layoutSettings']['values'] ?? [];
    $v = is_array($v) ? $v : (json_decode($v, TRUE) ?: []);
    echo '## ' . str_replace('datum_section:', '', $s['layoutId']) . ' ' . ($v['layout'] ?? '') . ' bg=' . ($v['bgColor'] ?? '') . ' ' . ($s['layoutSettings']['label'] ?? '') . "\n";
    $cs = array_values($s['components']);
    usort($cs, static fn($a, $b) => [$a['region'], $a['weight']] <=> [$b['region'], $b['weight']]);
    foreach ($cs as $c) {
      $x = $c['configuration'];
      $val = is_string($x['values'] ?? NULL) ? json_decode($x['values'], TRUE) : ($x['values'] ?? $x['filters'] ?? []);
      $bits = [];
      $walk = function ($y, $k) use (&$walk, &$bits): void {
        if (is_array($y)) {
          foreach ($y as $q => $z) {
            $walk($z, $q);
          }
        }
        elseif (is_string($y) && !in_array($k, ['uuid', 'thumbnail', 'type', 'bundle', 'format', 'target', 'buttonStyle', 'faStyle'], TRUE) && trim($y) !== '') {
          $bits[] = "$k=" . preg_replace('/\s+/', ' ', $y);
        }
      };
      $walk($val, '');
      echo "  [$c[region]] " . preg_replace('/^datum_block:/', '', $x['id']) . ': ' . mb_substr(implode(' ; ', $bits), 0, $letters) . "\n";
    }
  }
}
