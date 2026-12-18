<?php

namespace Drupal\tool;

use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Represents a tool result after the invoker transform pipeline.
 *
 * This is returned by getFormattedResult() and carries the transformed
 * context values, the original message, and any hints added by
 * output transform subscribers.
 *
 * @api
 */
final readonly class FormattedExecutableResult implements CacheableDependencyInterface {

  /**
   * Constructs a FormattedExecutableResult.
   *
   * @param \Drupal\tool\ExecutableResult $originalResult
   *   The original untransformed result.
   * @param array $contextValues
   *   The transformed context values.
   * @param string[] $hints
   *   Hints providing additional context about transformations applied
   *   (e.g., "Use `handle:uuid` to reference this entity").
   */
  public function __construct(
    private ExecutableResult $originalResult,
    private array $contextValues = [],
    private array $hints = [],
  ) {
  }

  /**
   * Indicates if the operation was successful.
   *
   * @return bool
   *   TRUE if successful, FALSE otherwise.
   */
  public function isSuccess(): bool {
    return $this->originalResult->isSuccess();
  }

  /**
   * Gets the result message.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The original result message.
   */
  public function getMessage(): TranslatableMarkup {
    return $this->originalResult->getMessage();
  }

  /**
   * Gets the transformed context values.
   *
   * @return array
   *   The array of transformed values, keyed by context name.
   */
  public function getContextValues(): array {
    return $this->contextValues;
  }

  /**
   * Gets the original result's failure category.
   *
   * @return \Drupal\tool\FailureCategory|null
   *   The failure category, or NULL when isSuccess() is TRUE.
   *
   * @see \Drupal\tool\ExecutableResult::getFailureCategory()
   */
  public function getFailureCategory(): ?FailureCategory {
    return $this->originalResult->getFailureCategory();
  }

  /**
   * Gets the original result's violations.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationListInterface
   *   The violations; empty for a success or a failure that has none.
   *
   * @see \Drupal\tool\ExecutableResult::getViolations()
   */
  public function getViolations(): ConstraintViolationListInterface {
    return $this->originalResult->getViolations();
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return $this->originalResult->getCacheContexts();
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return $this->originalResult->getCacheTags();
  }

  /**
   * {@inheritdoc}
   *
   * A content entity that formatting swapped out became a handle stored in
   * the current user's tempstore. A cached copy would hand out that handle
   * without storing it, so the formatted result is never cached (#3583095).
   */
  public function getCacheMaxAge(): int {
    if (self::replacesContentEntity($this->originalResult->getContextValues(), $this->contextValues)) {
      return 0;
    }
    return $this->originalResult->getCacheMaxAge();
  }

  /**
   * Determines whether formatting swapped out a content entity.
   *
   * @param mixed $original
   *   A value from the original result.
   * @param mixed $formatted
   *   The value in the same place in the formatted result.
   *
   * @return bool
   *   TRUE if a content entity in the original is not in the formatted value.
   */
  private static function replacesContentEntity(mixed $original, mixed $formatted): bool {
    if ($original instanceof ContentEntityInterface) {
      return $formatted !== $original;
    }
    if (!is_array($original) || !is_array($formatted)) {
      return FALSE;
    }
    foreach ($original as $key => $value) {
      if (array_key_exists($key, $formatted) && self::replacesContentEntity($value, $formatted[$key])) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Gets hints added by transform subscribers.
   *
   * Hints provide additional guidance for the invoker about how to
   * interpret or use the transformed values.
   *
   * @return string[]
   *   The hints array.
   */
  public function getHints(): array {
    return $this->hints;
  }

  /**
   * Gets the original untransformed result.
   *
   * @return \Drupal\tool\ExecutableResult
   *   The raw result as produced by the tool.
   */
  public function getOriginalResult(): ExecutableResult {
    return $this->originalResult;
  }

}
