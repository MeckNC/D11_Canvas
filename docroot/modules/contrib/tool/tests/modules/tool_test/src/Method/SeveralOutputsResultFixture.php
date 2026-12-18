<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\ExecutableResult;

/**
 * Documents one type for a result with two outputs. Not a service.
 */
final class SeveralOutputsResultFixture {

  /**
   * Counts the words and letters of a text.
   *
   * @return \Drupal\tool\ExecutableResult<int>
   *   The counts.
   */
  #[ToolMethod(id: 'fixture.count_words_and_letters', permission: 'access content')]
  #[ToolOutput(name: 'words', data_type: 'integer')]
  #[ToolOutput(name: 'letters', data_type: 'integer')]
  public function count(string $text): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Counted.'), ['words' => 1, 'letters' => 1]);
  }

}
