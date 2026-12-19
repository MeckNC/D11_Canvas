<?php

/**
 * @file
 * Shows what the Acquia DAM API returns about named faces (read only).
 *
 *   drush php:script scripts/dam-face-probe.php -- "Jane Smith"
 *   drush php:script scripts/dam-face-probe.php -- "" <asset-id>
 *
 * Uses the site's existing DAM connection (the site token; never printed).
 * Searches for photos with a named face, then lists every field in one
 * asset's API answer whose name or value mentions faces or people, and
 * tries the extra "expand" options that could carry face names. Changes
 * nothing in the DAM or in Drupal.
 */

$name = trim((string) ($extra[0] ?? ''));
$assetId = trim((string) ($extra[1] ?? ''));

/** @var \Drupal\acquia_dam\Client\AcquiaDamClient $client */
$client = \Drupal::service('acquia_dam.client.factory')->getSiteClient();

$out = static function (string $line): void {
  echo $line . "\n";
};

$expandSets = [
  'standard' => ['metadata', 'metadata_info', 'file_properties'],
];
$searches = $name !== ''
  ? ["af:{$name}", "FacialRecognition:{$name}", "\"{$name}\""]
  : ['afup:false', 'FacialRecognitionUnnamedPerson:false', 'afup:true'];

if ($assetId === '') {
  $out('1. Searching for photos with faces');
  foreach ($searches as $q) {
    try {
      $r = $client->search($q, '-created_date', 5, 0, $expandSets['standard']);
      $items = $r['items'] ?? [];
      $out(sprintf('   %-45s %d found (total %s)', $q, count($items), $r['total_count'] ?? '?'));
      if ($items && $assetId === '') {
        $assetId = (string) $items[0]['id'];
        $out('   using asset ' . $assetId . ' (' . ($items[0]['filename'] ?? '') . ')');
      }
    }
    catch (\Throwable $e) {
      $out(sprintf('   %-45s error: %s', $q, substr($e->getMessage(), 0, 160)));
    }
  }
}
if ($assetId === '') {
  $out('No photo found. Name a face in the DAM (Asset Digest > Name this person), then pass that name.');
  return;
}

$walk = static function (array $data, string $path, callable $walk, array &$hits): void {
  foreach ($data as $k => $v) {
    $p = $path === '' ? (string) $k : "$path.$k";
    $keyHit = (bool) preg_match('/face|person|people|recogn|rekogn/i', (string) $k);
    if (is_array($v)) {
      if ($keyHit) {
        $hits[] = "$p = " . substr(json_encode($v, JSON_UNESCAPED_SLASHES), 0, 300);
      }
      $walk($v, $p, $walk, $hits);
    }
    elseif ($keyHit || (is_string($v) && preg_match('/face|recogn/i', $v))) {
      $hits[] = "$p = " . substr(var_export($v, TRUE), 0, 200);
    }
  }
};

$out("\n2. Asset $assetId: fields that mention faces or people");
$tries = [
  'metadata,metadata_info,file_properties,embeds,security',
  'metadata,metadata_info,file_properties,embeds,security,facial_recognition',
  'faces',
  'people',
  'facial_recognition',
  'face_tags',
  'ai_tags',
];
foreach ($tries as $expand) {
  try {
    $response = $client->get('/v2/assets/' . rawurlencode($assetId) . '?expand=' . $expand);
    $data = json_decode((string) $response->getBody(), TRUE) ?: [];
    $hits = [];
    $walk($data, '', $walk, $hits);
    $out(sprintf('   expand=%s: HTTP %d, top-level keys: %s', $expand, $response->getStatusCode(), implode(', ', array_keys($data))));
    foreach ($hits as $h) {
      $out('     ' . $h);
    }
    if ($expand === $tries[0]) {
      $fields = array_keys($data['metadata']['fields'] ?? []);
      $out('     metadata fields: ' . ($fields ? implode(', ', $fields) : '(none)'));
    }
  }
  catch (\Throwable $e) {
    $code = method_exists($e, 'getResponse') && $e->getResponse() ? $e->getResponse()->getStatusCode() : '-';
    $out(sprintf('   expand=%s: refused (HTTP %s)', $expand, $code));
  }
}
$out("\nDone. Nothing was changed.");
