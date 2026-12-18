<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\ExecutableResult;

/**
 * Leaves the type argument of its @return unclosed. Not a service.
 */
final class UnclosedResultFixture {

  /**
   * Counts the words of a text.
   *
   * @return \Drupal\tool\ExecutableResult<array{count: int}
   *   The count.
   */
  #[ToolMethod(id: 'fixture.count_words_unclosed', permission: 'access content')]
  public function countWords(string $text): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Counted.'), ['count' => str_word_count($text)]);
  }

}
