<?php

/**
 * @file
 * Shows what one or more live pages are made of, from a copied site.
 *
 *   php page.php ~/site-import/aq/export.txt 186,306 [letters]
 */

[, $file, $nids] = $argv;
$letters = (int) ($argv[3] ?? 200);
foreach (file($file) as $line) {
  $d = json_decode(gzinflate(base64_decode(substr($line, 3))), TRUE);
  if ($d['kind'] !== 'node' || !in_array((string) $d['nid'], explode(',', $nids), TRUE)) {
    continue;
  }
  echo "== $d[nid] $d[type] $d[title] $d[alias]\n";
  foreach ($d['layout'] as $s) {
    echo '-- ' . preg_replace('/^datum_section:/', '', $s['layoutId']) . "\n";
    $parts = array_values($s['components']);
    usort($parts, static fn(array $a, array $b): int => [$a['region'], $a['weight']] <=> [$b['region'], $b['weight']]);
    foreach ($parts as $c) {
      $v = $c['configuration']['values'] ?? $c['configuration']['filters'] ?? [];
      $v = is_string($v) ? json_decode($v, TRUE) : $v;
      $words = [];
      array_walk_recursive($v, static function ($x, $k) use (&$words): void {
        if (is_string($x) && $x !== '' && !in_array($k, ['format', 'uuid', 'heading', 'displayHeading', 'faStyle', 'color', 'buttonStyle', 'target', 'highlight', 'type', 'bundle', 'thumbnail', 'thumbnail_url'], TRUE)) {
          $words[] = preg_replace('/\s+/', ' ', $x);
        }
      });
      echo "$c[region] " . preg_replace('/^datum_block:/', '', $c['configuration']['id']) . ': ' . mb_substr(implode(' | ', $words), 0, $letters) . "\n";
    }
  }
}
