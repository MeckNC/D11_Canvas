<?php

/**
 * @file
 * Starts a Spanish translation of a node as a copy of its English text.
 * drush php:script es-copy.php -- NID
 */

$node = \Drupal::entityTypeManager()->getStorage('node')->load((int) $extra[0]);
if ($node->hasTranslation('es')) {
  echo "already has es\n";
  return;
}
$values = $node->toArray();
$es = $node->addTranslation('es', $values);
$es->setTitle('[ES] ' . $node->getTitle());
$es->set('path', ['alias' => '', 'pathauto' => 1]);
$node->save();
echo "es added: " . $es->getTitle() . "\n";
