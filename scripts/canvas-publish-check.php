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
