<?php

/**
 * @file
 * Makes the theme's USWDS stylesheet from the full one, without unused classes.
 *
 *   php scripts/meck-trim-css.php
 *
 * Reads the full stylesheet (sass/uswds.full.css in the meck_uswds theme) and
 * the list of removed classes (scripts/data/uswds-removed-classes.txt), then
 * writes assets/css/uswds.css, minified. To bring a class back, delete its line
 * from the list and run this again. To bring everything back, copy the full
 * stylesheet over assets/css/uswds.css. After a new USWDS build, save the build
 * as sass/uswds.full.css and run this.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/meck-css.php';

$theme = dirname(__DIR__) . '/docroot/themes/custom/meck_uswds';
$full = (string) file_get_contents($theme . '/sass/uswds.full.css');
$list = array_filter(explode("\n", (string) file_get_contents(MECK_CSS_REMOVED)));
if (strlen($full) < 100000 || !$list) {
  exit("The full stylesheet or the list of removed classes is missing. Nothing was changed.\n");
}
[$css, $rules] = meck_css_trim(preg_replace('~/\*.*?\*/~s', '', $full), $list);
$css = meck_css_minify($css);
file_put_contents($theme . '/assets/css/uswds.css', $css);
$size = static fn(string $s): string => round(strlen($s) / 1024) . ' KB (' . round(strlen(gzencode($s, 6)) / 1024, 1) . ' KB sent)';
print count($list) . " classes, $rules rules removed. " . $size($full) . ' -> ' . $size($css) . "\n";
