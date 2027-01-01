<?php

/**
 * @file
 * Post updates for CheckMeck Waste Search.
 */

declare(strict_types=1);

/**
 * Lets webmasters change the items (2.1.0).
 */
function meck_waste_search_post_update_edit_items(): string {
  \Drupal::moduleHandler()->loadInclude('meck_waste_search', 'install');
  _meck_waste_search_roles();
  return 'Webmasters can change the waste search items on the Solid Waste site.';
}
