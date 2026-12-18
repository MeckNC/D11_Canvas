<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\ExecutableResult;

/**
 * Returns an ExecutableResult with an untyped output. Not a service.
 */
final class UntypedResultFixture {

  /**
   * Counts the words of a text.
   */
  #[ToolMethod(id: 'fixture.count_words', permission: 'access content')]
  #[ToolOutput(name: 'count')]
  public function countWords(string $text): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Counted.'), ['count' => str_word_count($text)]);
  }

}
