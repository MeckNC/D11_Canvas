<?php

declare(strict_types=1);

namespace Drupal\tool_invalid_test\Plugin\tool\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;

/**
 * A tool with neither doExecute() nor __invoke(), so it has nothing to run.
 */
#[Tool(
  id: 'nothing_to_run_tool',
  label: new TranslatableMarkup('Nothing To Run Tool'),
  description: new TranslatableMarkup('Does nothing.'),
  operation: ToolOperation::Read,
  permission: 'access content',
)]
final class NothingToRunTool extends ToolBase {

}
