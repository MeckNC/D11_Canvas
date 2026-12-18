<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\layout_builder\Entity\LayoutEntityDisplayInterface;

/**
 * Moves pages of an original content type to its Meck type, and retires
 * Layout Builder where Canvas has taken over.
 *
 * A page keeps its node ID, address, revisions, workflow state and the
 * values of every field both types have.
 */
final class TypeMover {

  /**
   * Each original content type and the Meck type that replaces it.
   */
  public const MOVES = [
    'facility' => 'meck_facility',
    'global' => 'meck_global',
    'news' => 'meck_news',
    'page' => 'meck_page',
    'service' => 'meck_service',
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly Connection $database,
  ) {}

  /**
   * Moves the pages of one content type to another.
   *
   * @return array{ids: int[], dropped: array<string, int>, problems: string[]}
   *   The pages, the number of pages with a value in each field the new type
   *   lacks (those values are left out), and what stopped the move.
   */
  public function move(string $from, string $to, bool $save): array {
    $result = ['ids' => [], 'dropped' => [], 'problems' => []];
    $types = $this->entityTypeManager->getStorage('node_type');
    if (!$types->load($from) || !$types->load($to)) {
      $result['problems'][] = "$from or $to is not a content type here";
      return $result;
    }
    $result['ids'] = array_map('intval', $this->database->select('node', 'n')
      ->fields('n', ['nid'])
      ->condition('type', $from)
      ->orderBy('nid')
      ->execute()
      ->fetchCol());
    if ($result['ids'] === []) {
      return $result;
    }

    $old = $this->fields($from);
    $new = $this->fields($to);
    foreach ($old as $name => $field) {
      if (isset($new[$name]) && $new[$name]->getType() !== $field->getType()) {
        $result['problems'][] = "$name is a {$field->getType()} field in $from and a {$new[$name]->getType()} field in $to";
      }
    }
    $tables = $this->tables($old);
    foreach (array_diff_key($old, $new) as $name => $field) {
      $count = (int) $this->database->select($tables[$name][0], 't')
        ->condition('bundle', $from)
        ->countQuery()
        ->execute()
        ->fetchField();
      if ($count) {
        $result['dropped'][$name] = $count;
      }
    }
    if (!$save || $result['problems']) {
      return $result;
    }

    $transaction = $this->database->startTransaction();
    try {
      foreach (['node', 'node_field_data'] as $table) {
        $this->database->update($table)->fields(['type' => $to])->condition('type', $from)->execute();
      }
      foreach ($tables as $name => $pair) {
        foreach ($pair as $table) {
          $query = isset($new[$name])
            ? $this->database->update($table)->fields(['bundle' => $to])
            : $this->database->delete($table);
          $query->condition('bundle', $from)->execute();
        }
      }
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      throw $e;
    }
    unset($transaction);

    $this->entityTypeManager->getStorage('node')->resetCache($result['ids']);
    Cache::invalidateTags(array_merge(['node_list', "node_list:$from", "node_list:$to"], array_map(static fn(int $id): string => "node:$id", $result['ids'])));
    return $result;
  }

  /**
   * Turns Layout Builder off for a content type, deleting its pages' layouts.
   *
   * @return string[]
   *   The displays changed (or that would be).
   */
  public function retireLayoutBuilder(string $type, bool $save): array {
    $changed = [];
    $displays = $this->entityTypeManager->getStorage('entity_view_display')->loadByProperties([
      'targetEntityType' => 'node',
      'bundle' => $type,
    ]);
    foreach ($displays as $display) {
      if (!$display instanceof LayoutEntityDisplayInterface || !$display->isLayoutBuilderEnabled()) {
        continue;
      }
      $changed[] = $display->id() . ($display->isOverridable() ? ' (with each page\'s own layout)' : '');
      if ($save) {
        // Also turns overrides off, which deletes the layout_builder__layout
        // field once no display of the type uses it.
        $display->disableLayoutBuilder()->save();
      }
    }
    return $changed;
  }

  /**
   * The configurable fields of a content type, by name.
   *
   * @return \Drupal\Core\Field\FieldDefinitionInterface[]
   */
  private function fields(string $bundle): array {
    return array_filter(
      $this->entityFieldManager->getFieldDefinitions('node', $bundle),
      static fn(FieldDefinitionInterface $field): bool => !$field->getFieldStorageDefinition()->isBaseField(),
    );
  }

  /**
   * The data and revision tables of each field.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface[] $fields
   *
   * @return array<string, string[]>
   */
  private function tables(array $fields): array {
    $storage = $this->entityTypeManager->getStorage('node');
    assert($storage instanceof SqlEntityStorageInterface);
    $mapping = $storage->getTableMapping();
    $tables = [];
    foreach ($fields as $name => $field) {
      $definition = $field->getFieldStorageDefinition();
      $tables[$name] = [$mapping->getDedicatedDataTableName($definition), $mapping->getDedicatedRevisionTableName($definition)];
    }
    return $tables;
  }

}
