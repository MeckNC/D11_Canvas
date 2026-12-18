<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use ColinODell\PsrTestLogger\TestLogger;
use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Executable\ExecutableInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Exception\InputException;
use Drupal\tool\Exception\RequirementsException;
use Drupal\tool\ExecutableResult;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\TypedData\InputDefinition;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\Constraint;

/**
 * Tests ToolBase plugin behavior.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\Tool\ToolBase
 */
#[RunTestsInSeparateProcesses]
class ToolBaseTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * The tool plugin manager.
   *
   * @var \Drupal\tool\Tool\ToolManager
   */
  protected $toolManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->toolManager = $this->container->get('plugin.manager.tool');
  }

  /**
   * A tool with no checkRequirements() override does not throw.
   *
   * @covers ::checkRequirements
   */
  public function testNoRequirementsToolDoesNotThrow(): void {
    $tool = $this->toolManager->createInstance('no_requirements_tool');
    // Should not throw.
    $tool->checkRequirements();
    $this->assertTrue(TRUE);
  }

  /**
   * A tool overriding checkRequirements() throws the expected exception.
   *
   * @covers ::checkRequirements
   */
  public function testUnmetRequirementsToolThrows(): void {
    $tool = $this->toolManager->createInstance('unmet_requirements_tool');
    $this->expectException(RequirementsException::class);
    $this->expectExceptionMessage('Test API key is not configured.');
    $tool->checkRequirements();
  }

  /**
   * Unmet requirements do not block access or execution.
   *
   * The requirements hook is a configuration-time signal for indicators and
   * add-prevention in curation UIs; execute() and access() deliberately do
   * not consult it (#3582975), so tool authors are never tempted to put
   * per-call runtime health checks into it.
   *
   * @covers ::execute
   * @covers ::access
   */
  public function testUnmetRequirementsDoNotBlockExecution(): void {
    $tool = $this->toolManager->createInstance('unmet_requirements_tool');

    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertTrue($tool->getResult()->isSuccess());
  }

  /**
   * Tests successful tool execution.
   *
   * @covers ::execute
   * @covers ::getResult
   * @covers ::getResultStatus
   * @covers ::getResultMessage
   */
  public function testSuccessfulExecution(): void {
    $tool = $this->toolManager->createInstance('no_requirements_tool');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertNotNull($result);
    $this->assertTrue($result->isSuccess());
    $this->assertTrue($tool->getResultStatus());
    $this->assertEquals('Done.', (string) $tool->getResultMessage());
  }

  /**
   * Tests that execute() always sets a result even when doExecute() throws.
   *
   * @covers ::execute
   * @covers ::getResult
   */
  public function testExecutionWithException(): void {
    $tool = $this->toolManager->createInstance('throwing_tool');
    $tool->execute();

    // Result should be set even though an exception was thrown, but the
    // raw exception text must not reach the result: internals (paths,
    // service names, query fragments) would flow to whoever reads it,
    // including LLMs whose output reaches end users (#3582971). Only the
    // exception type is surfaced; the detail goes to the tool logger.
    $result = $tool->getResult();
    $this->assertNotNull($result);
    $this->assertFalse($result->isSuccess());
    $message = (string) $result->getMessage();
    $this->assertStringContainsString('Tool execution failed: RuntimeException', $message);
    $this->assertStringNotContainsString('This tool always throws an exception', $message);

    // An unexpected exception is a Runtime failure, not an Input one: a
    // retry with different arguments cannot fix a bug or an environment
    // failure (#3582993).
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
  }

  /**
   * Tests tool execution that returns a failure result.
   *
   * @covers ::execute
   * @covers ::getResult
   * @covers ::getResultStatus
   */
  public function testFailedExecution(): void {
    $tool = $this->toolManager->createInstance('failing_tool');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertNotNull($result);
    $this->assertFalse($result->isSuccess());
    $this->assertFalse($tool->getResultStatus());
    $this->assertEquals('This tool failed.', (string) $result->getMessage());

    // FailingTool calls ExecutableResult::failure($message) without naming
    // a category, which defaults to Input (#3582993): this keeps the
    // pre-#3582993 behavior for a tool author who never categorizes their
    // own doExecute() failures.
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
  }

  /**
   * Tests execution with invalid input throws InvalidArgumentException.
   *
   * @covers ::execute
   * @covers ::getResult
   */
  public function testExecutionWithInvalidInput(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    // Set an invalid string value for a numeric field.
    $tool->setInputValue('number', 'not a number');
    $tool->execute();

    // Result should be set with a failure message.
    $result = $tool->getResult();
    $this->assertNotNull($result);
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString('Invalid input', (string) $result->getMessage());
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
  }

  /**
   * Tests execution with missing required input.
   *
   * @covers ::execute
   * @covers ::getResult
   */
  public function testExecutionWithMissingRequiredInput(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    // Don't set the required input value.
    $tool->execute();

    // Result should be set with a failure message.
    $result = $tool->getResult();
    $this->assertNotNull($result);
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString('Invalid input', (string) $result->getMessage());
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
  }

  /**
   * Tests a success that omits a required output becomes a Runtime failure.
   *
   * The output definitions are the tool's contract with its caller. A tool
   * that declares an output as required and does not set it has a bug, and
   * the caller cannot fix it by changing the arguments, so the failure is
   * Runtime rather than Input.
   *
   * @covers ::execute
   */
  public function testExecutionWithMissingRequiredOutput(): void {
    $tool = $this->toolManager->createInstance('required_output_tool');
    $tool->setInputValue('mode', 'omit');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString('answer: This output is required but was not provided.', (string) $result->getMessage());
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
  }

  /**
   * Tests a required output set to NULL counts as not provided.
   *
   * @covers ::execute
   */
  public function testExecutionWithNullRequiredOutput(): void {
    $tool = $this->toolManager->createInstance('required_output_tool');
    $tool->setInputValue('mode', 'null');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString('answer: This output is required but was not provided.', (string) $result->getMessage());
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
  }

  /**
   * Tests a success whose output fails its definition becomes a failure.
   *
   * @covers ::execute
   */
  public function testExecutionWithInvalidOutput(): void {
    $tool = $this->toolManager->createInstance('required_output_tool');
    $tool->setInputValue('mode', 'invalid');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString('Tool execution failed:', (string) $result->getMessage());
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
  }

  /**
   * Tests an output failure carries its violations, named by output.
   *
   * The violations behind an output failure ride on the result the way an
   * input failure's do (#3583085): the output's name is the property path,
   * the message is the reason alone, and the result message renders that
   * same list through ToolMessages::violationList(). The failure carries no
   * values, so the rejected ones are not readable as outputs either; the
   * optional link reads as its default (#3583039).
   *
   * @covers ::execute
   */
  public function testOutputFailureCarriesViolationsByOutput(): void {
    $modes = [
      'omit' => 'This output is required but was not provided.',
      'invalid' => NULL,
    ];
    foreach ($modes as $mode => $reason) {
      $tool = $this->toolManager->createInstance('required_output_tool');
      $tool->setInputValue('mode', $mode);
      $tool->execute();

      $result = $tool->getResult();
      $this->assertFalse($result->isSuccess(), $mode);
      $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory(), $mode);
      $violations = $result->getViolations();
      $this->assertCount(1, $violations, $mode);
      $this->assertSame('answer', $violations->get(0)->getPropertyPath(), $mode);
      $message = PlainTextOutput::renderFromHtml((string) $violations->get(0)->getMessage());
      if ($reason !== NULL) {
        $this->assertSame($reason, $message, $mode);
      }
      $this->assertStringNotContainsString('answer', $message, $mode);
      // A violation typed data raised keeps its constraint through the
      // rebuild under the output's name; the one for a missing output is
      // built by hand and has none.
      $this->assertSame($mode === 'invalid', $violations->get(0)->getConstraint() instanceof Constraint, $mode);
      $this->assertSame("Tool execution failed:\nanswer: $message", PlainTextOutput::renderFromHtml((string) $result->getMessage()), $mode);
      $this->assertCount(1, $tool->getFormattedResult()->getViolations(), $mode);
      $this->assertSame(['link' => NULL], $tool->getOutputValues(), $mode);
    }
  }

  /**
   * Tests an optional output the tool sets to NULL is left out of the result.
   *
   * Null means absence unless the output carries null: the key is not sent,
   * and the PHP side reads the output as its default (#3583043).
   *
   * @covers ::execute
   * @covers ::getFormattedResult
   */
  public function testNullOnOptionalOutputIsLeftOutOfTheResult(): void {
    $tool = $this->toolManager->createInstance('required_output_tool');
    $tool->setInputValue('mode', 'null_link');
    $tool->execute();

    $this->assertTrue($tool->getResult()->isSuccess(), (string) $tool->getResult()->getMessage());
    $this->assertArrayNotHasKey('link', $tool->getFormattedResult()->getContextValues());
    $this->assertSame('forty-two', $tool->getFormattedResult()->getContextValues()['answer']);
    $this->assertNull($tool->getOutputValue('link'));
    $this->assertSame(['answer' => 'forty-two', 'link' => NULL], $tool->getOutputValues());
  }

  /**
   * Tests an error thrown by output validation becomes a Runtime failure.
   *
   * The exception message can carry internal detail, so the result names
   * only the exception class.
   *
   * @covers ::execute
   */
  public function testExecutionWithThrowingOutputValidation(): void {
    $tool = $this->toolManager->createInstance('required_output_tool');
    $tool->setInputValue('mode', 'url_object');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString('link: This output is invalid: TypeError.', (string) $result->getMessage());
    $this->assertStringNotContainsString('parse_url', (string) $result->getMessage());
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
    // The valid answer goes with the rejected link: the failure carries
    // neither, and the link reads as its default.
    $this->assertSame(['link' => NULL], $tool->getOutputValues());
  }

  /**
   * Tests a success that sets its required output stays a success.
   *
   * ExtraOutputTool covers the other side: an optional output a tool never
   * sets does not fail the execution.
   *
   * @covers ::execute
   */
  public function testExecutionWithCompleteOutputs(): void {
    $tool = $this->toolManager->createInstance('required_output_tool');
    $tool->setInputValue('mode', 'complete');
    $tool->execute();

    $this->assertTrue($tool->getResult()->isSuccess());
    $this->assertSame('forty-two', $tool->getOutputValue('answer'));

    $tool = $this->toolManager->createInstance('extra_output_tool');
    $tool->execute();

    $this->assertTrue($tool->getResult()->isSuccess());
    $this->assertNull($tool->getOutputValue('optional_note'));
  }

  /**
   * Tests a failure publishes the values it carries as outputs.
   *
   * A failure may be partial (#3583039): its values are read through
   * getOutputValue() the way a success's are, a required output it left out
   * still throws there, and getOutputValues() leaves that output out. The
   * result stays the tool's own failure; a partial one is not an output
   * failure.
   *
   * @covers ::execute
   * @covers ::getOutputValue
   * @covers ::getOutputValues
   */
  public function testFailureOutputsMayBePartial(): void {
    $tool = $this->toolManager->createInstance('partial_failure_tool');
    $tool->setInputValue('mode', 'partial');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame('The export wrote files that failed the post-write check.', (string) $result->getMessage());
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
    $this->assertCount(0, $result->getViolations());

    $files = ['public://export/1.po', 'public://export/2.po'];
    $this->assertSame($files, $tool->getOutputValue('files'));
    $this->assertSame(['files' => $files, 'note' => NULL], $tool->getOutputValues());

    $this->expectException(ContextException::class);
    $tool->getOutputValue('problem_count');
  }

  /**
   * Tests a failure value its output cannot store is left out.
   *
   * A list cannot hold a string, so storing one throws. On a failure that
   * must not replace the tool's result with an exception that hides its
   * message (#3582942): the value is logged and left out, and the rest of
   * the failure's values are published.
   *
   * @covers ::execute
   */
  public function testFailureValueOfTheWrongShapeIsLeftOut(): void {
    $logger = new TestLogger();
    $this->container->get('logger.channel.tool')->addLogger($logger);
    $tool = $this->toolManager->createInstance('partial_failure_tool');
    $tool->setInputValue('mode', 'wrong_shape');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame('The export wrote files that failed the post-write check.', (string) $result->getMessage());
    $this->assertSame(['problem_count' => 3, 'note' => NULL], $tool->getOutputValues());
    $this->assertCount(1, $logger->records);
    $this->assertSame(\InvalidArgumentException::class, $logger->records[0]['context']['%type']);
  }

  /**
   * Tests a failure does not show the outputs of an earlier execution.
   *
   * A rejected input fails before doExecute() runs, so that failure carries
   * no values, and the outputs the first execution set are gone.
   *
   * @covers ::execute
   */
  public function testFailureClearsEarlierOutputs(): void {
    $tool = $this->toolManager->createInstance('required_output_tool');
    $tool->setInputValue('mode', 'complete');
    $tool->execute();
    $this->assertSame('forty-two', $tool->getOutputValue('answer'));

    $tool->setInputValue('mode', 'unknown');
    $tool->execute();
    $this->assertSame(FailureCategory::Input, $tool->getResult()->getFailureCategory());
    $this->assertSame(['link' => NULL], $tool->getOutputValues());
  }

  /**
   * Tests access is denied when a required input is missing.
   *
   * @covers ::access
   */
  public function testAccessWithMissingRequiredInput(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');

    $this->assertFalse($tool->access());
    $access = $tool->access(NULL, TRUE);
    $this->assertInstanceOf(AccessResultInterface::class, $access);
    $this->assertTrue($access->isForbidden());
    $this->assertInstanceOf(CacheableDependencyInterface::class, $access);
    $this->assertSame(0, $access->getCacheMaxAge());
    $this->assertInstanceOf(AccessResultReasonInterface::class, $access);
    $this->assertSame('Tool input validation failed.', $access->getReason());
  }

  /**
   * Tests access is denied when a required input is invalid.
   *
   * @covers ::access
   */
  public function testAccessWithInvalidRequiredInput(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    $tool->setInputValue('number', 'not a number');

    $this->assertFalse($tool->access());
    $access = $tool->access(NULL, TRUE);
    $this->assertInstanceOf(AccessResultInterface::class, $access);
    $this->assertTrue($access->isForbidden());
    $this->assertInstanceOf(CacheableDependencyInterface::class, $access);
    $this->assertSame(0, $access->getCacheMaxAge());
    $this->assertInstanceOf(AccessResultReasonInterface::class, $access);
    $this->assertSame('Tool input validation failed.', $access->getReason());
  }

  /**
   * Tests access delegates valid input to the tool plugin.
   *
   * @covers ::access
   */
  public function testAccessWithValidInput(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    $tool->setInputValue('number', 42);

    $this->assertTrue($tool->access());
    $this->assertTrue($tool->access(NULL, TRUE)->isAllowed());
  }

  /**
   * Tests the execution contract shape after the #3582964 rework.
   *
   * The tool is deliberately no longer a core ExecutableInterface (that
   * inheritance carried a scheduled signature change with subject-object
   * semantics that do not fit tools).
   */
  public function testExecutionContractShape(): void {
    $tool = $this->toolManager->createInstance('no_requirements_tool');
    $tool->execute();

    $this->assertNotInstanceOf(ExecutableInterface::class, $tool);
  }

  /**
   * Tests that getResult() throws an exception when called before execute().
   *
   * @covers ::getResult
   */
  public function testGetResultBeforeExecute(): void {
    $tool = $this->toolManager->createInstance('no_requirements_tool');

    // Should throw an exception when called before execute().
    $this->expectException(\BadMethodCallException::class);
    $this->expectExceptionMessage('cannot be retrieved until the action ::execute() method has been called');
    $tool->getResult();
  }

  /**
   * Tests successful execution with valid numeric input and output values.
   *
   * @covers ::execute
   * @covers ::getResult
   * @covers ::getOutputValue
   */
  public function testExecutionWithValidInput(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    $tool->setInputValue('number', 42);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertNotNull($result);
    $this->assertTrue($result->isSuccess());
    $this->assertStringContainsString('42', (string) $result->getMessage());

    // Test that output context values are set correctly.
    $this->assertEquals(84, $tool->getOutputValue('doubled'));
  }

  /**
   * Tests hasResult() before and after execution.
   *
   * @covers ::hasResult
   */
  public function testHasResult(): void {
    $tool = $this->toolManager->createInstance('no_requirements_tool');
    $this->assertFalse($tool->hasResult());

    $tool->execute();
    $this->assertTrue($tool->hasResult());

    // Failed executions also produce a result.
    $failing = $this->toolManager->createInstance('failing_tool');
    $this->assertFalse($failing->hasResult());
    $failing->execute();
    $this->assertTrue($failing->hasResult());
  }

  /**
   * Tests that the formatted result is memoized per execution.
   *
   * Repeated getters must not re-run the output transform event pipeline,
   * but a fresh execution must produce a fresh formatted result.
   *
   * @covers ::getFormattedResult
   * @covers ::execute
   */
  public function testFormattedResultMemoized(): void {
    $tool = $this->toolManager->createInstance('greeting_tool');
    $tool->setInputValue('name', 'World');
    $tool->execute();

    $first = $tool->getFormattedResult();
    $this->assertSame($first, $tool->getFormattedResult());

    // Re-executing resets the memoized formatted result.
    $tool->execute();
    $this->assertNotSame($first, $tool->getFormattedResult());
  }

  /**
   * Tests result context values without a declared output definition.
   *
   * Regression test: getFormattedResult() previously constructed the output
   * transform event with a NULL definition for undeclared keys, causing a
   * TypeError. Undeclared values must pass through untransformed, mirroring
   * the isset() filter in execute().
   *
   * @covers ::getFormattedResult
   * @covers ::execute
   */
  public function testUndeclaredResultContextValuePassesThrough(): void {
    $tool = $this->toolManager->createInstance('extra_output_tool');
    $tool->execute();

    $this->assertTrue($tool->getResult()->isSuccess());
    // Only declared outputs become output values.
    $this->assertSame('declared value', $tool->getOutputValue('declared'));

    // The formatted result carries both, without a fatal error on the
    // undeclared key.
    $formatted = $tool->getFormattedResult();
    $this->assertSame('declared value', $formatted->getContextValues()['declared']);
    $this->assertSame('undeclared value', $formatted->getContextValues()['extra_debug']);
  }

  /**
   * Tests that a skipped optional output reads as NULL.
   *
   * Regression test for a successful execution turning into a crash at read
   * time: getOutputValues() previously threw ContextException for any
   * declared output the tool did not set, even optional ones, disagreeing
   * with getOutputs() which tolerates the same state.
   *
   * @covers ::getOutputValue
   * @covers ::getOutputValues
   */
  public function testOptionalOutputSkippedByToolReadsAsNull(): void {
    $tool = $this->toolManager->createInstance('extra_output_tool');
    $tool->execute();
    $this->assertTrue($tool->getResult()->isSuccess());

    // Reading the skipped optional output individually returns NULL.
    $this->assertNull($tool->getOutputValue('optional_note'));

    // Reading all values no longer crashes on the skipped optional output.
    $this->assertSame([
      'declared' => 'declared value',
      'optional_note' => NULL,
    ], $tool->getOutputValues());
  }

  /**
   * Tests that a required output that was never set still throws.
   *
   * @covers ::getOutputValue
   */
  public function testRequiredUnsetOutputStillThrows(): void {
    $tool = $this->toolManager->createInstance('greeting_tool');
    // The 'message' output is required and the tool has not executed.
    $this->expectException(ContextException::class);
    $tool->getOutputValue('message');
  }

  /**
   * Tests that reading an undeclared output still throws.
   *
   * @covers ::getOutputValue
   */
  public function testUndeclaredOutputNameThrows(): void {
    $tool = $this->toolManager->createInstance('greeting_tool');
    $this->expectException(ContextException::class);
    $this->expectExceptionMessage("does not define a 'nonexistent' output");
    $tool->getOutputValue('nonexistent');
  }

  /**
   * Tests a direct execute() carries the violations with the input on the path.
   *
   * The structured channel holds on the stateful path too, not only through
   * the runner: the failed result exposes the real violations, each with the
   * input's name as its property path and the reason alone as its message,
   * and the message renders through the shared formatter (#3583085).
   *
   * @covers ::execute
   */
  public function testExecutionFailureCarriesViolationsByInput(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $violations = $result->getViolations();
    $this->assertCount(1, $violations);
    $this->assertSame('number', $violations->get(0)->getPropertyPath());
    $this->assertSame('This input is required.', PlainTextOutput::renderFromHtml((string) $violations->get(0)->getMessage()));
    // The text rendering names the input once, from the path.
    $this->assertStringContainsString('number: This input is required.', PlainTextOutput::renderFromHtml((string) $result->getMessage()));
  }

  /**
   * Tests an InputException from doExecute() names its inputs on the result.
   *
   * The stateful path catches the exception itself, so it must preserve
   * its plain text, carry one violation per named input, and name
   * each input from its path in the text - the same shape as the runner.
   *
   * @covers ::execute
   */
  public function testDoExecuteInputExceptionCarriesNamedViolations(): void {
    $tool = $this->toolManager->createInstance('named_input_exception_tool');
    $tool->setInputValue('subject', 'a');
    $tool->setInputValue('other', 'b');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $violations = $result->getViolations();
    $this->assertCount(2, $violations);
    $this->assertSame(
      ['subject', 'other'],
      [$violations->get(0)->getPropertyPath(), $violations->get(1)->getPropertyPath()],
    );
    foreach ($violations as $violation) {
      $this->assertSame("The 'x' value is not usable.", PlainTextOutput::renderFromHtml((string) $violation->getMessage()));
    }
    $message = PlainTextOutput::renderFromHtml((string) $result->getMessage());
    $this->assertStringStartsWith('Invalid input:', $message);
    $this->assertStringContainsString("subject: The 'x' value is not usable.", $message);
    $this->assertStringContainsString("other: The 'x' value is not usable.", $message);
    $this->assertStringNotContainsString('&#039;', $message);
    // The formatted result delegates to the same list.
    $this->assertCount(2, $tool->getFormattedResult()->getViolations());
  }

  /**
   * Tests named and unnamed plain-text exceptions retain tags and entities.
   *
   * @covers ::execute
   */
  public function testPlainTextInputExceptionPreservesLiteralMarkup(): void {
    foreach ([[], ['body']] as $input_names) {
      $tool = new class(...$this->toolArguments()) extends ToolBase {

        /**
         * The inputs named by the exception.
         */
        public array $inputNames = [];

        /**
         * {@inheritdoc}
         */
        protected function doExecute(array $values): ExecutableResult {
          throw new InputException('Use "<p>" and "&lt;p&gt;".', inputNames: $this->inputNames);
        }

      };
      $tool->inputNames = $input_names;
      $tool->execute();
      $result = $tool->getResult();
      $this->assertFalse($result->isSuccess());
      $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
      $prefix = $input_names ? "Invalid input:\nbody: " : 'Invalid input: ';
      $this->assertSame($prefix . 'Use "<p>" and "&lt;p&gt;".', PlainTextOutput::renderFromHtml((string) $result->getMessage()));
      $this->assertCount(count($input_names), $result->getViolations());
      foreach ($result->getViolations() as $violation) {
        $this->assertSame('body', $violation->getPropertyPath());
        $this->assertSame('Use "<p>" and "&lt;p&gt;".', PlainTextOutput::renderFromHtml((string) $violation->getMessage()));
      }
    }
  }

  /**
   * Tests a required input set to NULL is an input failure, not a crash.
   *
   * The explicit-NULL rule in the shared resolver reports it as a violation
   * naming the input; before, execute() recorded a ContextException as a
   * runtime failure and access() threw it (#3583094).
   *
   * @covers ::execute
   * @covers ::access
   */
  public function testExplicitNullRequiredInputIsAnInputFailure(): void {
    $tool = $this->toolManager->createInstance('numeric_input_tool');
    $tool->setInputValue('number', NULL);
    $tool->execute();
    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $this->assertSame(['number'], array_map(static fn($violation) => $violation->getPropertyPath(), iterator_to_array($result->getViolations())));
    $this->assertStringContainsString('number: ', PlainTextOutput::renderFromHtml((string) $result->getMessage()));

    $tool = $this->toolManager->createInstance('numeric_input_tool');
    $tool->setInputValue('number', NULL);
    $access = $tool->access(NULL, TRUE);
    $this->assertInstanceOf(AccessResultReasonInterface::class, $access);
    $this->assertTrue($access->isForbidden());
    $this->assertSame('Tool input validation failed.', $access->getReason());
  }

  /**
   * Tests a value accessor override applies to validation and execution.
   *
   * Both validateInputs(), which reads through getExecutableValues(TRUE),
   * and execute(), which reads through getExecutableValues(), honor a
   * subclass that supplies a value there. The override keeps the accessor's
   * contract: it validates the values it returns unless asked to skip.
   *
   * @covers ::execute
   */
  public function testExecutableValuesOverrideAppliesToValidationAndExecution(): void {
    $tool = new class(...$this->toolArguments()) extends ToolBase {

      /**
       * The target passed to execution.
       */
      public ?string $executedTarget = NULL;

      /**
       * {@inheritdoc}
       */
      public function getExecutableValues(bool $skip_validation = FALSE): array {
        $values = parent::getExecutableValues(TRUE);
        $values['target'] = 'approved';
        if (!$skip_validation) {
          $violations = $this->validateInputValues($values);
          if ($violations->count() > 0) {
            throw InputException::fromViolations($violations);
          }
        }
        return $values;
      }

      /**
       * {@inheritdoc}
       */
      protected function doExecute(array $values): ExecutableResult {
        $this->executedTarget = $values['target'];
        return ExecutableResult::success(new TranslatableMarkup('Done.'));
      }

    };
    // The required input is never set: only the override can satisfy it.
    $tool->setInputDefinitions(['target' => new InputDefinition('string', 'Target', 'Target to process.')]);

    $this->assertCount(0, $tool->validateInputs());
    $tool->execute();
    $this->assertTrue($tool->getResult()->isSuccess());
    $this->assertSame('approved', $tool->executedTarget);
  }

  /**
   * Gets constructor arguments for an anonymous tool with no inputs or outputs.
   *
   * @return array
   *   The arguments to pass to ToolBase's constructor.
   */
  private function toolArguments(): array {
    return [
      [],
      'no_requirements_tool',
      $this->toolManager->getDefinition('no_requirements_tool'),
      $this->container->get('current_user'),
      $this->container->get('event_dispatcher'),
      $this->container->get('logger.channel.tool'),
    ];
  }

}
