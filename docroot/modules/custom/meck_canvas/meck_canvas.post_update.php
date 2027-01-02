<?php

/**
 * @file
 * Post updates for Meck Canvas.
 */

declare(strict_types=1);

use Drupal\language\Entity\ContentLanguageSettings;

/**
 * Turns on translation for Canvas pages (Canvas Translate status error).
 */
function meck_canvas_post_update_canvas_page_translation(): string {
  $changes = \Drupal::service('meck_canvas.translation')->enablePages(TRUE);
  return $changes ? 'Canvas pages: ' . implode(', ', $changes) . '.' : 'Canvas pages were already translatable.';
}

/**
 * Lets Canvas publish layout changes on translated nodes.
 *
 * Canvas shares a page's layout (which components, in what order) across
 * all its translations and stores only the text per language. With content
 * translation's "Hide non translatable fields on translation forms" on,
 * Drupal refuses to save the original language when that shared layout
 * changes, so publishing showed "Non-translatable field elements can only be
 * changed when updating the original language." Canvas turns this setting
 * off for its own Canvas pages; this does the same for every node type that
 * has a Canvas layout field.
 */
function meck_canvas_post_update_shared_layout_translation(): string {
  $field_manager = \Drupal::service('entity_field.manager');
  $changed = [];
  foreach (array_keys(\Drupal::service('entity_type.bundle.info')->getBundleInfo('node')) as $bundle) {
    $has_tree = FALSE;
    foreach ($field_manager->getFieldDefinitions('node', $bundle) as $definition) {
      if ($definition->getType() === 'component_tree') {
        $has_tree = TRUE;
        break;
      }
    }
    if (!$has_tree) {
      continue;
    }
    $settings = ContentLanguageSettings::loadByEntityTypeBundle('node', $bundle);
    if ($settings->getThirdPartySetting('content_translation', 'untranslatable_fields_hide')) {
      $settings->setThirdPartySetting('content_translation', 'untranslatable_fields_hide', FALSE)->save();
      $changed[] = $bundle;
    }
  }
  \Drupal::service('entity_type.bundle.info')->clearCachedBundles();
  return $changed ? 'Shared Canvas layouts can now be published on: ' . implode(', ', $changed) . '.' : 'No node type needed a change.';
}

/**
 * AI Translate uses the County prompt and glossary (0.25.0).
 *
 * @see \Drupal\meck_canvas\Glossary
 */
function meck_canvas_post_update_county_translation_prompt(): string {
  return \Drupal\meck_canvas\Glossary::apply();
}

/**
 * Page summaries are translated with the page (0.25.0).
 *
 * field_summary (the summary under the page title) was the same in every
 * language: it was not set as translatable. This makes it translatable on
 * every content type set up for translation; the next translation run
 * translates it.
 */
function meck_canvas_post_update_translatable_summary(): string {
  if (!\Drupal::moduleHandler()->moduleExists('content_translation')) {
    return 'Content translation is not on.';
  }
  $manager = \Drupal::service('content_translation.manager');
  $changed = [];
  foreach (array_keys(\Drupal::service('entity_type.bundle.info')->getBundleInfo('node')) as $bundle) {
    if (!$manager->isEnabled('node', $bundle)) {
      continue;
    }
    $field = \Drupal\field\Entity\FieldConfig::loadByName('node', $bundle, 'field_summary');
    if ($field && !$field->isTranslatable()) {
      $field->setTranslatable(TRUE)->save();
      $changed[] = $bundle;
    }
  }
  return $changed ? 'Summary translatable on: ' . implode(', ', $changed) . '.' : 'Summaries were already translatable.';
}

/**
 * Saves the starting translation glossary (0.26.0).
 *
 * The County terms, plus the County names from the style checker, become the
 * list on Appearance > MeckNC Translation Glossary.
 */
function meck_canvas_post_update_glossary_config(): string {
  $config = \Drupal::configFactory()->getEditable(\Drupal\meck_canvas\Glossary::CONFIG);
  if ($config->isNew()) {
    $defaults = \Drupal\meck_canvas\Glossary::defaults();
    $config->set('keep', $defaults['keep'])->set('terms', $defaults['terms'])->save();
  }
  return \Drupal\meck_canvas\Glossary::apply();
}

/**
 * Clears saved "Non-translatable field elements" errors (0.26.1).
 *
 * Canvas keeps the errors from each page's Page data check and shows them
 * again at every publish, until that page's Page data is edited again. The
 * ones saved before 0.25.0 (when core's synchronized-fields rule still ran on
 * Canvas pages) kept blocking publishing. This removes those messages; any
 * other saved error stays.
 */
function meck_canvas_post_update_clear_translation_rule_errors(): string {
  $store = \Drupal::keyValue('canvas.form_violations');
  $messages = [
    'Non-translatable field elements can only be changed when updating the original language.',
    'Non-translatable field elements can only be changed when updating the current revision.',
  ];
  $cleared = 0;
  foreach ($store->getAll() as $key => $violations) {
    if (!$violations instanceof \Symfony\Component\Validator\ConstraintViolationListInterface) {
      continue;
    }
    $kept = new \Symfony\Component\Validator\ConstraintViolationList();
    foreach ($violations as $violation) {
      if (in_array((string) $violation->getMessage(), $messages, TRUE)) {
        $cleared++;
        continue;
      }
      $kept->add($violation);
    }
    if ($kept->count() === 0) {
      $store->delete($key);
    }
    elseif ($kept->count() !== $violations->count()) {
      $store->set($key, $kept);
    }
  }
  return $cleared ? "Cleared $cleared saved translation-rule errors." : 'No saved translation-rule errors.';
}

/**
 * Content admins may save sections as patterns (0.30.0).
 */
function meck_canvas_post_update_patterns_for_content_admins(): string {
  $report = \Drupal::service('meck_canvas.roles')->apply(TRUE);
  return 'Roles updated: ' . implode(', ', array_keys(array_filter($report, static fn($r) => !empty($r[0]) || !empty($r[1])))) . '.';
}

/**
 * Shared content in the library (0.30.0).
 */
function meck_canvas_post_update_shared_content_component(): string {
  \Drupal::service('plugin.manager.block')->clearCachedDefinitions();
  $manager = \Drupal::service(\Drupal\canvas\ComponentSource\ComponentSourceManager::class);
  if (method_exists($manager, 'generateComponents')) {
    $manager->generateComponents();
  }
  $report = \Drupal::service('meck_canvas.library')->sort(TRUE);
  return 'Library sorted: ' . count($report['folders']) . ' folders.';
}

/**
 * Translated dates (0.33.6, Mike, Dec. 20, 2026).
 *
 * Saves the translation prompt with the new date rule, then queues every page
 * with a translation that still holds an English date ("Aug. 6, 2026",
 * "July 15, 2026") so it is translated again. Run
 * "drush meck-canvas:translate-now" (or wait for cron) to work the queue.
 * Text a person marked as reviewed keeps their translation.
 */
function meck_canvas_post_update_translated_dates(): string {
  $applied = \Drupal\meck_canvas\Glossary::apply();
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $nids = $storage->getQuery()->accessCheck(FALSE)->execute();
  $queue = \Drupal::queue(\Drupal\meck_canvas\AutoTranslate::QUEUE);
  $queued = [];
  foreach (array_chunk($nids, 50) as $chunk) {
    foreach ($storage->loadMultiple($chunk) as $node) {
      $default = $node->getUntranslated()->language()->getId();
      $languages = [];
      foreach ($node->getTranslationLanguages(FALSE) as $code => $language) {
        $text = json_encode($node->getTranslation($code)->toArray(), JSON_UNESCAPED_UNICODE);
        if (\Drupal\meck_canvas\Glossary::hasEnglishDate((string) $text)) {
          $languages[] = $code;
        }
      }
      if ($languages && $default === 'en') {
        $queue->createItem(['nid' => (int) $node->id(), 'languages' => $languages]);
        $queued[] = $node->id() . ' (' . implode(', ', $languages) . ')';
      }
    }
    $storage->resetCache($chunk);
  }
  return $applied . ' ' . ($queued ? count($queued) . ' pages queued to translate again: ' . implode('; ', $queued) . '.' : 'No translations with English dates.');
}

/**
 * Adds the "Page status" column to the Content page (0.37.0).
 */
function meck_canvas_post_update_page_status_column(): string {
  \Drupal::service('views.views_data')->clear();
  return \Drupal\meck_canvas\Plugin\views\field\PageStatus::addColumn();
}

/**
 * Ready-made patterns keep the page's margins (0.38.2, Mike, Dec. 26, 2026).
 *
 * Changes only the section around each pattern, from Full width to One
 * column, so words and settings the team changed stay as they are.
 */
function meck_canvas_post_update_patterns_page_margins(): string {
  $builder = \Drupal::service('meck_canvas.pattern_builder');
  $converter = \Drupal::service('meck_canvas.layout_converter');
  $storage = \Drupal::entityTypeManager()->getStorage('pattern');
  $one = 'sdc.meck_layouts.meck_one_column';
  $done = [];
  foreach (array_keys($builder->definitions()) as $id) {
    $pattern = $storage->load($id);
    $version = NULL;
    foreach ($converter->convertSections($builder->sections($id))['tree'] as $item) {
      if ($item['component_id'] === $one && empty($item['parent_uuid'])) {
        $version = $item['component_version'];
      }
    }
    if (!$pattern || !$version) {
      continue;
    }
    $tree = $pattern->getComponentTree()->getValue();
    $changed = FALSE;
    foreach ($tree as &$item) {
      if ($item['component_id'] === 'sdc.meck_layouts.meck_full_width' && empty($item['parent_uuid'])) {
        $item['component_id'] = $one;
        $item['component_version'] = $version;
        $changed = TRUE;
      }
    }
    unset($item);
    if (!$changed) {
      continue;
    }
    $pattern->setComponentTree($tree);
    if (count($pattern->getTypedData()->validate()) === 0) {
      $pattern->save();
      $done[] = $id;
    }
  }
  return $done ? 'Patterns updated: ' . implode(', ', $done) . '.' : 'No patterns to update.';
}

/**
 * Official text is translated exactly, not simply (0.38.5).
 */
function meck_canvas_post_update_record_translation_rule(): string {
  return \Drupal\meck_canvas\Glossary::apply();
}

/**
 * Takes the Acquia CMS starter kit off the site and keeps its media types.
 */
function meck_canvas_post_update_starter_kit_removal(): string {
  $done = \Drupal\meck_canvas\StarterKitRemoval::run();
  return $done['modules']
    ? 'Removed: ' . implode(', ', $done['modules']) . '. Kept and released: ' . count($done['released']) . ' settings.'
    : 'The starter kit was not on this site.';
}

/**
 * Turns on Meck Tabs, which the Canvas Tabs use (0.42.0).
 *
 * Canvas adds Tabs and Tab to the library at the next cache rebuild.
 *
 * @see \Drupal\meck_canvas\Hook\CanvasHooks::sortNewComponents()
 */
function meck_canvas_post_update_canvas_tabs(): string {
  if (\Drupal::moduleHandler()->moduleExists('meck_tabs')) {
    return 'Meck Tabs was already on.';
  }
  \Drupal::service('module_installer')->install(['meck_tabs']);
  return 'Meck Tabs is on.';
}

/**
 * Offers the air quality components in the library (0.44.0).
 */
function meck_canvas_post_update_air_quality_components(): string {
  $on = [];
  $storage = \Drupal::entityTypeManager()->getStorage('component');
  foreach (['current', 'stations', 'recent', 'weather', 'camera', 'map'] as $name) {
    $component = $storage->load("block.maq_$name");
    if ($component && !$component->status()) {
      $component->enable()->save();
      \Drupal::service(\Drupal\canvas\ComponentIncompatibilityReasonRepository::class)->removeReason($component->getComponentSource()->getPluginId(), "block.maq_$name");
      $on[] = $name;
    }
  }
  if ($on) {
    \Drupal::service('meck_canvas.library')->sort(TRUE);
  }
  return $on ? 'Air quality components are on: ' . implode(', ', $on) . '.' : 'The air quality components were on, or are not on this site.';
}
