<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolProperty;

/**
 * A value object that refers to itself only through docblock types.
 */
final class TreeNode {

  /**
   * Constructs a TreeNode.
   *
   * @param string $name
   *   The node name.
   * @param array{child: \Drupal\tool_test\Method\TreeNode|null} $wrapped
   *   The child node, inside an array shape.
   * @param list<list<\Drupal\tool_test\Method\TreeNode>> $grid
   *   Child nodes, as rows of a nested list.
   */
  public function __construct(
    #[ToolProperty]
    public readonly string $name,
    #[ToolProperty]
    public readonly array $wrapped = ['child' => NULL],
    #[ToolProperty]
    public readonly array $grid = [],
  ) {}

}
