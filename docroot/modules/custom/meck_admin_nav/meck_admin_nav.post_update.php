<?php

/**
 * @file
 * Post updates for meck_admin_nav.
 */

declare(strict_types=1);

/**
 * Content list: the Language filter starts on English (1.7.0).
 *
 * Each translation was its own row, so a page translated into Spanish and
 * Vietnamese showed three times. Editors can still pick another language or
 * "- Any -" in the filter.
 */
function meck_admin_nav_post_update_content_list_english(): string {
  $config = \Drupal::configFactory()->getEditable('views.view.content');
  $key = 'display.default.display_options.filters.langcode';
  $filter = $config->get($key);
  if (!is_array($filter)) {
    return 'The Content view has no Language filter; nothing changed.';
  }
  $filter['value'] = ['***LANGUAGE_site_default***' => '***LANGUAGE_site_default***'];
  $config->set($key, $filter)->save();
  return 'The Content list now starts on English.';
}
