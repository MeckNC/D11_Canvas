<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;

/**
 * A plugin written before typed __invoke(), which uses __invoke() itself.
 */
#[Tool(
  id: 'callable_helper_tool',
  label: new TranslatableMarkup('Callable Helper Tool'),
  description: new TranslatableMarkup('Upper-cases a word.'),
  operation: ToolOperation::Transform,
  input_definitions: [
    'word' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Word'),
      description: new TranslatableMarkup('The word to upper-case.'),
    ),
  ],
  permission: 'access content',
)]
final class CallableHelperTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('@word', ['@word' => $this($values['word'])]));
  }

  /**
   * Upper-cases a word, so the plugin can be passed around as a callable.
   */
  public function __invoke(string $word, array $options = []): string {
    return strtoupper($word);
  }

}
