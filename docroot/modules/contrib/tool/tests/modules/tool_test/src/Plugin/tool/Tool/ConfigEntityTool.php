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
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\ListOutputDefinition;

/**
 * A test tool that takes and returns config entities.
 *
 * Covers config entities crossing a handle boundary as machine names: a
 * single input and output, and a list input and output.
 */
#[Tool(
  id: 'config_entity_tool',
  label: new TranslatableMarkup('Config Entity Tool'),
  description: new TranslatableMarkup('Returns the given role and roles.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'role' => new EntityInputDefinition(
      data_type: 'user_role',
      label: new TranslatableMarkup('Role'),
      description: new TranslatableMarkup('A user role.'),
    ),
    'roles' => new ListInputDefinition(
      label: new TranslatableMarkup('Roles'),
      description: new TranslatableMarkup('User roles.'),
      required: FALSE,
      item_definition: new EntityInputDefinition(
        data_type: 'user_role',
        label: '',
        description: '',
      ),
    ),
  ],
  output_definitions: [
    'role' => new EntityOutputDefinition(
      data_type: 'entity:user_role',
      label: new TranslatableMarkup('Role'),
      description: new TranslatableMarkup('The given role.'),
    ),
    'roles' => new ListOutputDefinition(
      label: new TranslatableMarkup('Roles'),
      description: new TranslatableMarkup('The given roles.'),
      item_definition: new EntityOutputDefinition(
        data_type: 'entity:user_role',
        label: new TranslatableMarkup('Role'),
        description: new TranslatableMarkup('A user role.'),
      ),
    ),
  ],
)]
final class ConfigEntityTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Returned the roles.'),
      [
        'role' => $values['role'],
        'roles' => $values['roles'] ?? [],
      ],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(
    array $values,
    AccountInterface $account,
    bool $return_as_object = FALSE,
  ): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
