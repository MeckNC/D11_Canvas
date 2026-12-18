<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\ExecutableResult as Result;

/**
 * Documents its result through an import alias. Not a service.
 */
final class AliasedResultFixture {

  // The alias is the point of the fixture.
  // phpcs:disable Drupal.Commenting.DataTypeNamespace.DataTypeNamespace

  /**
   * Counts the words of a text.
   *
   * @return Result<array{count: int}>
   *   The count.
   */
  #[ToolMethod(id: 'fixture.count_words_aliased', permission: 'access content')]
  public function countWords(string $text): Result {
    return Result::success(new TranslatableMarkup('Counted.'), ['count' => str_word_count($text)]);
  }

  // phpcs:enable Drupal.Commenting.DataTypeNamespace.DataTypeNamespace

}
