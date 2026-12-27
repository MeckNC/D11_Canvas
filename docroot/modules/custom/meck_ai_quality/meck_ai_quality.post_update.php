<?php

/**
 * @file
 * Post updates for Meck AI Quality.
 */

declare(strict_types=1);

/**
 * Removes the Justify button from every CKEditor 5 text format.
 *
 * Justified text is not allowed on County sites (Dec. 19, 2026). Left,
 * center and right stay; text already saved as justified becomes
 * left-aligned the next time it is saved.
 */
function meck_ai_quality_post_update_no_justify(): string {
  $changed = [];
  foreach (\Drupal::entityTypeManager()->getStorage('editor')->loadMultiple() as $editor) {
    /** @var \Drupal\editor\EditorInterface $editor */
    if ($editor->getEditor() !== 'ckeditor5') {
      continue;
    }
    $settings = $editor->getSettings();
    $alignments = $settings['plugins']['ckeditor5_alignment']['enabled_alignments'] ?? NULL;
    $items = $settings['toolbar']['items'] ?? [];
    $newItems = array_values(array_filter($items, static fn($i) => $i !== 'alignment:justify'));
    if ((is_array($alignments) && in_array('justify', $alignments, TRUE)) || $newItems !== $items) {
      if (is_array($alignments)) {
        $settings['plugins']['ckeditor5_alignment']['enabled_alignments'] = array_values(array_diff($alignments, ['justify']));
      }
      $settings['toolbar']['items'] = $newItems;
      $editor->setSettings($settings)->save();
      $changed[] = $editor->id();
    }
  }
  return $changed ? 'Justify removed from: ' . implode(', ', $changed) . '.' : 'No text format offered Justify.';
}

/**
 * Adds the "Speed" column to the Content page (A12).
 */
function meck_ai_quality_post_update_speed_column(): string {
  \Drupal::service('views.views_data')->clear();
  return \Drupal\meck_ai_quality\Plugin\views\field\PageSpeed::addColumn();
}

/**
 * Adds the "Health" column to the Content page.
 */
function meck_ai_quality_post_update_health_column(): string {
  \Drupal::service('views.views_data')->clear();
  \Drupal::service('plugin.manager.views.field')->clearCachedDefinitions();
  return \Drupal\meck_ai_quality\Plugin\views\field\HealthColumn::addColumn();
}

/**
 * Forgets page checks that skipped the content for staff with quick-edit links.
 *
 * They could say "0 errors" about a page nobody had looked at. Cron checks the
 * pages again, or run drush meck-ai:check-pages.
 */
function meck_ai_quality_post_update_recheck_pages(): string {
  \Drupal::keyValue('meck_ai_quality_check')->deleteAll();
  \Drupal::state()->delete('meck_ai_quality.checks_queued');
  return 'Earlier page checks were removed. Run "drush meck-ai:check-pages" to check every page now.';
}

/**
 * Forgets page checks that called a page's own title an empty heading.
 */
function meck_ai_quality_post_update_recheck_titles(): string {
  \Drupal::keyValue('meck_ai_quality_check')->deleteAll();
  \Drupal::state()->delete('meck_ai_quality.checks_queued');
  return 'Run "drush meck-ai:check-pages" to check every page now.';
}
