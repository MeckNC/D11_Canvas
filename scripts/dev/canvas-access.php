<?php

/**
 * @file
 * Canvas access for one user on one node.
 * drush php:script canvas-access.php -- USERNAME NID
 */

$account = user_load_by_name($extra[0]);
$nid = (int) $extra[1];
\Drupal::service('account_switcher')->switchTo($account);
$am = \Drupal::service('access_manager');
$params = ['entity_type' => 'node', 'entity' => $nid];
foreach (['canvas.boot.entity', 'canvas.api.layout.get', 'canvas.api.layout.patch', 'canvas.api.auto-save.post'] as $route) {
  try {
    $r = $am->checkNamedRoute($route, str_contains($route, 'auto-save') ? [] : $params, $account, TRUE);
    printf("%-28s %s %s\n", $route, $r->isAllowed() ? 'ALLOWED' : 'denied', method_exists($r, 'getReason') ? (string) $r->getReason() : '');
  }
  catch (\Throwable $e) {
    printf("%-28s error %s\n", $route, $e->getMessage());
  }
}
$flags = ['patterns' => 'administer patterns', 'brandKit' => 'administer brand kit', 'codeComponents' => 'administer code components', 'contentTemplates' => 'administer content templates', 'publishChanges' => 'publish auto-saves', 'folders' => 'administer folders', 'components' => 'administer components', 'pageTemplate' => 'administer page template'];
foreach ($flags as $k => $p) {
  printf("%-18s %s\n", $k, $account->hasPermission($p) ? 'yes' : 'no');
}
