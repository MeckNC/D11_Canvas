<?php

namespace Drupal\tool\Exception;

use Drupal\Component\Plugin\Exception\ExceptionInterface;
use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\tool\ToolMessages;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Thrown when an input value cannot be accepted.
 *
 * Carries the violations it is about, so a caller reads which input failed
 * and why as data instead of parsing the message (#3583085). A value that
 * fails validation arrives as the violations validation produced, with the
 * input's machine name on each property path (::fromViolations()). A check
 * a tool runs itself names the inputs it spans, such as an end date that
 * must follow a start date, and gets one violation per name with the same
 * reason (`inputNames: ['end_date']`). It is an \InvalidArgumentException,
 * so a caller catching that still catches this.
 *
 * @api
 */
class InputException extends \InvalidArgumentException implements ExceptionInterface {

  /**
   * The violations the failure is about; empty when it names no input.
   */
  private ConstraintViolationListInterface $violations;

  /**
   * Constructs the exception.
   *
   * @param string|\Drupal\Component\Render\MarkupInterface $message
   *   The reason as plain text or a markup object such as TranslatableMarkup.
   *   Pass markup objects directly, without casting to string: only these
   *   are decoded to plain text. Literal tags and entities in strings are
   *   preserved. getMessage() always returns plain text; consumers must not
   *   decode it again.
   * @param int $code
   *   The exception code.
   * @param \Throwable|null $previous
   *   The previous exception.
   * @param array $inputNames
   *   The machine names of the inputs the failure is about, when known.
   *   Pass it as a named argument: `inputNames: ['end_date']`. Each becomes
   *   a violation with the reason as its message and the name as its path.
   */
  public function __construct(string|MarkupInterface $message = '', int $code = 0, ?\Throwable $previous = NULL, array $inputNames = []) {
    $reason = $message instanceof MarkupInterface ? PlainTextOutput::renderFromHtml($message) : $message;
    parent::__construct($reason, $code, $previous);
    $this->violations = new ConstraintViolationList();
    foreach ($inputNames as $name) {
      // The reason is plain text; the placeholder makes it markup-safe, so
      // the rest of the pipeline escapes it exactly once.
      $this->violations->add(new ConstraintViolation(new FormattableMarkup('@message', ['@message' => $reason]), '', [], NULL, (string) $name, NULL));
    }
  }

  /**
   * Builds the exception for the violations validation produced.
   *
   * The message is the violations rendered one per line as `name: reason`,
   * the way ToolMessages::violationList() prints them, since there is no
   * single reason.
   *
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $violations
   *   The violations, with the input's machine name on each property path.
   * @param int $code
   *   The exception code.
   * @param \Throwable|null $previous
   *   The previous exception.
   *
   * @return static
   *   The exception.
   */
  public static function fromViolations(ConstraintViolationListInterface $violations, int $code = 0, ?\Throwable $previous = NULL): static {
    $exception = new static(ToolMessages::violationList($violations), $code, $previous);
    $exception->violations = $violations;
    return $exception;
  }

  /**
   * Gets the violations the failure is about.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationListInterface
   *   The violations; empty when the exception names no input.
   */
  public function getViolations(): ConstraintViolationListInterface {
    return $this->violations;
  }

  /**
   * Gets the machine names of the inputs the failure is about.
   *
   * @return list<string>
   *   The leading segment of each violation's property path, once, in
   *   order; [] when the exception names no input.
   */
  public function getInputNames(): array {
    $names = [];
    foreach ($this->violations as $violation) {
      $name = preg_split('/[.\[]/', $violation->getPropertyPath())[0];
      if ($name !== '' && !in_array($name, $names, TRUE)) {
        $names[] = $name;
      }
    }
    return $names;
  }

}
