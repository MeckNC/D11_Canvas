<?php

declare(strict_types=1);

namespace Drupal\canvas_translate\Hook;

use Drupal\canvas\Entity\Page;
use Drupal\canvas_translate\ExtensionUrl;
use Drupal\canvas_translate\Service\TranslatableFieldGlue;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Links entity rows to their translation in this module's editor.
 *
 * Listings like the pages view render one row per translation, but the Canvas
 * editor (the "Edit" operation) always opens the original: it strips language
 * prefixes. So a translation row gets "Edit translation" into this module's
 * editor as its primary operation, and "Edit" says what it really opens.
 *
 * Any other entity with Canvas content (e.g. a node using Canvas Override) is
 * translated through core, except for its component strings, which only this
 * module translates. Its rows get "Translate Canvas content", so editors find
 * them from the content listing.
 */
final class EntityOperationHooks {

  public function __construct(
    private readonly AccountInterface $currentUser,
    private readonly TranslatableFieldGlue $glue,
  ) {}

  /**
   * Implements hook_entity_operation().
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity, ?CacheableMetadata $cacheability = NULL): array {
    $page = self::isPageTranslation($entity);
    if (!$page && !$this->hasCanvasContent($entity)) {
      return [];
    }
    $cacheability?->addCacheContexts(['user.permissions']);
    if (!$this->currentUser->hasPermission('translate canvas content')) {
      return [];
    }
    $access = $entity->access('update', return_as_object: TRUE);
    $cacheability?->addCacheableDependency($access);
    if (!$access->isAllowed()) {
      return [];
    }
    if (!$page) {
      // Whether it lists depends on its tree content.
      $cacheability?->addCacheableDependency($entity);
      return [
        'canvas_translate_content' => [
          'title' => new TranslatableMarkup('Translate Canvas content'),
          // A translation's row opens that language; the original's row the
          // entity's overview of every language.
          'url' => ExtensionUrl::forContent(
            $entity->getEntityTypeId(),
            $entity->id(),
            $entity->isDefaultTranslation() ? NULL : $entity->language()->getId(),
          ),
          // Right after core's "Translate" (50).
          'weight' => 51,
        ],
      ];
    }
    return [
      'canvas_translate_edit' => [
        'title' => new TranslatableMarkup('Edit translation'),
        'url' => ExtensionUrl::forPage($entity->id(), $entity->language()->getId()),
        // Before core's "Edit" (10), so it is the dropbutton's primary action.
        'weight' => 0,
      ],
    ];
  }

  /**
   * Whether a non-page entity has component tree content to translate.
   *
   * Its bundle must be translatable, and one of its tree fields non-empty —
   * the same entities the dashboard lists.
   */
  private function hasCanvasContent(EntityInterface $entity): bool {
    if ($entity instanceof Page || !$entity instanceof ContentEntityInterface || !$entity->isTranslatable()) {
      return FALSE;
    }
    foreach ($this->glue->treeFieldNames($entity) as $tree) {
      if (!$entity->get($tree)->isEmpty()) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Implements hook_entity_operation_alter().
   */
  #[Hook('entity_operation_alter')]
  public function entityOperationAlter(array &$operations, EntityInterface $entity, ?CacheableMetadata $cacheability = NULL): void {
    if (self::isPageTranslation($entity) && isset($operations['edit'])) {
      $operations['edit']['title'] = new TranslatableMarkup('Edit original');
    }
  }

  /**
   * Whether the entity is a page translation, not the original.
   */
  private static function isPageTranslation(EntityInterface $entity): bool {
    return $entity instanceof Page && !$entity->isDefaultTranslation();
  }

}
