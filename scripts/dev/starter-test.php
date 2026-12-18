<?php

/**
 * @file
 * Creates a throwaway County page, reports its Canvas sections, deletes it.
 */

$node = \Drupal::entityTypeManager()->getStorage('node')->create(['type' => 'meck_page', 'title' => 'Starter test (delete me)', 'status' => 0, 'uid' => 1]);
$node->save();
$tree = $node->get('canvas_slot_content');
foreach ($tree as $item) {
  printf("%s | %s\n", $item->getComponentId(), $item->getLabel() ?? '-');
}
printf("items: %d, nid %d\n", count($tree), $node->id());
$node->delete();
echo "deleted\n";
