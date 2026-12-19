<?php

declare(strict_types=1);

namespace Drupal\linkit_convert_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for the Linkit link converter tests.
 */
class LinkitConvertTestHooks {

  /**
   * The state key with the IDs of the nodes whose save fails.
   */
  const FAILING_NODES = 'linkit_convert_test.failing_nodes';

  public function __construct(
    protected StateInterface $state,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_presave() for nodes.
   *
   * Makes saving the nodes listed in the state fail.
   */
  #[Hook('node_presave')]
  public function nodePresave(NodeInterface $node): void {
    if (!$node->isNew() && in_array((int) $node->id(), $this->state->get(static::FAILING_NODES, []), TRUE)) {
      throw new \RuntimeException('Saving node ' . $node->id() . ' failed.');
    }
  }

}
