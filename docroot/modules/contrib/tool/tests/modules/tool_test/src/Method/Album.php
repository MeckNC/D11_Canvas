<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolProperty;

/**
 * A property-based value object with a nested list and a self reference.
 */
final class Album {

  /**
   * Constructs an Album.
   *
   * @param string $title
   *   The album title.
   * @param int $year
   *   The year the photos were taken.
   * @param \Drupal\tool_test\Method\Image[] $images
   *   The images, in display order.
   * @param \Drupal\tool_test\Method\Album|null $parent
   *   The album this one is filed under, if any.
   * @param \DateTimeImmutable|null $updated
   *   When the album last changed.
   */
  public function __construct(
    #[ToolProperty]
    public readonly string $title,
    #[ToolProperty]
    public readonly int $year,
    #[ToolProperty]
    public readonly array $images = [],
    #[ToolProperty]
    public readonly ?Album $parent = NULL,
    #[ToolProperty]
    public readonly ?\DateTimeImmutable $updated = NULL,
  ) {}

}
