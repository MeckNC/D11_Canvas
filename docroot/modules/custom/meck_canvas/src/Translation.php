<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\language\Entity\ContentLanguageSettings;

/**
 * Turns on translation for the content types built in Canvas.
 *
 * Canvas translates a page "symmetrically": every language shares the page's
 * sections, and the text of each item is translated. Its own hook sets that
 * up on the sections field once the field is translatable; this marks the
 * type, its title and its sections field translatable. Nothing happens on a
 * site with one language beyond allowing translations later.
 *
 * Kept in code, not in exported config, because the exported config does not
 * have Canvas yet.
 */
final class Translation {

  /**
   * Base fields translated with the page, when the type has them.
   */
  private const BASE_FIELDS = ['title', 'path'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $fieldManager,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Turns translation on; returns type => what changed.
   *
   * @return array<string, string[]>
   */
  public function enable(bool $save): array {
    return $this->enableTypes($this->bundles(), $save);
  }

  /**
   * Text field types translated with a page (0.15.5: News and other types
   * that are not built in Canvas).
   */
  private const TEXT_TYPES = ['string', 'string_long', 'text', 'text_long', 'text_with_summary'];

  /**
   * Turns translation on for these node types; returns type => what changed.
   *
   * Title, path, the Canvas sections field and, with $text, the type's own
   * text fields (for example a News story's Details and Summary).
   *
   * @return array<string, string[]>
   */
  public function enableTypes(array $bundles, bool $save, bool $text = FALSE): array {
    if (!$this->moduleHandler->moduleExists('content_translation')) {
      return ['(site)' => ['Content Translation is not turned on']];
    }
    /** @var \Drupal\content_translation\ContentTranslationManagerInterface $manager */
    $manager = \Drupal::service('content_translation.manager');
    $report = [];
    foreach ($bundles as $bundle) {
      $changes = [];
      $settings = ContentLanguageSettings::loadByEntityTypeBundle('node', $bundle);
      if (!$manager->isEnabled('node', $bundle)) {
        $changes[] = 'translation turned on';
        if ($save) {
          $settings->setLanguageAlterable(TRUE)->setDefaultLangcode('site_default')->save();
          $manager->setEnabled('node', $bundle, TRUE);
        }
      }
      $definitions = $this->fieldManager->getFieldDefinitions('node', $bundle);
      foreach (self::BASE_FIELDS as $name) {
        if (isset($definitions[$name]) && !$definitions[$name]->isTranslatable()) {
          $changes[] = "$name translatable";
          if ($save) {
            $definitions[$name]->getConfig($bundle)->setTranslatable(TRUE)->save();
          }
        }
      }
      foreach ($definitions as $name => $definition) {
        if ($text && str_starts_with($name, 'field_') && in_array($definition->getType(), self::TEXT_TYPES, TRUE) && !$definition->isTranslatable()) {
          $changes[] = "$name translatable";
          if ($save) {
            $definition->getConfig($bundle)->setTranslatable(TRUE)->save();
          }
        }
        if ($definition->getType() === ComponentTreeItem::PLUGIN_ID && !$definition->isTranslatable()) {
          $changes[] = "$name translatable (one layout, translated text)";
          if ($save) {
            $definition->getConfig($bundle)->setTranslatable(TRUE)->save();
          }
        }
      }
      if ($changes) {
        $report[$bundle] = $changes;
      }
    }
    if ($save && $report) {
      $this->fieldManager->clearCachedFieldDefinitions();
      $this->entityTypeManager->clearCachedDefinitions();
    }
    return $report;
  }

  /**
   * Turns on translation for Canvas pages (canvas_page), as Canvas
   * Translate's status check asks (0.18.4, Dec. 19, 2026): the bundle, and
   * its title, description, components, URL alias and image.
   *
   * @return string[]
   *   What changed (or would change).
   */
  public function enablePages(bool $save): array {
    if (!$this->moduleHandler->moduleExists('content_translation') || !$this->entityTypeManager->hasDefinition('canvas_page')) {
      return [];
    }
    /** @var \Drupal\content_translation\ContentTranslationManagerInterface $manager */
    $manager = \Drupal::service('content_translation.manager');
    $changes = [];
    if (!$manager->isEnabled('canvas_page', 'canvas_page')) {
      $changes[] = 'translation turned on';
      if ($save) {
        ContentLanguageSettings::loadByEntityTypeBundle('canvas_page', 'canvas_page')->setLanguageAlterable(TRUE)->setDefaultLangcode('site_default')->save();
        $manager->setEnabled('canvas_page', 'canvas_page', TRUE);
      }
    }
    $definitions = $this->fieldManager->getFieldDefinitions('canvas_page', 'canvas_page');
    foreach (['title', 'description', 'components', 'path', 'image'] as $name) {
      if (isset($definitions[$name]) && !$definitions[$name]->isTranslatable()) {
        $changes[] = "$name translatable";
        if ($save) {
          $definitions[$name]->getConfig('canvas_page')->setTranslatable(TRUE)->save();
        }
      }
    }
    if ($save && $changes) {
      $this->fieldManager->clearCachedFieldDefinitions();
      $this->entityTypeManager->clearCachedDefinitions();
    }
    return $changes;
  }

  /**
   * Node types with a Canvas sections field.
   *
   * @return string[]
   */
  private function bundles(): array {
    $map = $this->fieldManager->getFieldMapByFieldType(ComponentTreeItem::PLUGIN_ID);
    $bundles = [];
    foreach ($map['node'] ?? [] as $field) {
      $bundles = array_merge($bundles, array_keys($field['bundles']));
    }
    sort($bundles);
    return array_values(array_unique($bundles));
  }

}
