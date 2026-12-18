<?php

namespace Drupal\tool;

use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Represents the result of executing an operation.
 *
 * A result carries the cacheability of the one execution that produced it,
 * since the same tool returns different data for different inputs
 * (#3583095). A result is uncacheable (max-age 0) unless the tool declared
 * what it depends on, and a failure is always uncacheable. Whether the
 * caller may run the tool at all is cached separately: merge the access
 * result's own cacheability with this one.
 *
 * @template-covariant T = mixed
 *   What a #[ToolMethod] returning this publishes, such as array{count: int}.
 *
 * @api
 */
final readonly class ExecutableResult implements CacheableDependencyInterface {

  /**
   * The returned context values, keyed by context name.
   */
  private array $contextValues;

  /**
   * The violations behind an input or output failure; empty when none.
   */
  private ConstraintViolationListInterface $violations;

  /**
   * OperationResult constructor.
   *
   * @param bool $success
   *   Indicates success or failure.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $message
   *   A message or description.
   * @param array|null $contextValues
   *   Optional extra context. NULL is accepted and treated as no values, so
   *   getContextValues() always returns an array (#3582962).
   * @param \Drupal\tool\FailureCategory $failureCategory
   *   The failure category. Ignored when $success is TRUE. Defaults to
   *   Input so a caller that constructs a failure directly, without
   *   thinking about categorization, keeps the schema-attached behavior
   *   that existed before #3582993 introduced this parameter.
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface|null $violations
   *   The violations behind an input or output failure, each carrying the
   *   input's or output's name on its property path (#3583085, #3583065).
   *   NULL when there are none.
   * @param \Drupal\Core\Cache\CacheableMetadata|null $cacheability
   *   What the tool declared the result depends on, or NULL when it declared
   *   nothing, which keeps the result uncacheable (#3583095). Add to it
   *   through withCacheableDependency() rather than passing it here.
   */
  public function __construct(
    private bool $success,
    private TranslatableMarkup $message,
    ?array $contextValues = [],
    private FailureCategory $failureCategory = FailureCategory::Input,
    ?ConstraintViolationListInterface $violations = NULL,
    private ?CacheableMetadata $cacheability = NULL,
  ) {
    $this->contextValues = $contextValues ?? [];
    $this->violations = $violations ?? new ConstraintViolationList();
  }

  /**
   * Indicates if the operation was successful.
   *
   * @return bool
   *   TRUE if successful, FALSE otherwise.
   */
  public function isSuccess(): bool {
    return $this->success;
  }

  /**
   * Gets the descriptive message.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The result message.
   */
  public function getMessage(): TranslatableMarkup {
    return $this->message;
  }

  /**
   * Gets any returned context values.
   *
   * @return array
   *   The array of values, keyed by context name. Always an array; a tool
   *   without outputs reports [].
   */
  public function getContextValues(): array {
    return $this->contextValues;
  }

  /**
   * Gets the failure category, if this result is a failure.
   *
   * Tells a caller whether a retry with different arguments could fix the
   * failure. See \Drupal\tool\FailureCategory for the categories.
   *
   * @return \Drupal\tool\FailureCategory|null
   *   The failure category, or NULL when isSuccess() is TRUE.
   */
  public function getFailureCategory(): ?FailureCategory {
    return $this->success ? NULL : $this->failureCategory;
  }

  /**
   * Gets the violations behind an input or output failure.
   *
   * Each violation's property path is the machine name of the failing
   * input, or of the failing output on a Runtime failure, with any inner
   * path appended: a map property as "product.sku", a list item as
   * "codes.0", both stacked as "rows.0.sku" (#3583065). The name is the
   * segment before the first dot, and the message is the reason alone. The
   * result's own message renders the same list through
   * ToolMessages::violationList(), which prefixes each line with its path,
   * so a text consumer needs nothing more; a consumer that renders identity
   * itself - a form error on an element, a structured field for a model -
   * reads the path from here instead of parsing the text (#3583085), and
   * reads getFailureCategory() to tell an input it can correct from an
   * output the tool got wrong.
   *
   * Treat the list as read-only. Only getPropertyPath() and the message,
   * rendered through PlainTextOutput::renderFromHtml(), are meant to cross
   * a trust boundary: a violation's root, invalid value and cause are
   * internal.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationListInterface
   *   The violations; empty for a success or a failure that has none.
   */
  public function getViolations(): ConstraintViolationListInterface {
    return $this->success ? new ConstraintViolationList() : $this->violations;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return $this->cacheability?->getCacheContexts() ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return $this->cacheability?->getCacheTags() ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    if (!$this->success || $this->cacheability === NULL) {
      return 0;
    }
    return $this->cacheability->getCacheMaxAge();
  }

  /**
   * Returns a copy of this result that also depends on the given object.
   *
   * Called by the tool for everything it read while it ran, such as a loaded
   * entity or config object. The first call makes the result cacheable; an
   * object that is not a CacheableDependencyInterface keeps it uncacheable,
   * as it does for render arrays. A tool that read nothing it can name, yet
   * returns the same data every time, declares that with an empty
   * CacheableMetadata.
   *
   * @param \Drupal\Core\Cache\CacheableDependencyInterface|object $dependency
   *   The object the result depends on.
   *
   * @return static
   *   A new result; this one is left unchanged.
   */
  public function withCacheableDependency(object $dependency): static {
    $cacheability = ($this->cacheability ?? new CacheableMetadata())->merge(CacheableMetadata::createFromObject($dependency));
    return new self($this->success, $this->message, $this->contextValues, $this->failureCategory, $this->violations, $cacheability);
  }

  /**
   * Creates a successful result.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $message
   *   A message or description.
   * @param ?array $context_values
   *   Optional array of values keyed by context name.
   *
   * @return static
   */
  public static function success(TranslatableMarkup $message, ?array $context_values = []): static {
    return new self(TRUE, $message, $context_values);
  }

  /**
   * Creates a failed result.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $message
   *   A message or description.
   * @param ?array $context_values
   *   Optional array of values keyed by context name.
   * @param \Drupal\tool\FailureCategory $category
   *   The failure category. See the constructor for the default.
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface|null $violations
   *   The violations behind an input or output failure, if any.
   *
   * @return static
   */
  public static function failure(TranslatableMarkup $message, ?array $context_values = [], FailureCategory $category = FailureCategory::Input, ?ConstraintViolationListInterface $violations = NULL): static {
    return new self(FALSE, $message, $context_values, $category, $violations);
  }

}
