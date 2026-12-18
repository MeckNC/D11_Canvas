<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\EntityInputDefinition;
use Drupal\tool\TypedData\EntityOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;

/**
 * A read tool that declares the node it read as a cacheable dependency.
 */
#[Tool(
  id: 'cacheable_node_tool',
  label: new TranslatableMarkup('Cacheable Node Tool'),
  description: new TranslatableMarkup('Reads a node title and returns the node.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'node' => new EntityInputDefinition(
      data_type: 'node',
      label: new TranslatableMarkup('Node'),
      description: new TranslatableMarkup('The node to read.'),
    ),
  ],
  output_definitions: [
    'title' => new OutputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Title'),
      description: new TranslatableMarkup('The node title.'),
    ),
    'node' => new EntityOutputDefinition(
      data_type: 'entity:node',
      label: new TranslatableMarkup('Node'),
      description: new TranslatableMarkup('The node that was read.'),
    ),
  ],
)]
final class CacheableNodeTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $node = $values['node'];
    return ExecutableResult::success(new TranslatableMarkup('Read the node.'), [
      'title' => $node->label(),
      'node' => $node,
    ])->withCacheableDependency($node);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
