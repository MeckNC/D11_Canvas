<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;

/**
 * A test tool whose failure carries some of its outputs.
 *
 * Models an export whose post-write check fails after the files were
 * written. The "mode" input picks what the failure carries: "partial"
 * carries the files and leaves out the required problem count, and
 * "wrong_shape" carries the problem count and a string where the files list
 * belongs. Used to verify that execute() publishes a failure's values as
 * outputs (#3583039).
 */
#[Tool(
  id: 'partial_failure_tool',
  label: new TranslatableMarkup('Partial Failure Tool'),
  description: new TranslatableMarkup('A test tool whose failure carries some of its outputs.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'mode' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Mode'),
      description: new TranslatableMarkup('One of partial or wrong_shape.'),
      constraints: ['Choice' => ['choices' => ['partial', 'wrong_shape']]],
    ),
  ],
  output_definitions: [
    'files' => new ListOutputDefinition(
      label: new TranslatableMarkup('Files'),
      description: new TranslatableMarkup('The written files.'),
      item_definition: new OutputDefinition(
        data_type: 'uri',
        label: '',
        description: '',
      ),
    ),
    'problem_count' => new OutputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Problem count'),
      description: new TranslatableMarkup('How many problems the check found.'),
    ),
    'note' => new OutputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Note'),
      description: new TranslatableMarkup('An optional note.'),
      required: FALSE,
    ),
  ],
)]
final class PartialFailureTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $outputs = match ($values['mode']) {
      'partial' => ['files' => ['public://export/1.po', 'public://export/2.po']],
      'wrong_shape' => ['files' => 'public://export/1.po', 'problem_count' => 3],
    };
    return ExecutableResult::failure(
      new TranslatableMarkup('The export wrote files that failed the post-write check.'),
      $outputs,
      FailureCategory::Runtime,
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
