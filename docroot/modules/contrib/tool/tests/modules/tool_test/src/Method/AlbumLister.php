<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\Tool\ToolOperation;

/**
 * An invokable service that is a tool by itself.
 */
#[ToolMethod(id: 'tool_test.album_lister', operation: ToolOperation::Read, permission: 'access content')]
#[ToolOutput(name: 'albums')]
final class AlbumLister {

  /**
   * Lists albums from a year.
   *
   * @param int|null $year
   *   Only albums from this year.
   *
   * @return array{title: string, year: int}[]
   *   The albums.
   */
  public function __invoke(?int $year = NULL): array {
    $albums = [['title' => 'Summer', 'year' => 2026], ['title' => 'Winter', 'year' => 2025]];
    return $year === NULL ? $albums : array_values(array_filter($albums, static fn(array $album): bool => $album['year'] === $year));
  }

}
