<?php

/**
 * @file
 * Shows which fields of a node's Canvas draft differ from the live page
 * (moved to the newest component versions). drush php:script draft-diff.php -- NID
 */

use Drupal\canvas\AutoSave\AutoSaveManager;

$nid = (int) ($extra[0] ?? 0);
$node = \Drupal::entityTypeManager()->getStorage('node')->load($nid);
$sources = \Drupal::service('Drupal\canvas\ComponentSource\ComponentSourceManager');
foreach ($node->getFieldDefinitions() as $name => $d) {
  if ($d->getType() === 'component_tree' && !$node->get($name)->isEmpty()) {
    $sources->updateComponentInstances($node->get($name));
  }
}
$manager = \Drupal::service(AutoSaveManager::class);
$draft = $manager->getAutoSaveEntity($node)->entity;
$n = new \ReflectionMethod(AutoSaveManager::class, 'normalizeEntity');
$h = new \ReflectionMethod(AutoSaveManager::class, 'generateHash');
$a = $n->invoke(NULL, $node);
$b = $n->invoke(NULL, $draft);
foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
  $ha = isset($a[$k]) ? $h->invoke(NULL, [$a[$k]]) : '-';
  $hb = isset($b[$k]) ? $h->invoke(NULL, [$b[$k]]) : '-';
  if ($ha !== $hb) {
    echo "DIFF $k\n";
    if ($k === 'canvas_slot_content' || str_contains($k, 'canvas')) {
      $la = $a[$k] ?? []; $lb = $b[$k] ?? [];
      foreach ($la as $i => $item) {
        if (json_encode($item) !== json_encode($lb[$i] ?? NULL)) {
          echo "  item $i live: " . substr(json_encode($item), 0, 300) . "\n";
          echo "  item $i draft: " . substr(json_encode($lb[$i] ?? NULL), 0, 300) . "\n";
        }
      }
    }
    else {
      echo '  live: ' . substr(json_encode($a[$k] ?? NULL), 0, 200) . "\n  draft: " . substr(json_encode($b[$k] ?? NULL), 0, 200) . "\n";
    }
  }
}
echo "done\n";
