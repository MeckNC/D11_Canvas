<?php

/**
 * @file
 * Explains Canvas "Non-translatable field elements" publish errors.
 *
 * drush php:script scripts/canvas-publish-errors.php -- <node id> [<node id>…]
 *
 * For each node with a Canvas working copy: the validation messages, which
 * translations differ from the saved node, and which fields differ.
 * Read-only: nothing is saved.
 */

use Drupal\canvas\AutoSave\AutoSaveManager;

$ids = array_slice($extra ?? [], 0) ?: [1];
$manager = \Drupal::service(AutoSaveManager::class);
$storage = \Drupal::entityTypeManager()->getStorage('node');
$bundle_info = \Drupal::service('entity_type.bundle.info');

foreach ($ids as $id) {
  $stored = $storage->loadUnchanged($id);
  if (!$stored) {
    echo "Node $id: not found\n";
    continue;
  }
  $info = $bundle_info->getBundleInfo('node')[$stored->bundle()] ?? [];
  echo "\n== Node $id ({$stored->bundle()}): " . $stored->label() . "\n";
  echo 'Default translation affected only: ' . var_export($info['untranslatable_fields.default_translation_affected'] ?? NULL, TRUE) . "\n";
  $draft = $manager->getAutoSaveEntity($stored, TRUE)->entity;
  if (!$draft) {
    echo "No Canvas working copy.\n";
    continue;
  }
  echo 'Draft language: ' . $draft->language()->getId() . ', default revision: ' . var_export($draft->isDefaultRevision(), TRUE) . ', moderation: ' . ($draft->hasField('moderation_state') ? $draft->get('moderation_state')->value : '-') . "\n";
  foreach ($draft->validate() as $v) {
    echo '  Violation [' . $v->getPropertyPath() . '] ' . strip_tags((string) $v->getMessage()) . "\n";
  }
  foreach ($draft->getTranslationLanguages() as $langcode => $language) {
    $t = $draft->getTranslation($langcode);
    $o = $stored->getTranslation($langcode);
    $diff = [];
    foreach ($t->getFields(FALSE) as $name => $field) {
      if ($field->getFieldDefinition()->isComputed() || in_array($name, ['changed', 'revision_timestamp', 'revision_log', 'revision_uid', 'vid', 'revision_translation_affected'], TRUE)) {
        continue;
      }
      if (!$field->equals($o->get($name))) {
        $tr = $field->getFieldDefinition()->isTranslatable() ? 'translatable' : 'shared';
        $diff[] = "$name ($tr)";
      }
    }
    echo "  $langcode: hasTranslationChanges=" . var_export($t->hasTranslationChanges(), TRUE) . '; differs: ' . ($diff ? implode(', ', $diff) : 'nothing') . "\n";
    if (in_array('field_image (translatable)', $diff, TRUE)) {
      echo '     field_image draft: ' . json_encode($t->get('field_image')->getValue()) . "\n";
      echo '     field_image saved: ' . json_encode($o->get('field_image')->getValue()) . "\n";
    }
  }
}
