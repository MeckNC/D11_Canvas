<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Exception\InputException;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;

/**
 * A test tool whose own check rejects two inputs together.
 *
 * Models a cross-input rule a constraint cannot express: the exception
 * names both inputs and carries a quote in a placeholder, so the result
 * must name each input from its path and decode the text once (#3583085).
 */
#[Tool(
  id: 'named_input_exception_tool',
  label: new TranslatableMarkup('Named Input Exception Tool'),
  description: new TranslatableMarkup('A test tool that fails naming two inputs.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'subject' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Subject'),
      description: new TranslatableMarkup('The subject.'),
      required: FALSE,
    ),
    'other' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Other'),
      description: new TranslatableMarkup('The other value.'),
      required: FALSE,
    ),
  ],
)]
final class NamedInputExceptionTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    throw new InputException(
      new TranslatableMarkup('The @value value is not usable.', ['@value' => "'x'"]),
      inputNames: ['subject', 'other'],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
