<?php

/**
 * @file
 * Finds helper classes in the theme's USWDS stylesheet that nothing uses.
 *
 * Read-only: it changes no file, page or setting. Run it on each site, since
 * editors may have typed a class on one site only:
 *   drush php:script scripts/meck-unused-css.php
 *   drush php:script scripts/meck-unused-css.php -- --pages=/folder/of/html
 *   ... -- --list=/tmp/unused.txt --used=/tmp/used.txt
 *
 * A class counts as used, and stays, when its name is anywhere in: the code
 * (every County module, and the contributed modules and themes that are on),
 * any text in the database (drafts and old versions too), or the saved pages
 * given with --pages. Another stylesheet that styles a class does not use it. It also stays when
 * code seems to build it from parts ('margin-top-' plus a number). Component
 * classes (usa-...) are never listed.
 */

declare(strict_types=1);

$opt = [];
foreach ($extra ?? [] as $arg) {
  if (preg_match('/^--(\w+)=(.*)$/', (string) $arg, $m)) {
    $opt[$m[1]] = $m[2];
  }
}
ini_set('memory_limit', '2G');
$root = DRUPAL_ROOT;
$sheet = $root . '/themes/custom/meck_uswds/assets/css/uswds.css';
$css = preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($sheet));

// Rules: [start, end, selector]. At-rules that hold rules are walked into.
$rules = [];
$walk = function (int $from, int $to) use (&$walk, &$rules, $css): void {
  while ($from < $to) {
    $open = strpos($css, '{', $from);
    if ($open === FALSE || $open >= $to) {
      return;
    }
    $head = substr($css, $from, $open - $from);
    if (($semi = strrpos($head, ';')) !== FALSE) {
      $from += $semi + 1;
      $head = substr($head, $semi + 1);
    }
    for ($depth = 1, $i = $open + 1; $depth && $i < $to; $i++) {
      $depth += $css[$i] === '{' ? 1 : ($css[$i] === '}' ? -1 : 0);
    }
    if (preg_match('/^\s*@(media|supports|layer|container)/', $head)) {
      $walk($open + 1, $i - 1);
    }
    elseif (!str_starts_with(ltrim($head), '@')) {
      $rules[] = [$from, $i, trim($head)];
    }
    $from = $i;
  }
};
$walk(0, strlen($css));

$classes_in = static function (string $selector): array {
  preg_match_all('/\.((?:\\\\.|[A-Za-z0-9_-])+)/', $selector, $m);
  return array_map(static fn(string $c): string => preg_replace('/\\\\(.)/', '$1', $c), $m[1]);
};
$candidates = [];
foreach ($rules as [, , $selector]) {
  foreach ($classes_in($selector) as $class) {
    // Component classes, and states that scripts switch on.
    if (!preg_match('/^(usa|is|has|js)-/', $class)) {
      $candidates[$class] = '';
    }
  }
}

// Marks every candidate named in a text; the first place found is kept.
$look = static function (string $text, string $where) use (&$candidates): void {
  $text = str_replace(['\\:', '\\/', '\\.'], [':', '/', '.'], $text);
  if (preg_match_all('/[A-Za-z0-9][A-Za-z0-9_:.\/-]*[A-Za-z0-9]/', $text, $m)) {
    foreach (array_unique($m[0]) as $token) {
      if (($candidates[$token] ?? NULL) === '') {
        $candidates[$token] = $where;
      }
    }
  }
};

// 1. Code. The stylesheet itself and the USWDS source are left out.
$parts = [];
$files = 0;
$off = static function (string $path) use ($root): bool {
  static $on = NULL;
  $on ??= array_map(static fn($e): string => $e->getPath() . '/', [
    ...array_values(\Drupal::moduleHandler()->getModuleList()),
    ...array_values(\Drupal::service('theme_handler')->listInfo()),
  ]);
  $path = substr($path, strlen($root) + 1);
  if (!preg_match('~^(modules/contrib|themes)/~', $path) || preg_match('~^themes/(custom/meck_uswds|contrib/uswds)/~', $path)) {
    return FALSE;
  }
  foreach ($on as $dir) {
    if (str_starts_with($path, $dir)) {
      return FALSE;
    }
  }
  return TRUE;
};
$skip = '~/(node_modules|tests?|\.git|vendor|files|meck_fontawesome/fontawesome|mecknc-search[^/]*)/|uswds(\.min)?\.css|/uswds/(assets|dist|packages)/|/core/~';
foreach (["$root/modules", "$root/themes", "$root/libraries", "$root/profiles", dirname($root) . '/config'] as $dir) {
  if (!is_dir($dir)) {
    continue;
  }
  foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = $file->getPathname();
    if (preg_match($skip, $path) || $file->getSize() > 3000000 || !preg_match('/\.(php|module|inc|install|theme|twig|js|mjs|ts|yml|html|json|txt)$/', $path) || $off($path)) {
      continue;
    }
    $files++;
    $text = (string) file_get_contents($path);
    $look($text, 'code: ' . str_replace($root . '/', '', $path));
    // 'margin-top-' and `margin-top-${n}` and margin-top-{{ n }}.
    if (!str_ends_with($path, 'uswds.min.js') && preg_match('~/(custom|uswds)/~', $path) && preg_match_all('/([a-z][a-z0-9]*(?:[:-][a-z0-9]+)*[:-])(?=[\'"`]\s*[.~+]|\$\{|\{\{|\'\s*~|\{\$)/', $text, $m)) {
      foreach ($m[1] as $part) {
        $parts[$part] ??= str_replace($root . '/', '', $path);
      }
    }
  }
}

// 2. The database: every text column, except caches and logs.
$db = \Drupal::database();
$rows = 0;
foreach ($db->schema()->findTables('%') as $table) {
  if (preg_match('/^(cache|watchdog|sessions|semaphore|queue|batch|flood|search_|locales|router|key_value_expire|users|ai_log)/', $table)) {
    continue;
  }
  $columns = [];
  foreach ($db->query("SHOW COLUMNS FROM `$table`")->fetchAll() as $column) {
    if (preg_match('/char|text|blob|json/i', $column->Type) && !in_array($column->Field, ['uuid', 'langcode', 'bundle', 'hash'], TRUE)) {
      $columns[] = "`{$column->Field}`";
    }
  }
  if ($columns) {
    foreach ($db->query('SELECT ' . implode(',', $columns) . " FROM `$table`", [], ['fetch' => \PDO::FETCH_NUM]) as $row) {
      $rows++;
      $look(implode(' ', array_map('strval', $row)), 'content: ' . $table);
    }
  }
}

// 3. Saved pages, as visitors get them.
$pages = !empty($opt['pages']) ? (glob(rtrim($opt['pages'], '/') . '/*') ?: []) : [];
foreach ($pages as $page) {
  $look((string) file_get_contents($page), 'page: ' . basename($page));
}

// 4. Built from parts.
foreach ($candidates as $class => $where) {
  if ($where === '') {
    foreach ($parts as $part => $path) {
      if (strlen($part) > 3 && str_starts_with($class, $part) && !str_contains(substr($class, strlen($part)), ':')) {
        $candidates[$class] = 'maybe built in code: ' . $part . '… in ' . $path;
        break;
      }
    }
  }
}

$unused = array_keys(array_filter($candidates, static fn(string $w): bool => $w === ''));
$flip = array_flip($unused);
$drop = [];
foreach ($rules as [$start, $end, $selector]) {
  // A rule goes only when each of its selectors needs an unused class.
  $keep = FALSE;
  foreach (preg_split('/,(?![^(]*\))/', $selector) as $one) {
    $keep = $keep || !array_filter($classes_in($one), static fn(string $c): bool => isset($flip[$c]));
  }
  if (!$keep) {
    $drop[] = [$start, $end];
  }
}
$left = $css;
foreach (array_reverse($drop) as [$start, $end]) {
  $left = substr_replace($left, '', $start, $end - $start);
}
$size = static fn(string $s): string => round(strlen($s) / 1024) . ' KB (' . round(strlen(gzencode($s, 6)) / 1024, 1) . ' KB sent)';
$prefixed = static fn(string $c): bool => str_contains($c, ':');
$tidy = static fn(string $s): string => preg_replace('/\s+/', ' ', $s);
print "Looked in $files code files, $rows database rows, " . count($pages) . " pages.\n";
print count($candidates) . ' helper classes: ' . count($unused) . ' unused (' . count(array_filter($unused, $prefixed)) . " for a screen size or hover), " . (count($candidates) - count($unused)) . " stay.\n";
print 'Rules: ' . count($rules) . ', would go: ' . count($drop) . ".\n";
print 'Stylesheet: ' . $size($tidy($css)) . ' -> ' . $size($tidy($left)) . "\n";
$why = [];
foreach ($candidates as $class => $where) {
  if ($where !== '') {
    $why[strtok($where, ':')][] = $class;
  }
}
foreach ($why as $kind => $list) {
  print str_pad("Stay, $kind:", 28) . count($list) . "\n";
}
foreach (['list' => $unused, 'used' => array_map(static fn(string $c): string => "$c\t$candidates[$c]", array_keys(array_filter($candidates)))] as $key => $lines) {
  if (!empty($opt[$key])) {
    sort($lines);
    file_put_contents($opt[$key], implode("\n", $lines) . "\n");
  }
}
