<?php

/**
 * @file
 * Writes patches/canvas-layer-names.patch for the installed Canvas release.
 *
 *   php scripts/canvas-layer-names.php docroot/modules/contrib/canvas patches/canvas-layer-names.patch
 *
 * The Layers panel shows an item's own name (e.name) before its component
 * type's name. Used by scripts/ide-canvas-update.sh. Exit 1 when the
 * expression is not found.
 */

[, $dir, $out] = $argv + [NULL, NULL, NULL];
$re = '/if\(`type`in (\w+)\)\{let\[(\w+)\]=\1\.type\.split\(`@`\);return (\w+)\?\.\[\2\]\?\.name\|\|`Component`/';
foreach (glob("$dir/ui/dist/assets/index-*.js") as $file) {
  $js = file_get_contents($file);
  if (!preg_match($re, $js)) {
    continue;
  }
  $new = preg_replace($re, 'if(`type`in $1){let[$2]=$1.type.split(`@`);return $1.name||$3?.[$2]?.name||`Component`', $js, 1);
  $rel = substr($file, strlen($dir) + 1);
  $a = tempnam(sys_get_temp_dir(), 'a');
  $b = tempnam(sys_get_temp_dir(), 'b');
  file_put_contents($a, $js);
  file_put_contents($b, $new);
  $diff = (string) shell_exec('diff -u ' . escapeshellarg($a) . ' ' . escapeshellarg($b));
  unlink($a);
  unlink($b);
  $diff = preg_replace('/^--- .*$/m', "--- a/$rel", $diff, 1);
  $diff = preg_replace('/^\+\+\+ .*$/m', "+++ b/$rel", $diff, 1);
  if ($out) {
    file_put_contents($out, $diff);
  }
  echo "   found in $rel\n";
  exit(0);
}
fwrite(STDERR, "The Layers name expression was not found in this Canvas release.\n");
exit(1);
