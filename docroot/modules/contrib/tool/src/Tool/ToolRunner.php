<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Utility\Error;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Exception\InputException;
use Drupal\tool\FailureCategory;
use Drupal\tool\Handle\HandleExceptionInterface;
use Drupal\tool\Handle\HandleNotFoundException;
use Drupal\tool\ToolMessages;
use Drupal\user\UserInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Runs one tool call through the invoker contract.
 *
 * Owns the sequence every invoker is asked to follow: the declared
 * permission before any caller value is processed, inputs, validation,
 * access(), execute(). A single identity governs every transform, refiner,
 * query access check, and attribution for the whole call.
 *
 * Security model: with no account the call runs as the current user, which
 * is what every request-driven invoker passes (the AI connector, the MCP
 * bridge, the execute form); only the CLI selects an account, by explicit
 * --uid. An explicit account is a delegation performed with core's account
 * switcher and restored in a finally on every path, including an uncaught
 * throwable. It is not a privilege escalation: any code able to call this
 * service can call the account switcher directly, so the runner verifies
 * the tool's declared permission against the target account and the caller
 * stays responsible for only passing an account it is entitled to act as.
 *
 * @api
 */
final class ToolRunner {

  /**
   * Constructs a ToolRunner.
   *
   * @param \Drupal\tool\Tool\ToolManager $toolManager
   *   The tool plugin manager, which resolves definitions and instances.
   * @param \Drupal\Core\Session\AccountSwitcherInterface $accountSwitcher
   *   The account switcher, used to run as an explicit account.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The tool logger channel.
   */
  public function __construct(
    private readonly ToolManager $toolManager,
    private readonly AccountSwitcherInterface $accountSwitcher,
    private readonly AccountInterface $currentUser,
    private readonly LoggerChannelInterface $logger,
  ) {
  }

  /**
   * Runs one tool call.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array $values
   *   The caller's input values, keyed by input name.
   * @param array $configuration
   *   The plugin configuration, as createInstance() takes it.
   * @param string|\Drupal\tool\Tool\Invoker|null $invoker
   *   The invoker, as createInstance() takes it.
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   The account to run as, or NULL for the current user.
   *
   * @return \Drupal\tool\Tool\ToolInvocation
   *   The invocation: result, formatted result, resolved inputs.
   */
  public function run(
    string $tool_id,
    array $values = [],
    array $configuration = [],
    string|Invoker|null $invoker = NULL,
    ?AccountInterface $account = NULL,
  ): ToolInvocation {
    // 1. The gate runs before the plugin exists - a parameterized ask, no
    //    switching needed to answer it.
    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    $definition = $this->toolManager->getDefinition($tool_id);
    $permission_access = ToolManager::checkPermission($definition, $account ?? $this->currentUser);
    if (!$permission_access->isAllowed()) {
      return ToolInvocation::forFailure(ExecutableResult::failure(
        static::denialMessage($tool_id, $permission_access),
        NULL,
        FailureCategory::Access,
      ));
    }

    // A run-as target must be an active account. "Blocked" is an
    // authentication state that core's account switcher does not police: it
    // operates on AccountInterface, which cannot express it. The runner is
    // the shared entry point for every invoker, so it enforces the status
    // here before switching. Anonymous is exempt and must be excluded
    // explicitly: the anonymous user entity carries status 0, so a loaded
    // uid-0 account is a UserInterface that reports blocked even though
    // anonymous is a valid run-as identity. uid 1 and the caller's authority
    // to act as the target stay the caller's own.
    if ($account instanceof UserInterface && !$account->isAnonymous() && $account->isBlocked()) {
      return ToolInvocation::forFailure(ExecutableResult::failure(
        new TranslatableMarkup('Access denied for tool @tool. The account is blocked.', ['@tool' => $tool_id]),
        NULL,
        FailureCategory::Access,
      ));
    }

    // 2. One call, one identity: an explicit account means run-as. From here
    //    down, the account and the current user are the same thing for every
    //    transform, refiner, query access check, and attribution.
    $switched = FALSE;
    if ($account !== NULL && $account->id() !== $this->currentUser->id()) {
      $this->accountSwitcher->switchTo($account);
      $switched = TRUE;
    }

    $tool = NULL;
    try {
      // Attach points: an at-most-once claim on a call id, and the audit
      // record of the call opening, belong here.
      // The runner drives the per-call sequence through ToolCallInterface,
      // which only ToolBase implements (#3583092).
      $class = $definition->getClass();
      if (!is_subclass_of($class, ToolCallInterface::class)) {
        throw new \LogicException(sprintf('The tool %s cannot run: its class %s does not extend %s.', $tool_id, $class, ToolBase::class));
      }
      $tool = $this->toolManager->createInstance($tool_id, $configuration, $invoker ?? Invoker::from('php'));

      // Attach point: destructive confirmation belongs here, when the
      // invoker supports elicitation - $definition->isDestructive()
      // finally has one place to be enforced.
      // Every input that cannot be stored is collected before the call is
      // refused, so a caller fixing its arguments learns about all of them
      // at once, the way validation reports them (#3583091).
      $input_violations = new ConstraintViolationList();
      $failed_to_store = [];
      foreach ($values as $name => $value) {
        // Transforms and refiners run here, under the one identity.
        try {
          $tool->setInputValue($name, $value);
        }
        catch (HandleExceptionInterface $e) {
          // A malformed, missing, or wrong-type entity handle, rejected by
          // the input transform before validation could name the input. The
          // exception carries no input context, but this loop knows which
          // input it was setting, so the failure is recorded against it the
          // way a constraint violation is: on the path. A refiner that
          // throws lands here too, on the input whose set triggered it.
          $input_violations->add(self::handleViolation($name, $value, $e));
          $failed_to_store[] = $name;
        }
        catch (InputException $e) {
          // An undefined, locked or un-storable input. When the exception
          // names it (#3583085) its violations join the same list. One that
          // carries a bare reason keeps its own message as the whole result,
          // unless another input already failed: then it is named here, on
          // the input being set, so nothing collected is lost.
          $named = $e->getViolations();
          if ($named->count() > 0) {
            $input_violations->addAll($named);
          }
          elseif ($input_violations->count() > 0) {
            $input_violations->add(new ConstraintViolation(new FormattableMarkup('@message', ['@message' => $e->getMessage()]), '', [], NULL, $name, $value));
          }
          else {
            throw $e;
          }
          $failed_to_store[] = $name;
        }
      }
      if ($input_violations->count() > 0) {
        // The inputs that were stored are still validated, so the caller
        // sees a bad value beside a bad handle instead of after fixing it.
        // An input that could not be stored was never set, and validation
        // would only report it a second time, as missing; its violations
        // are left out. An input such an input refines is checked against
        // its declared definition, which can only be the wider one.
        foreach ($tool->validateInputs() as $violation) {
          if (!in_array(self::inputNamed($violation->getPropertyPath()), $failed_to_store, TRUE)) {
            $input_violations->add($violation);
          }
        }
        $tool->setFailureResult(ToolMessages::invalidInput($input_violations), FailureCategory::Input, $input_violations);
        return ToolInvocation::forTool($tool);
      }

      $violations = $tool->validateInputs();
      if ($violations->count() > 0) {
        $tool->setFailureResult(ToolMessages::invalidInput($violations), FailureCategory::Input, $violations);
        return ToolInvocation::forTool($tool);
      }

      $access = $tool->access(return_as_object: TRUE);
      if (!$access->isAllowed()) {
        $tool->setFailureResult(static::denialMessage($tool_id, $access), FailureCategory::Access);
        return ToolInvocation::forTool($tool);
      }

      $tool->execute();
      // Materialize output transforms at execute time, not render time, the
      // way the ai connector already does: handles downcast now, so later
      // calls in a batch can resolve them regardless of when output is read.
      // A transform that throws becomes the tool's failure result there.
      $tool->getFormattedResult();
      return ToolInvocation::forTool($tool);
    }
    catch (InputException $e) {
      // An input rejected past the input loop, by a refiner's dependency or
      // by instantiation. The exception carries its violations, one per
      // input it names, the shape the validation path produces (#3583085),
      // and a plain-text message. ToolBase::execute() already catches and
      // categorizes everything past this point.
      assert($tool !== NULL);
      $violations = $e->getViolations();
      $tool->setFailureResult(
        $violations->count() > 0 ? ToolMessages::invalidInput($violations) : new TranslatableMarkup('Invalid input: @message', ['@message' => $e->getMessage()]),
        FailureCategory::Input,
        $violations,
      );
      return ToolInvocation::forTool($tool);
    }
    catch (HandleExceptionInterface $e) {
      // A handle exception past the input loop and before execute(), from a
      // tool's own access check, with no input to name. Handle exceptions
      // carry plain text, so @message escapes it exactly once, which the
      // boundary decodes back.
      assert($tool !== NULL);
      $tool->setFailureResult(
        new TranslatableMarkup('Invalid input: @message', ['@message' => $e->getMessage()]),
        FailureCategory::Input,
      );
      return ToolInvocation::forTool($tool);
    }
    catch (\Throwable $e) {
      // Anything else before execute() is a bug, not bad input: log it and
      // surface only the type, as ToolBase::execute() does (#3583121). After
      // execute(), getFormattedResult() turns a throwing output transform
      // into the tool's failure result itself (#3583104), so nothing is
      // expected here; what does arrive is rethrown rather than replace a
      // result the tool already has.
      if ($tool?->hasExecuted()) {
        throw $e;
      }
      Error::logException($this->logger, $e);
      $message = ToolMessages::unexpectedFailure($e);
      if ($tool === NULL) {
        return ToolInvocation::forFailure(ExecutableResult::failure($message, NULL, FailureCategory::Runtime));
      }
      $tool->setFailureResult($message, FailureCategory::Runtime);
      return ToolInvocation::forTool($tool);
    }
    finally {
      if ($switched) {
        $this->accountSwitcher->switchBack();
      }
      // [attach point: audit - call closed, outcome attached]
    }
  }

  /**
   * Reads the input a violation path names: its first segment.
   *
   * @param string $path
   *   The property path, the input name followed by item positions and
   *   property names (#3583085).
   *
   * @return string
   *   The input name.
   */
  private static function inputNamed(string $path): string {
    return preg_split('/[\[.]/', $path, 2)[0];
  }

  /**
   * Builds the violation for an input whose entity handle failed.
   *
   * Handle exceptions carry plain text, so the placeholder escapes it exactly
   * once, the shape InputException gives its violations, and the boundary
   * decodes it back. A well-formed handle that does not resolve belongs to
   * another account or has expired: the fix is not in the value but in where
   * it came from, so that message says so (#3582977).
   *
   * @param string $name
   *   The input name.
   * @param mixed $value
   *   The value the caller passed.
   * @param \Drupal\tool\Handle\HandleExceptionInterface $exception
   *   The handle exception the input transform threw.
   *
   * @return \Symfony\Component\Validator\ConstraintViolation
   *   The violation, with the input name as its property path.
   */
  private static function handleViolation(string $name, mixed $value, HandleExceptionInterface $exception): ConstraintViolation {
    $message = $exception instanceof HandleNotFoundException
      ? new FormattableMarkup('@message A handle resolves only for the account that created it, until it expires.', ['@message' => $exception->getMessage()])
      : new FormattableMarkup('@message', ['@message' => $exception->getMessage()]);
    return new ConstraintViolation($message, '', [], NULL, $name, $value);
  }

  /**
   * Builds the denial message for either access stage.
   *
   * The reason comes from the shared formatter as plain text, so the
   * placeholder escapes it exactly once (#3583082); a result with no reason
   * gets its own shape instead of a dangling separator.
   */
  private static function denialMessage(string $tool_id, AccessResultInterface $access): TranslatableMarkup {
    $has_reason = $access instanceof AccessResultReasonInterface && (string) $access->getReason() !== '';
    if (!$has_reason) {
      return new TranslatableMarkup('Access denied for tool @tool.', ['@tool' => $tool_id]);
    }
    return new TranslatableMarkup('Access denied for tool @tool. @reason', [
      '@tool' => $tool_id,
      '@reason' => ToolMessages::denialReason($access),
    ]);
  }

}
