<?php

declare(strict_types=1);

namespace Drupal\tool_invalid_test\Plugin\tool\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;

/**
 * A typed tool whose attribute declares an input __invoke() does not take.
 */
#[Tool(
  id: 'unknown_input_tool',
  label: new TranslatableMarkup('Unknown Input Tool'),
  description: new TranslatableMarkup('Takes one thing but declares another.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'other' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Other'),
      description: new TranslatableMarkup('Not a parameter.'),
    ),
  ],
  permission: 'access content',
)]
final class UnknownInputTool extends ToolBase {

  /**
   * Returns the thing.
   */
  public function __invoke(string $thing): string {
    return $thing;
  }

}
