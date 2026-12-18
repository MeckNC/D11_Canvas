<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\Exception;

use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Tests\UnitTestCase;
use Drupal\tool\Exception\InputException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Tests the exception that carries a rejected input's violations.
 *
 * @group tool
 */
class InputExceptionTest extends UnitTestCase {

  /**
   * Tests a named exception carries one violation per input, same reason.
   *
   * @covers \Drupal\tool\Exception\InputException::__construct
   * @covers \Drupal\tool\Exception\InputException::getViolations
   * @covers \Drupal\tool\Exception\InputException::getInputNames
   */
  public function testNamesItsInputs(): void {
    $exception = new InputException("The 'end' must follow the start.", inputNames: ['start', 'end']);
    $this->assertSame("The 'end' must follow the start.", $exception->getMessage());
    $this->assertSame(['start', 'end'], $exception->getInputNames());
    $this->assertCount(2, $exception->getViolations());
    foreach ($exception->getViolations() as $violation) {
      $this->assertSame("The 'end' must follow the start.", PlainTextOutput::renderFromHtml((string) $violation->getMessage()));
    }
    $this->assertSame(['start', 'end'], array_map(static fn($violation) => $violation->getPropertyPath(), iterator_to_array($exception->getViolations())));

    $this->assertSame([], (new InputException('x'))->getInputNames());
    $this->assertCount(0, (new InputException('x'))->getViolations());
    $this->assertSame(['123'], (new InputException('x', inputNames: [123]))->getInputNames());
  }

  /**
   * Tests the violations validation produced travel as they are.
   *
   * @covers \Drupal\tool\Exception\InputException::fromViolations
   */
  public function testFromViolationsCarriesTheList(): void {
    $violations = new ConstraintViolationList([
      new ConstraintViolation('This value should not be null.', '', [], NULL, 'subject', NULL),
      new ConstraintViolation('This value is too short.', '', [], NULL, 'tags[0]', NULL),
      new ConstraintViolation('This value is not valid.', '', [], NULL, 'tags[1]', NULL),
    ]);
    $exception = InputException::fromViolations($violations);
    $this->assertSame($violations, $exception->getViolations());
    $this->assertSame(['subject', 'tags'], $exception->getInputNames());
    $this->assertSame("subject: This value should not be null.\ntags[0]: This value is too short.\ntags[1]: This value is not valid.", $exception->getMessage());
  }

  /**
   * Tests a caller catching \InvalidArgumentException still catches this.
   */
  public function testIsAnInvalidArgumentException(): void {
    $this->assertInstanceOf(\InvalidArgumentException::class, new InputException('x'));
  }

  /**
   * Tests literal tags and entities in plain-text reasons are preserved.
   *
   * @covers \Drupal\tool\Exception\InputException::__construct
   */
  public function testPlainTextMessageIsUnchanged(): void {
    $message = 'Use "<p>" and "&lt;p&gt;", not an empty string.';
    $this->assertSame($message, (new InputException($message))->getMessage());
  }

  /**
   * Tests explicit markup is decoded once, including escaped placeholders.
   *
   * @covers \Drupal\tool\Exception\InputException::__construct
   */
  public function testMarkupMessageBecomesPlainText(): void {
    $message = new TranslatableMarkup('Use <em>@value</em>.', ['@value' => '<p> &lt;p&gt;'], [], $this->getStringTranslationStub());
    $this->assertSame('Use <p> &lt;p&gt;.', (new InputException($message))->getMessage());
  }

}
