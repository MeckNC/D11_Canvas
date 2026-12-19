<?php

/**
 * @file
 * Post-update functions for Meck Layouts.
 */

declare(strict_types=1);

/**
 * Turns off the old toolbars that core Navigation replaced.
 *
 * Uninstalls Gin Layout Builder (Layout Builder Plus replaces the screen it
 * styled), Gin Toolbar (needed only by Gin Layout Builder), Admin Toolbar
 * (drop-down menus for the old Toolbar) and core Toolbar (hidden while
 * Navigation is on). Admin Toolbar Extra Tools stays: it gives Navigation
 * its Tools menu (Flush all caches, Run cron) and the longer Structure
 * lists. Nothing changes when core Navigation is not installed.
 */
function meck_layouts_post_update_remove_old_toolbars(): string {
  $handler = \Drupal::moduleHandler();
  if (!$handler->moduleExists('navigation')) {
    return 'Core Navigation is not on, so the old toolbars stay.';
  }
  $remove = array_values(array_filter(
    ['gin_lb', 'gin_toolbar', 'admin_toolbar', 'toolbar'],
    [$handler, 'moduleExists'],
  ));
  if (!$remove) {
    return 'The old toolbars are already off.';
  }
  \Drupal::service('module_installer')->uninstall($remove, FALSE);
  return 'Turned off: ' . implode(', ', $remove) . '.';
}
