<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\FieldableEntityInterface;

/**
 * Locked parts of a page (0.30.0, Mike, Dec. 20, 2026).
 *
 * Someone with "Lock page parts" locks a component on a page, such as a
 * department's required hero or contact block. Editors without that
 * permission cannot change, move or remove it: the editor shows it as
 * locked, and publishing is refused if it changed (LockedConstraint).
 * Everything else on the page stays editable.
 */
final class Locks {

  public const STORE = 'meck_canvas_locks';
  public const PERMISSION = 'lock page parts';

  public static function key(EntityInterface $entity): string {
    return $entity->getEntityTypeId() . ':' . $entity->id();
  }

  /**
   * The locked components of a page: uuid => label.
   *
   * @return array<string, string>
   */
  public static function get(EntityInterface $entity): array {
    if ($entity->isNew()) {
      return [];
    }
    return array_map(static fn($l) => (string) ($l['label'] ?? ''), (array) (\Drupal::keyValue(self::STORE)->get(self::key($entity)) ?? []));
  }

  public static function set(EntityInterface $entity, string $uuid, string $label, bool $locked): void {
    $store = \Drupal::keyValue(self::STORE);
    $all = (array) ($store->get(self::key($entity)) ?? []);
    if ($locked) {
      $all[$uuid] = ['label' => mb_substr($label, 0, 120), 'uid' => (int) \Drupal::currentUser()->id(), 'time' => \Drupal::time()->getRequestTime()];
    }
    else {
      unset($all[$uuid]);
    }
    $all ? $store->set(self::key($entity), $all) : $store->delete(self::key($entity));
  }

  /**
   * The component tree items of an entity, by uuid, as comparable arrays.
   *
   * @return array<string, array>
   */
  public static function items(FieldableEntityInterface $entity): array {
    $out = [];
    foreach ($entity->getFields(FALSE) as $items) {
      if ($items->getFieldDefinition()->getType() !== ComponentTreeItem::PLUGIN_ID) {
        continue;
      }
      foreach ($items as $item) {
        $value = $item->getValue();
        $inputs = $value['inputs'] ?? '';
        $out[(string) ($value['uuid'] ?? '')] = [
          'component_id' => (string) ($value['component_id'] ?? ''),
          'parent_uuid' => (string) ($value['parent_uuid'] ?? ''),
          'slot' => (string) ($value['slot'] ?? ''),
          'inputs' => is_string($inputs) ? (json_decode($inputs, TRUE) ?? $inputs) : $inputs,
        ];
      }
    }
    return $out;
  }

  /**
   * Locked components that changed, were moved or removed: uuid => label.
   *
   * @return array<string, string>
   */
  public static function changed(FieldableEntityInterface $entity, FieldableEntityInterface $original): array {
    $locked = self::get($entity);
    if (!$locked) {
      return [];
    }
    $now = self::items($entity);
    $before = self::items($original);
    $out = [];
    foreach ($locked as $uuid => $label) {
      if (!isset($before[$uuid])) {
        continue;
      }
      if (!isset($now[$uuid]) || $now[$uuid] != $before[$uuid]) {
        $out[$uuid] = $label;
      }
    }
    return $out;
  }

}
