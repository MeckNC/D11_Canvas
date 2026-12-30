<?php

/**
 * @file
 * Downloads the County's Google fonts, so the sites serve them themselves.
 *
 *   php scripts/meck-fonts.php
 *
 * Writes docroot/modules/custom/meck_typography/fonts/*.woff2 and
 * css/meck-fonts.css: the same files and rules Google sends to a current
 * browser. Run it again to get newer versions, or after a family or weight is
 * added below (and to SelfHosted::FAMILIES). All four families have an open
 * license (SIL Open Font License) that allows this.
 */

declare(strict_types=1);

$families = [
  'Roboto:ital,wght@0,400;0,600;0,700;1,400;1,700',
  'Lato:ital,wght@0,300;0,400;0,700;1,300;1,400',
  'Merriweather:ital,wght@0,300;0,400;0,700;1,300;1,400;1,700',
  'Roboto+Mono:ital,wght@0,300;0,400;0,700;1,400',
];
$module = dirname(__DIR__) . '/docroot/modules/custom/meck_typography';
$get = static function (string $url): string {
  // Google sends WOFF2 only to browsers that it knows can read it.
  $agent = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';
  $data = file_get_contents($url, FALSE, stream_context_create(['http' => ['header' => "User-Agent: $agent\r\n", 'timeout' => 30]]));
  if (!is_string($data) || $data === '') {
    exit("Could not download $url. Nothing more was changed.\n");
  }
  return $data;
};
$css = $get('https://fonts.googleapis.com/css2?family=' . implode('&family=', $families) . '&display=swap');
preg_match_all('~/\* ([a-z-]+|\[\d+\]) \*/\s*(@font-face \{.*?\})~s', $css, $faces, PREG_SET_ORDER);
if (count($faces) < 40) {
  exit("Google's answer was not as expected. Nothing was changed.\n");
}
$files = [];
$out = "/* Made by scripts/meck-fonts.php. Do not edit. */\n";
foreach ($faces as [, $subset, $face]) {
  preg_match("/font-family: '([^']+)'/", $face, $family);
  preg_match('/font-style: (\w+)/', $face, $style);
  preg_match('/font-weight: (\d+)/', $face, $weight);
  preg_match('~https://fonts\.gstatic\.com/[^)]+\.woff2~', $face, $url);
  if (!isset($files[$url[0]])) {
    // A variable font is one file for every weight.
    $name = strtolower(str_replace(' ', '-', $family[1])) . '-' . trim($subset, '[]') . ($style[1] === 'italic' ? '-italic' : '');
    $files[$url[0]] = in_array("$name.woff2", $files, TRUE) ? "$name-$weight[1].woff2" : "$name.woff2";
  }
  $out .= preg_replace('/\s+/', ' ', str_replace($url[0], '../fonts/' . $files[$url[0]], $face)) . "\n";
}
$data = array_map($get, array_combine(array_keys($files), array_keys($files)));
is_dir("$module/fonts") || mkdir("$module/fonts");
array_map('unlink', glob("$module/fonts/*.woff2") ?: []);
foreach ($files as $url => $name) {
  file_put_contents("$module/fonts/$name", $data[$url]);
}
file_put_contents("$module/css/meck-fonts.css", $out);
print count($faces) . ' rules, ' . count($files) . ' files, ' . round(array_sum(array_map('strlen', $data)) / 1024) . " KB.\n";
