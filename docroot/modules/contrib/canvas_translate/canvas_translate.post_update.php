<?php

/**
 * @file
 * Post update functions for Canvas Translate.
 */

declare(strict_types=1);

use Drupal\canvas\Entity\PageVariant;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\canvas_translate\Service\PageRegionTranslationUpgrade;
use Drupal\canvas_translate\Service\TranslatableFieldGlue;
use Drupal\canvas_translate\Service\TranslationDraftStore;
use Drupal\Core\Config\ConfigDirectoryNotDefinedException;
use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Gives page variants the UUID the config export has for them.
 *
 * Each site's Canvas update creates "theme_<theme>" with its own UUID. A config
 * import of another site's variant then deletes and recreates it, and core
 * deletes the variant's published translations with it. With the UUID from the
 * export, the import updates the variant instead.
 *
 * Core does not allow changing the UUID of a saved config entity, so the config
 * is written directly. Nothing refers to a page variant by its UUID.
 *
 * @see \Drupal\Core\Config\StorageComparer::addChangelistUpdate()
 * @see \Drupal\Core\Config\Entity\ConfigEntityBase::preSave()
 */
function canvas_translate_post_update_0001_align_page_variant_uuids(): void {
  try {
    $sync = \Drupal::service('config.storage.sync');
  }
  catch (ConfigDirectoryNotDefinedException) {
    return;
  }
  $config_factory = \Drupal::configFactory();
  $prefix = \Drupal::entityTypeManager()->getDefinition(PageVariant::ENTITY_TYPE_ID)->getConfigPrefix();
  foreach ($config_factory->listAll($prefix . '.' . PageRegionTranslationUpgrade::VARIANT_ID_PREFIX) as $name) {
    $exported = $sync->read($name);
    $config = $config_factory->getEditable($name);
    if (\is_array($exported) && isset($exported['uuid']) && $exported['uuid'] !== $config->get('uuid')) {
      $config->set('uuid', $exported['uuid'])->save();
    }
  }
  \Drupal::entityTypeManager()->getStorage(PageVariant::ENTITY_TYPE_ID)->resetCache();
}

/**
 * Moves page region translation drafts and approvals to the page variants.
 */
function canvas_translate_post_update_0002_move_page_region_translations(): void {
  \Drupal::service(PageRegionTranslationUpgrade::class)->upgradeAll();
}

/**
 * Keys content translation drafts by component UUID instead of position.
 *
 * A draft keyed `{field}.{delta}.…` lands on the wrong component once one is
 * inserted before it. Each key is mapped onto the component now at that
 * position, which is where publishing would have written it until now. A key
 * whose position no longer exists had nothing to write onto and is dropped.
 */
function canvas_translate_post_update_0003_key_content_drafts_by_uuid(): void {
  $drafts = \Drupal::service(TranslationDraftStore::class);
  $glue = \Drupal::service(TranslatableFieldGlue::class);
  $entity_type_manager = \Drupal::entityTypeManager();
  foreach (\array_keys($drafts->allKeys()) as $key) {
    $parts = \explode(':', (string) $key);
    if (\count($parts) !== 3 || !$entity_type_manager->hasDefinition($parts[0])) {
      continue;
    }
    $entity = $entity_type_manager->getStorage($parts[0])->load($parts[1]);
    $values = $drafts->get($key);
    if (!$entity instanceof ContentEntityInterface || $values === NULL) {
      continue;
    }
    $trees = $glue->treeFieldNames($entity);
    $upgraded = [];
    foreach ($values as $value_key => $text) {
      $segments = \explode('.', (string) $value_key);
      if (\count($segments) < 2 || !\in_array($segments[0], $trees, TRUE) || !\ctype_digit($segments[1])) {
        $upgraded[$value_key] = $text;
        continue;
      }
      $item = $entity->get($segments[0])->get((int) $segments[1]);
      if ($item instanceof ComponentTreeItem) {
        $upgraded[TranslatableFieldGlue::rowKey($segments[0], (string) $item->getUuid(), \array_slice($segments, 2))] = $text;
      }
    }
    if ($upgraded !== $values) {
      $drafts->set($key, $upgraded);
    }
  }
}
