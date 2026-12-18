<?php

/**
 * @file
 * IDE setup for localization: search stays English, language menu in the
 * header's top bar.
 */

// Search: index English only until Solr has the other languages' settings.
$index = \Drupal\search_api\Entity\Index::load('content');
if ($index) {
  $settings = $index->get('datasource_settings');
  foreach (['entity:node', 'entity:taxonomy_term'] as $ds) {
    if (isset($settings[$ds])) {
      $settings[$ds]['languages'] = ['default' => FALSE, 'selected' => ['en']];
    }
  }
  $index->set('datasource_settings', $settings);
  $index->save();
  echo "search: English only\n";
}

// The language menu is in the theme's banner; remove the block placed earlier.
\Drupal\block\Entity\Block::load('meck_uswds_language_menu')?->delete();
echo "language menu block removed\n";
