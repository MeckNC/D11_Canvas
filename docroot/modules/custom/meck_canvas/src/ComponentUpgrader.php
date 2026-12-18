<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\canvas\AutoSave\AutoSaveManager;
use Drupal\canvas\ComponentSource\ComponentSourceManager;
use Drupal\canvas\Entity\ComponentTreeEntityInterface;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItemList;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Entity\RevisionLogInterface;
use Drupal\Core\Entity\RevisionableInterface;

/**
 * Moves saved Canvas pages and parts to the newest component versions.
 *
 * Canvas saves which version of a component each item was placed with. When
 * a component changes (a new setting, a renamed choice), opening a page's
 * editor updates its items and keeps the result as an unpublished draft, so
 * "Review changes" fills with drafts nobody made. Running this after each
 * component release saves those updates for every page at once.
 *
 * A page or part with unpublished changes is left alone, unless the changes
 * are only such updates (a draft made by opening the editor): then the
 * updates are saved and the empty draft discarded.
 */
final class ComponentUpgrader {

  /**
   * Config entities that hold a component tree.
   */
  private const CONFIG_TYPES = ['content_template', 'pattern', 'page_region'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ComponentSourceManager $sources,
    private readonly AutoSaveManager $autoSave,
  ) {}

  /**
   * Updates every tree; returns lines for the report.
   *
   * @return array{updated: string[], drafts: string[], kept: string[], current: int}
   */
  public function upgrade(bool $save): array {
    $report = ['updated' => [], 'drafts' => [], 'kept' => [], 'current' => 0];
    $drafts = $this->autoSave->getAllAutoSaveList(FALSE, FALSE);
    foreach ($this->entities() as $entity) {
      $trees = $this->trees($entity);
      $changed = FALSE;
      foreach ($trees as $tree) {
        $changed = $this->sources->updateComponentInstances($tree) || $changed;
      }
      if (!$changed) {
        $report['current']++;
        continue;
      }
      if ($entity instanceof ComponentTreeEntityInterface && $trees) {
        $entity->setComponentTree($trees[0]->getValue());
      }
      $label = $this->label($entity);
      $entry = $drafts[AutoSaveManager::getAutoSaveKey($entity)] ?? NULL;
      if ($entry !== NULL) {
        // A draft holding real changes stays as it is; one that holds only
        // these updates (opening the editor makes it) is replaced.
        if (!$this->sameAsDraft($entity, $entry)) {
          $report['kept'][] = $label;
          continue;
        }
        $report['drafts'][] = $label;
      }
      $report['updated'][] = $label;
      if (!$save) {
        continue;
      }
      if ($entity instanceof RevisionableInterface && $entity->getEntityType()->isRevisionable()) {
        $entity->setNewRevision(TRUE);
        if ($entity instanceof RevisionLogInterface) {
          $entity->setRevisionLogMessage('Moved to the newest component versions (no content change).');
          $entity->setRevisionCreationTime(\Drupal::time()->getRequestTime());
        }
      }
      $entity->save();
      if ($entry !== NULL) {
        $this->autoSave->delete($entity);
      }
    }
    return $report;
  }

  /**
   * Names the items of saved pages for the Layers panel (see ItemLabels).
   *
   * Pages with unpublished changes are left alone: saving them now would make
   * those changes conflict. Their items are named when they are published.
   *
   * @return array{named: string[], kept: string[]}
   */
  public function labels(bool $save): array {
    $report = ['named' => [], 'kept' => []];
    $drafts = $this->autoSave->getAllAutoSaveList(FALSE, FALSE);
    foreach ($this->entities() as $entity) {
      if (!$entity instanceof FieldableEntityInterface) {
        continue;
      }
      $before = [];
      foreach ($this->trees($entity) as $tree) {
        foreach ($tree as $item) {
          $before[] = $item->getLabel();
        }
      }
      ItemLabels::apply($entity);
      $after = [];
      foreach ($this->trees($entity) as $tree) {
        foreach ($tree as $item) {
          $after[] = $item->getLabel();
        }
      }
      if ($before === $after) {
        continue;
      }
      $label = $this->label($entity);
      if (isset($drafts[AutoSaveManager::getAutoSaveKey($entity)])) {
        $report['kept'][] = $label;
        continue;
      }
      $report['named'][] = $label;
      if ($save) {
        if ($entity instanceof RevisionableInterface) {
          $entity->setNewRevision(FALSE);
        }
        $entity->setSyncing(TRUE);
        $entity->save();
      }
    }
    return $report;
  }

  /**
   * Every saved entity that holds a component tree.
   *
   * @return \Generator<\Drupal\Core\Entity\EntityInterface>
   */
  private function entities(): \Generator {
    foreach (self::CONFIG_TYPES as $type) {
      if (!$this->entityTypeManager->hasDefinition($type)) {
        continue;
      }
      yield from $this->entityTypeManager->getStorage($type)->loadMultiple();
    }
    $fields = \Drupal::service('entity_field.manager')->getFieldMapByFieldType(ComponentTreeItem::PLUGIN_ID);
    foreach ($fields as $type => $names) {
      if (in_array($type, self::CONFIG_TYPES, TRUE)) {
        continue;
      }
      $storage = $this->entityTypeManager->getStorage($type);
      $ids = [];
      foreach (array_keys($names) as $name) {
        $ids += $storage->getQuery()->accessCheck(FALSE)->exists($name . ".component_id")->execute();
      }
      foreach (array_chunk(array_values($ids), 50) as $chunk) {
        yield from $storage->loadMultiple($chunk);
        $storage->resetCache($chunk);
      }
    }
  }

  /**
   * The entity's component trees.
   *
   * @return \Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItemList[]
   */
  private function trees(EntityInterface $entity): array {
    if ($entity instanceof ComponentTreeEntityInterface) {
      return [$entity->getComponentTree()];
    }
    $trees = [];
    if ($entity instanceof FieldableEntityInterface) {
      foreach ($entity->getFieldDefinitions() as $name => $definition) {
        if ($definition->getType() === ComponentTreeItem::PLUGIN_ID && !$entity->get($name)->isEmpty()) {
          $list = $entity->get($name);
          \assert($list instanceof ComponentTreeItemList);
          $trees[] = $list;
        }
      }
    }
    return $trees;
  }

  /**
   * TRUE when a draft holds exactly the updated entity.
   *
   * Uses Canvas's own comparison (the hash its drafts are stored with), so a
   * draft with any change of a person's is never taken for an empty one.
   */
  private function sameAsDraft(EntityInterface $entity, array $entry): bool {
    $hash = $entry['data_hash'] ?? NULL;
    if (!is_string($hash)) {
      return FALSE;
    }
    try {
      $normalize = new \ReflectionMethod(AutoSaveManager::class, 'normalizeEntity');
      $generate = new \ReflectionMethod(AutoSaveManager::class, 'generateHash');
      $mine = [$generate->invoke(NULL, $normalize->invoke(NULL, $entity))];
      // Canvas's editor drafts leave the revision note out.
      if ($entity instanceof FieldableEntityInterface && $entity->hasField('revision_log')) {
        $copy = clone $entity;
        $copy->set('revision_log', NULL);
        $mine[] = $generate->invoke(NULL, $normalize->invoke(NULL, $copy));
      }
    }
    catch (\Throwable) {
      return FALSE;
    }
    foreach ($mine as $one) {
      if (is_string($one) && hash_equals($hash, $one)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * A label for the report.
   */
  private function label(EntityInterface $entity): string {
    return sprintf('%s %s "%s"', $entity->getEntityTypeId(), $entity->id(), $entity->label());
  }

}
