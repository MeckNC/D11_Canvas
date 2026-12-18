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

// Language menu.
$id = 'meck_uswds_language_menu';
if (!\Drupal\block\Entity\Block::load($id)) {
  \Drupal\block\Entity\Block::create([
    'id' => $id,
    'theme' => 'meck_uswds',
    'region' => 'header_utility_nav',
    'weight' => -20,
    'plugin' => 'language_block:language_interface',
    'settings' => ['id' => 'language_block:language_interface', 'label' => 'Language', 'label_display' => '0', 'provider' => 'language'],
    'visibility' => [],
  ])->save();
  echo "language menu placed\n";
}
