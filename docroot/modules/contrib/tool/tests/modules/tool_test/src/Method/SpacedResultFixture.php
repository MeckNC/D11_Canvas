<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\ExecutableResult;

/**
 * Puts a space before the type argument of its @return. Not a service.
 */
final class SpacedResultFixture {

  // The space is the point of the fixture; the sniff reads the type argument
  // as the @return description.
  // phpcs:disable Drupal.Commenting.FunctionComment.MissingReturnComment

  /**
   * Counts the words of a text.
   *
   * @return \Drupal\tool\ExecutableResult <array{count: int}>
   */
  #[ToolMethod(id: 'fixture.count_words_spaced', permission: 'access content')]
  public function countWords(string $text): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Counted.'), ['count' => str_word_count($text)]);
  }

  // phpcs:enable Drupal.Commenting.FunctionComment.MissingReturnComment

}
