<?php

/**
 * @file
 * Runs Canvas's publish validation for a node without publishing it.
 *
 * drush php:script scripts/canvas-publish-check.php -- <node id> [<user id>]
 *
 * Read-only: builds the entity the Publish button would save and lists every
 * violation with the constraint that raised it. Saves nothing.
 */

use Drupal\canvas\AutoSave\AutoSaveManager;
use Drupal\canvas\Controller\ApiAutoSaveController;

$id = $extra[0] ?? 1;
$uid = $extra[1] ?? 6;
\Drupal::service('account_switcher')->switchTo(\Drupal\user\Entity\User::load($uid));

$file = \Drupal::service('extension.list.module')->getPath('canvas') . '/src/Controller/ApiAutoSaveController.php';
echo 'Meck publish patch present: ' . (str_contains(file_get_contents($file), 'Meck patch') ? 'yes' : 'NO') . "\n";
$def = \Drupal::service('validation.constraint')->getDefinition('ContentTranslationSynchronizedFields', FALSE);
echo 'Synchronized-fields rule class: ' . ($def['class'] ?? 'none') . "\n";
$stored_check = \Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($id);
$tree_fields = [];
foreach ($stored_check->getFieldDefinitions() as $fname => $fdef) {
  if ($fdef->getType() === 'component_tree') {
    $tree_fields[] = $fname;
  }
}
echo 'Canvas layout fields on this node: ' . ($tree_fields ? implode(', ', $tree_fields) : 'NONE') . "\n";

$stored = \Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($id);
$manager = \Drupal::service(AutoSaveManager::class);
$snapshots = [];
foreach ($stored->getTranslationLanguages() as $langcode => $l) {
  $draft = $manager->getAutoSaveEntity($stored->getTranslation($langcode), TRUE)->entity;
  if ($draft && $draft->language()->getId() === $langcode) {
    $snapshots[] = $draft;
  }
}
echo 'Draft translations: ' . implode(', ', array_map(fn($e) => $e->language()->getId(), $snapshots)) . "\n";
$store = \Drupal::keyValue('canvas.auto_save');
foreach ($snapshots as $draft) {
  $langcode = $draft->language()->getId();
  $raw = $store->get('node:' . $id . ':' . $langcode);
  $when = is_array($raw) && isset($raw['updated']) ? date('M j g:i a', (int) $raw['updated']) : '?';
  $saved = $stored->getTranslation($langcode);
  $fields = [];
  foreach ($draft->getFields(FALSE) as $name => $field) {
    $def = $field->getFieldDefinition();
    if ($def->isComputed() || in_array($name, ['changed', 'revision_timestamp', 'revision_log', 'revision_uid', 'vid', 'nid', 'uuid', 'langcode', 'revision_translation_affected', 'revision_default'], TRUE)) {
      continue;
    }
    if (!$field->equals($saved->get($name))) {
      $fields[] = $name;
    }
  }
  echo "  $langcode draft saved $when; differs from published in: " . ($fields ? implode(', ', $fields) : 'nothing') . "\n";
  if (in_array('canvas_slot_content', $fields, TRUE)) {
    $a = []; foreach ($saved->get('canvas_slot_content') as $item) { $a[$item->uuid] = $item->getValue(); }
    $b = []; foreach ($draft->get('canvas_slot_content') as $item) { $b[$item->uuid] = $item->getValue(); }
    echo '     components: published ' . count($a) . ', draft ' . count($b) . '; added ' . count(array_diff_key($b, $a)) . ', removed ' . count(array_diff_key($a, $b));
    $text = 0; $struct = 0;
    foreach (array_intersect_key($b, $a) as $u => $v) {
      if (($v['inputs'] ?? NULL) != ($a[$u]['inputs'] ?? NULL)) { $text++; }
      foreach (['parent_uuid', 'slot', 'component_id', 'component_version'] as $k) { if (($v[$k] ?? NULL) != ($a[$u][$k] ?? NULL)) { $struct++; break; } }
    }
    echo "; text changed in $text, placement/version changed in $struct\n";
  }
}
if (!$snapshots) {
  return;
}

$controller = \Drupal::classResolver(ApiAutoSaveController::class);
$apply = new \ReflectionMethod($controller, 'applyAutoSaveTranslationSnapshots');
$entity = $apply->invoke($controller, $snapshots);
foreach ($entity->getTranslationLanguages() as $langcode => $l) {
  echo "  $langcode hasTranslationChanges (as saved): " . var_export($entity->getTranslation($langcode)->hasTranslationChanges(), TRUE) . "\n";
}
$check = new \ReflectionMethod($controller, 'getConflictAwareContentEntityViolations');
$violations = $check->invoke($controller, $entity, FALSE);
echo count($violations) . " violation(s) at publish:\n";
foreach ($violations as $v) {
  echo '  [' . get_class($v->getConstraint()) . '] ' . $v->getPropertyPath() . ': ' . strip_tags((string) $v->getMessage()) . "\n";
}
