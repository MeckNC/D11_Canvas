<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use ColinODell\PsrTestLogger\TestLogger;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Logger\RfcLogLevel;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\Event\ToolOutputTransformEvent;
use Drupal\tool\Exception\InputException;
use Drupal\tool\FailureCategory;
use Drupal\tool\Handle\HandleNotFoundException;
use Drupal\tool\Tool\Invoker;
use Drupal\tool\Tool\InvokerCapability;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolRunner;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool_test\Plugin\tool\Tool\LockedTool;
use Drupal\tool_test\Plugin\tool\Tool\QuotedConstraintTool;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\ErrorHandler\BufferingLogger;

/**
 * Tests the runner owns the invoker contract by construction.
 *
 * The sequence the docs ask every invoker to follow - declared permission
 * before any caller value is processed, inputs, validation, access(),
 * execute() - and the one-call-one-identity rule (#3583078, phase 1).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class ToolRunnerTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * The number of input transform events fired.
   */
  private int $transforms = 0;

  /**
   * The current-user ID observed while each transform event fired.
   *
   * @var int[]
   */
  private array $transformIdentities = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    // The first account gets uid 1, which passes every permission check, so
    // it must exist before any account under test is created.
    $this->createUser();
    $this->container->get('event_dispatcher')
      ->addListener(ToolInputTransformEvent::class, function (): void {
        $this->transforms++;
        $this->transformIdentities[] = (int) \Drupal::currentUser()->id();
      });
  }

  /**
   * Tests the declared permission denies before the tool is instantiated.
   */
  public function testPermissionDeniesBeforeInstantiation(): void {
    $this->setCurrentUser($this->createUser());

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool', ['subject' => 'probe']);

    $result = $invocation->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Access, $result->getFailureCategory());
    $this->assertStringContainsString('Access denied for tool declared_permission_tool', (string) $result->getMessage());
    $this->assertSame(0, $this->transforms, 'The denial happened before any input transform event fired.');
    $this->assertFalse($invocation->hasResolvedInputs());
    $this->expectException(\BadMethodCallException::class);
    $invocation->getInputValue('subject');
  }

  /**
   * Tests an explicit account runs as that account, then restores.
   */
  public function testExplicitAccountSwitchesForTheDuration(): void {
    $bystander = $this->createUser();
    $this->setCurrentUser($bystander);
    $granted = $this->createUser(['operate test tools', 'audit test tools']);

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool', ['subject' => 'probe'], account: $granted);

    $this->assertTrue($invocation->getResult()->isSuccess());
    $this->assertGreaterThan(0, $this->transforms, 'A granted run fires input transform events.');
    // One call, one identity: input processing ran as the explicit account.
    $this->assertSame([(int) $granted->id()], array_unique($this->transformIdentities));
    // And the identity was restored afterwards.
    $this->assertSame((int) $bystander->id(), (int) $this->container->get('current_user')->id());
  }

  /**
   * Tests a blocked run-as target is denied before any switch.
   *
   * "Blocked" is an authentication state core's account switcher does not
   * police, so the runner enforces it at the shared entry point: a blocked
   * explicit account is refused with an Access failure and nothing runs as
   * it, even though its role permissions would otherwise pass the gate.
   */
  public function testBlockedRunAsAccountIsDenied(): void {
    $bystander = $this->createUser();
    $this->setCurrentUser($bystander);
    $blocked = $this->createUser(['operate test tools', 'audit test tools']);
    $blocked->block();
    $blocked->save();

    $transforms = $this->transforms;
    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool', ['subject' => 'probe'], account: $blocked);

    $result = $invocation->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Access, $result->getFailureCategory());
    $this->assertStringContainsString('The account is blocked.', (string) $result->getMessage());
    $this->assertFalse($invocation->hasResolvedInputs(), 'No tool was instantiated for a blocked target.');
    $this->assertSame($transforms, $this->transforms, 'No input was processed for a blocked target.');
    // The current user was never switched away.
    $this->assertSame((int) $bystander->id(), (int) $this->container->get('current_user')->id());
  }

  /**
   * Tests an anonymous run-as target is not treated as blocked.
   *
   * Anonymous is a legitimate run-as identity, and the guard excludes it
   * explicitly rather than by type: the anonymous session is not a
   * UserInterface, but the anonymous user entity is, and it carries status 0
   * - so without the isAnonymous() check a loaded uid-0 account would report
   * blocked and be wrongly denied.
   */
  public function testAnonymousRunAsTargetIsExempt(): void {
    $granted = ['operate test tools', 'audit test tools'];

    // The anonymous session object is not a UserInterface.
    $this->setCurrentUser($this->createUser($granted));
    $invocation = $this->container->get('tool.runner')
      ->run('no_requirements_tool', account: new AnonymousUserSession());
    $this->assertTrue($invocation->getResult()->isSuccess(), 'The anonymous session runs.');

    // The anonymous user entity is a UserInterface that reports blocked; the
    // guard must still let it through.
    $this->setCurrentUser($this->createUser($granted));
    $anonymous = User::getAnonymousUser();
    $this->assertTrue($anonymous->isBlocked(), 'The anonymous entity reports blocked.');
    $invocation = $this->container->get('tool.runner')
      ->run('no_requirements_tool', account: $anonymous);
    $this->assertTrue($invocation->getResult()->isSuccess(), 'The anonymous entity runs.');
  }

  /**
   * Tests an InputException message reaches the caller as decoded plain text.
   *
   * InputException decodes markup objects at construction; the runner must
   * preserve that plain text. A quote arrives as ' and not as the &#039;
   * entity that a second escape pass would leave (#3583082).
   */
  public function testInputExceptionMessageDecodesOnce(): void {
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $this->container->get('event_dispatcher')->addListener(
      ToolInputTransformEvent::class,
      static function (): void {
        throw new InputException(new TranslatableMarkup('The @value input is not usable.', ['@value' => "'subject'"]));
      },
    );

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool', ['subject' => 'probe']);

    $result = $invocation->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $message = PlainTextOutput::renderFromHtml((string) $result->getMessage());
    $this->assertStringContainsString("'subject'", $message);
    $this->assertStringNotContainsString('&#039;', $message);
  }

  /**
   * Tests named and unnamed plain-text exceptions retain tags and entities.
   */
  public function testPlainTextInputExceptionPreservesLiteralMarkup(): void {
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $dispatcher = $this->container->get('event_dispatcher');
    foreach ([[], ['subject']] as $input_names) {
      $listener = static function () use ($input_names): void {
        throw new InputException('Use "<p>" and "&lt;p&gt;".', inputNames: $input_names);
      };
      $dispatcher->addListener(ToolInputTransformEvent::class, $listener);
      $invocation = $this->container->get('tool.runner')
        ->run('declared_permission_tool', ['subject' => 'probe']);
      $dispatcher->removeListener(ToolInputTransformEvent::class, $listener);

      $result = $invocation->getResult();
      $this->assertFalse($result->isSuccess());
      $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
      $prefix = $input_names ? "Invalid input:\nsubject: " : 'Invalid input: ';
      $this->assertSame($prefix . 'Use "<p>" and "&lt;p&gt;".', PlainTextOutput::renderFromHtml((string) $result->getMessage()));
      $this->assertCount(count($input_names), $result->getViolations());
      foreach ($result->getViolations() as $violation) {
        $this->assertSame('subject', $violation->getPropertyPath());
        $this->assertSame('Use "<p>" and "&lt;p&gt;".', PlainTextOutput::renderFromHtml((string) $violation->getMessage()));
      }
    }
  }

  /**
   * Tests invalid input fails with the Input category after the gate.
   */
  public function testValidationFailure(): void {
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool');

    $result = $invocation->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $this->assertStringContainsString('subject', (string) $result->getMessage());
    // Resolved inputs stay readable on failed calls, for consumers that
    // mirror them.
    $this->assertTrue($invocation->hasResolvedInputs());
    $this->assertArrayHasKey('subject', $invocation->getInputDefinitions());
  }

  /**
   * Tests the tool's own access rule denies with the Access category.
   */
  public function testCheckAccessDenial(): void {
    $this->setCurrentUser($this->createUser());

    $invocation = $this->container->get('tool.runner')
      ->run('permission_gated_tool');

    $result = $invocation->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Access, $result->getFailureCategory());
    // The reason rides inside the markup-safe message; text consumers
    // decode it at their boundary (#3583042).
    $this->assertStringContainsString("'administer users' permission is required", PlainTextOutput::renderFromHtml((string) $result->getMessage()));
  }

  /**
   * Tests a denial reason keeps text that looks like a tag or an entity.
   */
  public function testDenialReasonKeepsLiteralText(): void {
    $this->setCurrentUser($this->createUser());

    $result = $this->container->get('tool.runner')
      ->run('locked_tool')
      ->getResult();

    $this->assertSame(FailureCategory::Access, $result->getFailureCategory());
    // The message stays markup-safe: the placeholder escapes the reason once.
    $this->assertSame('Access denied for tool locked_tool. About &lt;us&gt; &amp;amp; &quot;team&quot; is locked.', (string) $result->getMessage());
    // A text consumer gets the reason back exactly as the tool gave it.
    $this->assertSame('Access denied for tool locked_tool. ' . LockedTool::REASON, PlainTextOutput::renderFromHtml((string) $result->getMessage()));
  }

  /**
   * Tests a successful run exposes the result and the resolved inputs.
   */
  public function testSuccessfulRun(): void {
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool', ['subject' => 'probe']);

    $this->assertTrue($invocation->getResult()->isSuccess());
    $this->assertSame('Done.', (string) $invocation->getResult()->getMessage());
    $this->assertSame('probe', $invocation->getInputValue('subject'));
    $this->assertSame([], $invocation->getFormattedResult()->getContextValues());
  }

  /**
   * Tests a validation failure exposes violations with the input on the path.
   *
   * The structured channel for callers that must know which input failed
   * without parsing the message: the result carries the violations, each
   * with the input's name as its property path and the reason alone as its
   * message (#3583085).
   */
  public function testValidationFailureExposesViolationsByInput(): void {
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool');

    $violations = $invocation->getResult()->getViolations();
    $this->assertCount(1, $violations);
    $violation = $violations->get(0);
    $this->assertSame('subject', $violation->getPropertyPath());
    $this->assertSame('This input is required.', PlainTextOutput::renderFromHtml((string) $violation->getMessage()));
  }

  /**
   * Tests an InputException naming its inputs becomes violations on the result.
   *
   * A tool's own check - one spanning several inputs, say - names the inputs
   * it is about; the runner turns that into one violation per input, the
   * same shape the validation path produces, and the text rendering names
   * the input once from the path (#3583085).
   */
  public function testInputExceptionInputsBecomeViolations(): void {
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $this->container->get('event_dispatcher')->addListener(
      ToolInputTransformEvent::class,
      static function (): void {
        throw new InputException('The end must follow the start.', inputNames: ['subject']);
      },
    );

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool', ['subject' => 'probe']);

    $result = $invocation->getResult();
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $violations = $result->getViolations();
    $this->assertCount(1, $violations);
    $this->assertSame('subject', $violations->get(0)->getPropertyPath());
    $this->assertSame('The end must follow the start.', PlainTextOutput::renderFromHtml((string) $violations->get(0)->getMessage()));
    $this->assertStringContainsString('subject: The end must follow the start.', PlainTextOutput::renderFromHtml((string) $result->getMessage()));
  }

  /**
   * Tests a handle the transform cannot resolve names its input (#3583091).
   *
   * The handle exception carries no input context, so the runner records the
   * failure against the input it was setting: getViolations() covers a bad
   * handle the way it covers a constraint violation, with the input on the
   * path, and the text names the input once. A well-formed handle that does
   * not resolve adds where to look.
   */
  public function testHandleFailureNamesTheInput(): void {
    // The tool's entity input is node-typed; the data type plugin needs the
    // module, though nothing is saved or loaded.
    $this->enableModules(['field', 'text', 'node']);
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $invoker = new Invoker('test', InvokerCapability::EntitiesAsHandles);
    $runner = $this->container->get('tool.runner');

    $result = $runner->run('entity_output_tool', ['entity' => 'handle:not-a-uuid', 'mode' => 'passthrough'], invoker: $invoker)->getResult();
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $violations = $result->getViolations();
    $this->assertCount(1, $violations);
    $this->assertSame('entity', $violations->get(0)->getPropertyPath());
    $this->assertSame('The handle "handle:not-a-uuid" is not a valid handle.', PlainTextOutput::renderFromHtml((string) $violations->get(0)->getMessage()));
    $this->assertSame("Invalid input:\nentity: The handle \"handle:not-a-uuid\" is not a valid handle.", PlainTextOutput::renderFromHtml((string) $result->getMessage()));

    $result = $runner->run('entity_output_tool', [
      'entity' => 'handle:00000000-0000-4000-8000-000000000000',
      'mode' => 'passthrough',
    ], invoker: $invoker)->getResult();
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $violations = $result->getViolations();
    $this->assertCount(1, $violations);
    $this->assertSame('entity', $violations->get(0)->getPropertyPath());
    $this->assertSame('The handle "handle:00000000-0000-4000-8000-000000000000" does not exist or has expired. A handle resolves only for the account that created it, until it expires.', PlainTextOutput::renderFromHtml((string) $violations->get(0)->getMessage()));
  }

  /**
   * Tests an unknown machine name gets no handle advice.
   *
   * A config entity input takes a machine name, not a handle, so the advice
   * about handle ownership and expiry would point the model the wrong way.
   */
  public function testUnknownMachineNameNamesTheInputWithoutHandleAdvice(): void {
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $invoker = new Invoker('test', InvokerCapability::EntitiesAsHandles);

    $result = $this->container->get('tool.runner')->run('config_entity_tool', ['role' => 'missing'], invoker: $invoker)->getResult();

    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $violations = $result->getViolations();
    $this->assertCount(1, $violations);
    $this->assertSame('role', $violations->get(0)->getPropertyPath());
    $this->assertSame('No user_role with the machine name "missing" exists.', PlainTextOutput::renderFromHtml((string) $violations->get(0)->getMessage()));
  }

  /**
   * Tests every input that cannot be stored is reported in one call.
   *
   * Two bad handles on two inputs give two violations, each on its own
   * path, and an input the tool does not define joins the same list, in
   * call order, instead of cutting the loop short (#3583091).
   */
  public function testEveryInputThatCannotBeStoredIsNamed(): void {
    $this->enableModules(['field', 'text', 'node']);
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $invoker = new Invoker('test', InvokerCapability::EntitiesAsHandles);
    $runner = $this->container->get('tool.runner');

    $result = $runner->run('comprehensive_types_tool', [
      'name' => 'ok',
      'entity' => 'handle:not-a-uuid',
      'multiple_entities' => ['handle:00000000-0000-4000-8000-000000000000'],
    ], invoker: $invoker)->getResult();
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $paths = array_map(static fn ($violation) => $violation->getPropertyPath(), iterator_to_array($result->getViolations()));
    // The stored inputs are validated as well, so the required input the
    // call left out is reported in the same list.
    $this->assertSame(['entity', 'multiple_entities', 'count'], $paths);
    $message = PlainTextOutput::renderFromHtml((string) $result->getMessage());
    $this->assertStringContainsString("\nentity: The handle \"handle:not-a-uuid\" is not a valid handle.", $message);
    $this->assertStringContainsString("\nmultiple_entities: The handle \"handle:00000000-0000-4000-8000-000000000000\" does not exist", $message);

    $result = $runner->run('entity_output_tool', [
      'entity' => 'handle:not-a-uuid',
      'nope' => 'x',
      'mode' => 'passthrough',
    ], invoker: $invoker)->getResult();
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $paths = array_map(static fn ($violation) => $violation->getPropertyPath(), iterator_to_array($result->getViolations()));
    $this->assertSame(['entity', 'nope'], $paths);
    $this->assertSame('This input is not defined for the tool. It takes entity, mode.', PlainTextOutput::renderFromHtml((string) $result->getViolations()->get(1)->getMessage()));

    // A bare reason thrown for a later input, one that names no input, is
    // named by the runner so the handle failure before it is not lost.
    $this->container->get('event_dispatcher')->addListener(
      ToolInputTransformEvent::class,
      static function (ToolInputTransformEvent $event): void {
        if ($event->getValue() === 'boom') {
          throw new InputException('Boom.');
        }
      },
    );
    $result = $runner->run('entity_output_tool', [
      'entity' => 'handle:not-a-uuid',
      'mode' => 'boom',
    ], invoker: $invoker)->getResult();
    $paths = array_map(static fn ($violation) => $violation->getPropertyPath(), iterator_to_array($result->getViolations()));
    $this->assertSame(['entity', 'mode'], $paths);
    $this->assertSame("Invalid input:\nentity: The handle \"handle:not-a-uuid\" is not a valid handle.\nmode: Boom.", PlainTextOutput::renderFromHtml((string) $result->getMessage()));
  }

  /**
   * Tests the stored inputs are still validated beside a failed one.
   *
   * A bad handle on one input and a bad value on another are reported
   * together; the input that failed to store is not reported a second time
   * as missing.
   */
  public function testInputThatCannotBeStoredDoesNotHideTheOthers(): void {
    $this->enableModules(['field', 'text', 'node']);
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $invoker = new Invoker('test', InvokerCapability::EntitiesAsHandles);

    $result = $this->container->get('tool.runner')->run('entity_output_tool', [
      'entity' => 'handle:not-a-uuid',
      'mode' => 'bogus',
    ], invoker: $invoker)->getResult();
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $paths = array_map(static fn ($violation) => $violation->getPropertyPath(), iterator_to_array($result->getViolations()));
    $this->assertSame(['entity', 'mode'], $paths);
    $message = PlainTextOutput::renderFromHtml((string) $result->getMessage());
    $this->assertStringContainsString("\nentity: The handle \"handle:not-a-uuid\" is not a valid handle.", $message);
    $this->assertStringContainsString("\nmode: The value you selected is not a valid choice.", $message);
  }

  /**
   * Tests a success carries no violations.
   */
  public function testSuccessCarriesNoViolations(): void {
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool', ['subject' => 'probe']);

    $this->assertTrue($invocation->getResult()->isSuccess());
    $this->assertCount(0, $invocation->getResult()->getViolations());
  }

  /**
   * Tests a doExecute() InputException reaches the runner's result as data.
   *
   * The runner calls execute(), so a tool-thrown InputException is caught by
   * ToolBase rather than the runner's own catch; both must produce the same
   * shape: decoded once, one violation per named input, each named in text.
   */
  public function testDoExecuteInputExceptionNamesEveryInput(): void {
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));

    $invocation = $this->container->get('tool.runner')
      ->run('named_input_exception_tool', ['subject' => 'a', 'other' => 'b']);

    $result = $invocation->getResult();
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $this->assertCount(2, $result->getViolations());
    $this->assertSame('subject', $result->getViolations()->get(0)->getPropertyPath());
    $this->assertSame('other', $result->getViolations()->get(1)->getPropertyPath());
    $message = PlainTextOutput::renderFromHtml((string) $result->getMessage());
    $this->assertSame("Invalid input:\nsubject: The 'x' value is not usable.\nother: The 'x' value is not usable.", $message);
    $this->assertCount(2, $invocation->getFormattedResult()->getViolations());
  }

  /**
   * Tests an output transform that throws after execute() keeps the call.
   *
   * The tool has run, so the invocation comes back with a Runtime failure
   * that names only the exception type, the way a throwing doExecute() does,
   * and the full exception goes to the log.
   *
   * @dataProvider throwingTransformProvider
   */
  #[DataProvider('throwingTransformProvider')]
  public function testThrowingOutputTransformKeepsTheInvocation(string $exception_class): void {
    $this->throwFromOutputTransform(new $exception_class('Internal detail: /var/www/secret'), 'amount');
    $logger = new TestLogger();
    $this->container->get('logger.channel.tool')->addLogger($logger);

    $invocation = $this->container->get('tool.runner')->run('timestamp_output_tool');

    $this->assertTrue($invocation->hasExecuted());
    $result = $invocation->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
    $this->assertSame('Tool execution failed: ' . $exception_class . '. The full error has been logged.', (string) $result->getMessage());
    $this->assertSame([
      'occurred_at' => 1785606907,
      'amount' => 19.99,
      'scheduled_for' => '2026-08-01T12:35:07',
      'updated_at' => '2026-07-30T08:15:00',
      'due_on' => '2026-08-15',
      'summary' => ['last_seen' => 1785606907],
    ], $result->getContextValues());
    $this->assertSame([], $invocation->getFormattedResult()->getContextValues());
    $this->assertTrue($logger->hasRecordThatPasses(
      fn (array $record): bool => $record['context']['%type'] === $exception_class && $record['context']['@message'] === 'Internal detail: /var/www/secret',
      RfcLogLevel::ERROR,
    ));
  }

  /**
   * Provides exceptions an output transform can throw.
   */
  public static function throwingTransformProvider(): array {
    return [
      'exception' => [\RuntimeException::class],
      'error' => [\TypeError::class],
      'handle exception' => [HandleNotFoundException::class],
    ];
  }

  /**
   * Tests a throwing output transform keeps a failure the tool returned.
   */
  public function testThrowingOutputTransformKeepsTheToolsOwnFailure(): void {
    $this->throwFromOutputTransform(new \RuntimeException('Internal detail: /var/www/secret'), 'archived');
    $account = $this->createUser(['access content']);

    $invocation = $this->container->get('tool.runner')->run('tool_test.notebook.archive', ['limit' => 0], account: $account);

    $this->assertTrue($invocation->hasExecuted());
    $result = $invocation->getResult();
    $this->assertSame('There is nothing to archive.', (string) $result->getMessage());
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
    $this->assertSame(['archived' => 0], $result->getContextValues());
  }

  /**
   * Tests a handle exception from an access check is an Input failure.
   *
   * The runner's own permission check passes; the one inside access(), after
   * the input loop and before execute(), throws.
   */
  public function testAccessCheckHandleExceptionKeepsTheInvocation(): void {
    $calls = 0;
    $account = $this->createMock(AccountInterface::class);
    $account->method('id')->willReturn(7);
    $account->method('hasPermission')->willReturnCallback(function () use (&$calls): bool {
      if (++$calls > 1) {
        throw new HandleNotFoundException('The handle "node:9" has expired.');
      }
      return TRUE;
    });

    $invocation = $this->container->get('tool.runner')->run('boolean_access_tool', account: $account);

    $this->assertFalse($invocation->hasExecuted());
    $result = $invocation->getResult();
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $this->assertSame('Invalid input: The handle "node:9" has expired.', PlainTextOutput::renderFromHtml((string) $result->getMessage()));
  }

  /**
   * Makes the output transform for the declared output throw.
   *
   * @param \Throwable $exception
   *   The exception to throw.
   * @param string $output_name
   *   The output name whose transform should throw.
   */
  private function throwFromOutputTransform(\Throwable $exception, string $output_name = 'declared'): void {
    $this->container->get('event_dispatcher')
      ->addListener(ToolOutputTransformEvent::class, function (ToolOutputTransformEvent $event) use ($exception, $output_name): void {
        if ($event->getOutputName() === $output_name) {
          throw $exception;
        }
      });
  }

  /**
   * Tests an \Error thrown by an input transform becomes a Runtime failure.
   *
   * Invokers catch \Exception at most, so an \Error that escaped run() was
   * a fatal at the CLI and aborted the AI connector's batch (#3583121).
   */
  public function testThrowingTransformErrorBecomesRuntimeFailure(): void {
    $this->assertUnexpectedTransformThrowIsCaught(new \TypeError('input boom'));
  }

  /**
   * Tests an \Exception thrown by an input transform keeps its message out.
   *
   * Invokers used to print the message of an \Exception that escaped run()
   * (#3583121).
   */
  public function testThrowingTransformExceptionBecomesRuntimeFailure(): void {
    $this->assertUnexpectedTransformThrowIsCaught(new \RuntimeException('input boom'));
  }

  /**
   * Tests an unknown constraint becomes one logged Runtime failure.
   *
   * Validation lets the exception through rather than report it as invalid
   * input (#3583090), and the runner turns it into a Runtime failure naming
   * only its type (#3583121).
   */
  public function testUnknownConstraintBecomesRuntimeFailure(): void {
    $logger = new BufferingLogger();
    $this->container->get('logger.factory')->addLogger($logger);
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $this->container->get('event_dispatcher')->addListener(
      ToolInputTransformEvent::class,
      static function (ToolInputTransformEvent $event): void {
        $event->getTool()->setInputDefinitions([
          'subject' => new InputDefinition(
            data_type: 'string',
            label: 'Subject',
            description: 'A string with an unknown constraint.',
            constraints: ['NoSuchConstraint' => []],
          ),
        ]);
      },
    );

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool', ['subject' => 'probe']);

    $this->assertFalse($invocation->hasExecuted());
    $result = $invocation->getResult();
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
    $this->assertSame(
      'Tool execution failed: ' . PluginNotFoundException::class . '. The full error has been logged.',
      (string) $result->getMessage(),
    );
    $logs = $logger->cleanLogs();
    $this->assertCount(1, $logs);
    $this->assertStringContainsString('NoSuchConstraint', strtr($logs[0][1], $logs[0][2]));
  }

  /**
   * Tests a tool whose class does not extend ToolBase fails without running.
   *
   * Only ToolBase implements the per-call sequence the runner drives
   * (#3583092), so the runner refuses any other class before instantiating
   * it, and logs which class it refused.
   */
  public function testClassWithoutToolBaseCannotRun(): void {
    $logger = new BufferingLogger();
    $this->container->get('logger.factory')->addLogger($logger);
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $this->container->get('state')->set('tool_test.tool_class', ['declared_permission_tool' => \stdClass::class]);
    $this->container->get('plugin.manager.tool')->clearCachedDefinitions();

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool', ['subject' => 'probe']);

    $this->assertFalse($invocation->hasExecuted());
    $result = $invocation->getResult();
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
    $this->assertSame(
      'Tool execution failed: ' . \LogicException::class . '. The full error has been logged.',
      (string) $result->getMessage(),
    );
    $logs = $logger->cleanLogs();
    $this->assertCount(1, $logs);
    $this->assertStringContainsString('its class stdClass does not extend ' . ToolBase::class, strtr($logs[0][1], $logs[0][2]));
  }

  /**
   * Asserts a transform's unexpected throw is logged and named by type only.
   *
   * @param \Throwable $throwable
   *   What the transform throws.
   */
  private function assertUnexpectedTransformThrowIsCaught(\Throwable $throwable): void {
    $logger = new BufferingLogger();
    $this->container->get('logger.factory')->addLogger($logger);
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $this->container->get('event_dispatcher')->addListener(
      ToolInputTransformEvent::class,
      static function () use ($throwable): void {
        throw $throwable;
      },
    );

    $invocation = $this->container->get('tool.runner')
      ->run('declared_permission_tool', ['subject' => 'probe']);

    $this->assertFalse($invocation->hasExecuted());
    $result = $invocation->getResult();
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
    $this->assertSame(
      'Tool execution failed: ' . get_class($throwable) . '. The full error has been logged.',
      (string) $result->getMessage(),
    );
    $logged = array_column($logger->cleanLogs(), 2);
    $this->assertContains('input boom', array_column($logged, '@message'));
  }

  /**
   * Tests an unknown input is answered with the inputs the tool takes.
   *
   * Locked inputs cannot be set, so they are not offered (#3583098).
   */
  public function testUnknownInputNamesTheInputsTheToolTakes(): void {
    $runner = $this->container->get('tool.runner');

    $result = $runner->run('locked_input_tool', ['nope' => 'x'])->getResult();
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $this->assertCount(1, $result->getViolations());
    $this->assertSame('nope', $result->getViolations()->get(0)->getPropertyPath());
    $this->assertSame("Invalid input:\nnope: This input is not defined for the tool. It takes name.", PlainTextOutput::renderFromHtml((string) $result->getMessage()));

    $result = $runner->run('extra_output_tool', ['nope' => 'x'])->getResult();
    $this->assertSame("Invalid input:\nnope: This input is not defined for the tool. It takes no inputs.", PlainTextOutput::renderFromHtml((string) $result->getMessage()));
  }

  /**
   * Tests a missing required input is reported as required.
   *
   * Left out or sent as NULL, the input reads the same (#3583098).
   */
  public function testMissingRequiredInputIsReportedAsRequired(): void {
    $runner = $this->container->get('tool.runner');

    foreach ([[], ['number' => NULL]] as $values) {
      $result = $runner->run('numeric_input_tool', $values)->getResult();
      $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
      $this->assertCount(1, $result->getViolations());
      $this->assertSame("Invalid input:\nnumber: This input is required.", PlainTextOutput::renderFromHtml((string) $result->getMessage()));
    }
  }

  /**
   * Tests a value of the wrong type is reported before other constraints.
   *
   * The message names the type the input takes, and no other constraint of
   * that input reports (#3583098).
   *
   * @dataProvider wrongTypeProvider
   */
  #[DataProvider('wrongTypeProvider')]
  public function testWrongTypeIsReportedBeforeOtherConstraints(string $tool_id, array $values, string $expected): void {
    $result = $this->container->get('tool.runner')->run($tool_id, $values)->getResult();

    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $this->assertCount(1, $result->getViolations());
    $this->assertSame("Invalid input:\n$expected", PlainTextOutput::renderFromHtml((string) $result->getMessage()));
  }

  /**
   * Provides values of the wrong type for typed inputs.
   */
  public static function wrongTypeProvider(): array {
    return [
      'string with a Regex and a Length' => [
        'multi_constraint_tool',
        ['code' => ['a']],
        'code: This input must be a string.',
      ],
      'integer' => [
        'numeric_input_tool',
        ['number' => 'many'],
        'number: This input must be an integer.',
      ],
    ];
  }

  /**
   * Tests a constraint message with quotes reaches a text caller unchanged.
   *
   * The violation holds the plain text. The result message stays
   * markup-safe for HTML callers, escaped once by its placeholder, and a
   * text boundary decodes it back to the same text (#3583042, #3583098).
   */
  public function testQuotedConstraintMessageStaysPlainText(): void {
    $invocation = $this->container->get('tool.runner')
      ->run('quoted_constraint_tool', ['field_name' => 'say "hi"']);

    foreach ([$invocation->getResult(), $invocation->getFormattedResult()] as $result) {
      $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
      $this->assertCount(1, $result->getViolations());
      $this->assertSame(QuotedConstraintTool::MESSAGE, (string) $result->getViolations()->get(0)->getMessage());
      $this->assertSame("Invalid input:\nfield_name: Field name must start with &quot;field_&quot; &amp; use only lowercase letters, digits and underscores.", (string) $result->getMessage());
      $this->assertSame("Invalid input:\nfield_name: " . QuotedConstraintTool::MESSAGE, PlainTextOutput::renderFromHtml((string) $result->getMessage()));
    }
  }

  /**
   * Tests the runner can be autowired by its class name.
   */
  public function testRunnerCanBeAutowired(): void {
    $this->assertSame($this->container->get('tool.runner'), $this->container->get(ToolRunner::class));
  }

}
