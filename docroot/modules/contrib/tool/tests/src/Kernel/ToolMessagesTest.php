<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Access\AccessResult;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\ToolMessages;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Tests the shared caller-facing text formatters.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class ToolMessagesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'tool'];

  /**
   * Tests violations format as plain text, placeholders rendered.
   *
   * A violation message is markup whose placeholders carry em tags; the
   * caller-facing form reads as the value ("10"), never as the tag, and
   * carries no typed-data root prefix.
   */
  public function testViolationList(): void {
    $violations = new ConstraintViolationList([
      new ConstraintViolation(
        new FormattableMarkup('This value is too long. It should have <em class="placeholder">@limit</em> characters or less.', ['@limit' => 10]),
        '', [], NULL, '', NULL,
      ),
      new ConstraintViolation(
        new FormattableMarkup('The "@value" value is not usable.', ['@value' => 'x']),
        '', [], NULL, '', NULL,
      ),
    ]);

    $text = ToolMessages::violationList($violations);
    $this->assertSame(
      "This value is too long. It should have 10 characters or less.\nThe \"x\" value is not usable.",
      $text,
    );
    $this->assertStringNotContainsString('<em', $text);
    $this->assertStringNotContainsString('Object(', $text);
    $this->assertStringNotContainsString('Input ', $text);
  }

  /**
   * Tests denial reasons pass through unchanged, with a generic fallback.
   */
  public function testDenialReason(): void {
    $this->assertSame(
      "The 'administer example' permission is required.",
      ToolMessages::denialReason(AccessResult::neutral("The 'administer example' permission is required.")),
    );
    // A reason is plain text: what looks like a tag or an entity is kept.
    $this->assertSame(
      'About <us> &amp; "team" is locked.',
      ToolMessages::denialReason(AccessResult::neutral('About <us> &amp; "team" is locked.')),
    );
    // No reason attached: the generic denial, never an empty string.
    $this->assertSame('Access denied.', ToolMessages::denialReason(AccessResult::neutral()));
    $this->assertSame('Access denied.', ToolMessages::denialReason(AccessResult::allowed()));
  }

  /**
   * Tests a violation carrying the input on its path is prefixed with it.
   *
   * A text surface has no element or structured field for the identity, so
   * it names the input once, as a prefix; a path-less violation prints its
   * message alone (#3583085).
   */
  public function testViolationListPrefixesPath(): void {
    $violations = new ConstraintViolationList([
      new ConstraintViolation(
        new FormattableMarkup('Expected argument of type "@a", "@b" given', ['@a' => 'string', '@b' => 'array']),
        '', [], NULL, 'code', NULL,
      ),
      new ConstraintViolation('This value should not be null.', '', [], NULL, '', NULL),
    ]);
    $this->assertSame(
      "code: Expected argument of type \"string\", \"array\" given\nThis value should not be null.",
      ToolMessages::violationList($violations),
    );
  }

  /**
   * Tests the invalid-input message renders the prefixed list once.
   */
  public function testInvalidInputRendersPrefixedList(): void {
    $violations = new ConstraintViolationList([
      new ConstraintViolation('This value should not be null.', '', [], NULL, 'number', NULL),
    ]);
    $this->assertSame(
      "Invalid input:\nnumber: This value should not be null.",
      PlainTextOutput::renderFromHtml((string) ToolMessages::invalidInput($violations)),
    );
  }

}
