<?php

/**
 * @file
 * Round trip of the Canvas text extractor with a stand-in translator that
 * prefixes "[ES] ". drush php:script extractor-test.php -- NID
 */

$node = \Drupal::entityTypeManager()->getStorage('node')->load((int) $extra[0]);
$es = $node->getTranslation('es');
$extractor = \Drupal::service('ai_translate.text_extractor');
$meta = array_values(array_filter($extractor->extractTextMetadata($es), fn($m) => $m['field_type'] === 'component_tree'));
printf("text pieces from Canvas: %d\n", count($meta));
foreach (array_slice($meta, 0, 4) as $m) {
  printf("  %s | %s\n", implode('/', $m['parents']), mb_substr(strip_tags($m['value']), 0, 60));
}
foreach ($meta as &$m) {
  $m['translated'] = ['value' => preg_replace('/>([^<\s])/u', '>[ES] $1', '<x>' . $m['value'], 1)];
  $m['translated']['value'] = substr($m['translated']['value'], 3);
}
unset($m);
$extractor->insertTextMetadata($es, $meta);
$node->save();
$node = \Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($node->id());
$en = $node->get('canvas_slot_content');
$es = $node->getTranslation('es')->get('canvas_slot_content');
foreach ($es as $d => $item) {
  $i = $item->getInputs();
  if (isset($i['text'])) {
    $t = is_array($i['text']) ? ($i['text']['value'] ?? '') : $i['text'];
    printf("es item %d text starts: %s\n", $d, mb_substr(strip_tags($t), 0, 50));
    $e = $en->get($d)->getInputs()['text'];
    $e = is_array($e) ? ($e['value'] ?? '') : $e;
    printf("en item %d text starts: %s\n", $d, mb_substr(strip_tags($e), 0, 50));
    break;
  }
}
printf("same items in both: %s\n", count($en) === count($es) ? 'yes' : 'no');
