<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\tool\ExecutableResult;
use Drupal\tool\FailureCategory;
use Drupal\tool\FormattedExecutableResult;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * The per-call sequence ToolRunner drives on a tool instance.
 *
 * Setting input values, checking access, executing, and reading the result
 * and output values belong to one call, so ToolRunner::run() drives them and
 * hands the caller a ToolInvocation. ToolInterface still declares them too;
 * they leave it before 1.0.0, so the public interface describes a tool
 * rather than one call to it. ToolBase implements this interface, which is
 * why a tool extends ToolBase.
 *
 * @internal
 *   Call \Drupal\tool\Tool\ToolRunner::run() to run a tool and read the
 *   result from the ToolInvocation it returns.
 *
 * @see \Drupal\tool\Tool\ToolRunner::run()
 * @see https://git.drupalcode.org/project/tool/-/work_items/3583092
 */
interface ToolCallInterface extends ToolInterface {

  /**
   * Checks whether an account may run this tool with its current input values.
   *
   * This is the execution-time gate. It answers one question: may this
   * account run this invocation, with the values currently set on the tool.
   * The answer depends on those values, so it can change after
   * ::setInputValue() is called.
   *
   * It is deliberately not an answer to "may this account use this tool at
   * all, before any values exist". A form deciding whether to build, a
   * picker listing tools, or a catalog filtering them are asking that
   * second question. \Drupal\tool\Tool\ToolManager::checkPermission()
   * answers it from the permission the tool declares, without instantiating
   * the tool; the tool's own access logic can still deny at execution time.
   * For an account that satisfies that permission, calling this method
   * before the required inputs are set returns the validation denial
   * described below, not an access verdict.
   *
   * The checks run in this order, and the first one that does not allow
   * access decides the result: the permission the tool declares, then input
   * resolution and validation, then the tool's own access logic. When
   * validation fails, access is denied with a generic reason and the
   * violations are dropped (#3582961).
   *
   * ToolBase's default checkAccess() checks the declared permission and
   * returns neutral when there is none, so a tool must declare a permission
   * or override checkAccess() to grant access. An override can impose
   * additional restrictions: it must itself allow access, and satisfying the
   * declared permission alone is not enough.
   *
   * That means a denial from this method has two possible meanings, and
   * callers cannot tell them apart from the result alone: the account may
   * not do this, or the arguments are wrong and could be corrected. Call
   * ::validateInputs() first to separate the two. A caller that skips it
   * reports an argument problem to the user, or to a model, as a permission
   * problem.
   *
   * \Drupal\tool\Tool\ToolBase implements this order. A subclass that
   * overrides this method bypasses the declared permission unless it calls
   * parent::access(), or checks the permission itself through
   * \Drupal\tool\Tool\ToolManager::checkPermission().
   *
   * ::checkRequirements() is not consulted here; it is a configuration-time
   * signal, not a runtime gate.
   *
   * The check runs against the resolved input values, so the inputs must be
   * set and valid first. Called before setInputValue(), or with a value that
   * fails validation, it returns forbidden, which reads the same as a
   * permission denial from the outside.
   *
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   The account to check access for. If NULL, current user should be used.
   * @param bool $return_as_object
   *   Whether to return the access result as an object.
   *
   * @return bool|\Drupal\Core\Access\AccessResultInterface
   *   TRUE, or an allowed access result, when the account may run the tool
   *   with the values currently set. FALSE, or a result that is not allowed,
   *   when it may not, or when those values fail validation.
   *
   * @see \Drupal\tool\Tool\ToolManager::checkPermission()
   * @see \Drupal\tool\TypedInputsInterface::validateInputs()
   * @see \Drupal\tool\TypedInputsInterface::getExecutableValues()
   */
  public function access(?AccountInterface $account = NULL, bool $return_as_object = FALSE): bool|AccessResultInterface;

  /**
   * Executes the tool with its resolved input values.
   *
   * Declared here rather than inherited from core's ExecutableInterface:
   * that interface carries a scheduled signature change with subject-object
   * semantics that do not fit typed-input tools (#3582964), and this
   * declaration gains a real return type core's could never have.
   *
   * @return static
   *   The tool instance, with a result recorded.
   */
  public function execute(): static;

  /**
   * Gets the result of the execution.
   *
   * @return \Drupal\tool\ExecutableResult
   *   The result of the execution.
   */
  public function getResult(): ExecutableResult;

  /**
   * Gets the status of the result.
   *
   * @return bool
   *   TRUE if the execution was successful, FALSE otherwise.
   */
  public function getResultStatus(): bool;

  /**
   * Gets the message associated with the result.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The message associated with the result.
   */
  public function getResultMessage(): TranslatableMarkup;

  /**
   * Gets the formatted result, transformed for the invoker.
   *
   * This method applies output transformations based on the invoker identity:
   * 1. Per-output-value transforms (e.g., entity to token).
   * 2. Full result transforms (e.g., encoding/reducing for LLMs).
   *
   * Use getResult() to access the raw, untransformed result.
   * An output-transform failure replaces a successful raw result with a
   * failure result.
   *
   * @return \Drupal\tool\FormattedExecutableResult
   *   The transformed result ready for the invoker.
   */
  public function getFormattedResult(): FormattedExecutableResult;

  /**
   * Checks whether a result is available.
   *
   * Unlike getResult(), this never throws, so callers can test for the
   * no-result state without exception-based control flow. A result exists
   * after execute() has run, or after setFailureResult() has recorded a
   * failure without execution — use hasExecuted() to distinguish the two.
   *
   * @return bool
   *   TRUE if a result is available.
   */
  public function hasResult(): bool;

  /**
   * Checks whether execute() has been called on this instance.
   *
   * A tool can have a result without having executed (via
   * setFailureResult()); this reports actual execution, so consumers such
   * as retry logic or telemetry can tell the difference.
   *
   * @return bool
   *   TRUE if execute() has been called.
   */
  public function hasExecuted(): bool;

  /**
   * Records a failure result without executing the tool.
   *
   * For invokers whose input stage fails before execute() can be called
   * (invalid input, access denial), so consumers reading the result always
   * receive the failure rather than a BadMethodCallException.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $message
   *   The failure message.
   * @param \Drupal\tool\FailureCategory $category
   *   The failure category. Defaults to Input; see
   *   \Drupal\tool\ExecutableResult::__construct() for why.
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface|null $violations
   *   The violations behind an input failure, each carrying the input's
   *   name on its property path (#3583085). NULL when there are none.
   *
   * @return static
   *   The tool instance.
   *
   * @throws \LogicException
   *   If the tool already has a result.
   */
  public function setFailureResult(TranslatableMarkup $message, FailureCategory $category = FailureCategory::Input, ?ConstraintViolationListInterface $violations = NULL): static;

  /**
   * Sets the value for a specific input by name.
   *
   * @param string $name
   *   The name of the context.
   * @param mixed $value
   *   The value to set for the context.
   *
   * @return $this
   *   The current instance for method chaining.
   */
  public function setInputValue(string $name, mixed $value): static;

  /**
   * Gets the value of a specific input by name.
   *
   * @param string $name
   *   The name of the input.
   *
   * @return mixed
   *   The value of the input.
   */
  public function getInputValue(string $name): mixed;

  /**
   * Gets all input values.
   *
   * @return array<string, mixed>
   *   An array of input values keyed by their names.
   */
  public function getInputValues(): array;

  /**
   * Gets the typed data holding a specific input's value.
   *
   * @param string $name
   *   The name of the input.
   *
   * @return \Drupal\Core\TypedData\TypedDataInterface
   *   Fresh typed data carrying the input's resolved value: the stored
   *   value, or the definition default when none is stored. A detached
   *   wrapper, not a deep copy: replacing its value does not change the
   *   input - use setInputValue() for that - but an object value (an entity,
   *   for example) is the shared instance, so mutations to it remain
   *   visible through the tool. A resolved NULL reads back as the data
   *   type's empty shape (an empty array for maps and lists); getInputValue()
   *   is the value-level truth. A list-definition value comes back with
   *   untyped items - the effective rebuild keeps core's default item
   *   definition, while a multiple definition's items keep their data
   *   type - and validateInputs() checks each item declared as an
   *   input definition.
   */
  public function getInputData(string $name): TypedDataInterface;

  /**
   * Checks if a specific input has a value set.
   *
   * @param string $name
   *   The name of the input.
   *
   * @return bool
   *   TRUE if the input has a value, FALSE otherwise.
   */
  public function hasInputValue(string $name): bool;

  /**
   * Validates resolved executable input values without triggering execution.
   *
   * Call before access() or execute() to obtain detailed violation messages
   * suitable for caller self-correction. Locked inputs use their definition
   * default; other values resolve from explicit input, configuration, then the
   * definition default. An empty required context without a default is returned
   * as a named constraint violation. An empty context with a default resolves
   * to that default. Unexpected resolution exceptions are not suppressed.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationListInterface
   *   The constraint violations, if any.
   */
  public function validateInputs(): ConstraintViolationListInterface;

  /**
   * Sets the value for a specific output context.
   *
   * @param string $name
   *   The name of the output context.
   * @param mixed $value
   *   The value to set for the output context.
   *
   * @return $this
   *   The current instance for method chaining.
   */
  public function setOutputValue(string $name, mixed $value): static;

  /**
   * Gets the value of a specific output context.
   *
   * This is the PHP value the tool set, for the tool itself and its tests.
   * Anything that leaves the process, such as an MCP response or Drush
   * output, reads the formatted result instead: its transform events swap
   * entities for handles and spell timestamps, decimals, dates, and maps
   * keyed from zero (including empty ones) the way the advertised schema
   * describes them.
   *
   * After execute(), the outputs are the declared values the result carries,
   * on a failure as well as a success. A failure may be partial: it carries
   * what the tool had when it failed, so a required output can be missing.
   * A failure from the output check carries none.
   *
   * @param string $name
   *   The name of the output context.
   *
   * @return mixed
   *   The value of the output context. An optional output the tool did not
   *   set reads as its default value (usually NULL).
   *
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   If the output is not declared by the tool, or is required but was
   *   never set. A failure can leave a required output unset.
   *
   * @see \Drupal\tool\Tool\ToolInterface::getFormattedResult()
   */
  public function getOutputValue(string $name): mixed;

  /**
   * Gets all output values.
   *
   * These are the PHP values the tool set. Invokers send the formatted
   * result, not this.
   *
   * @return array<string, mixed>
   *   An array of output values keyed by their names. Optional outputs the
   *   tool did not set read as their default values (usually NULL). When the
   *   tool's result is a failure, a required output the tool did not return
   *   is left out instead of throwing, so what it returned is always
   *   readable.
   *
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   If a required output was never set and the tool has no failed result.
   *
   * @see \Drupal\tool\Tool\ToolInterface::getFormattedResult()
   */
  public function getOutputValues(): array;

  /**
   * Gets the typed data holding a specific output's value.
   *
   * @param string $name
   *   The name of the output.
   *
   * @return \Drupal\Core\TypedData\TypedDataInterface
   *   Fresh typed data carrying the output's resolved value: the stored
   *   value, or the definition default when none is stored. A detached
   *   wrapper, not a deep copy: replacing its value does not change the
   *   output - use setOutputValue() for that - but an object value (an entity,
   *   for example) is the shared instance, so mutations to it remain
   *   visible through the tool. A resolved NULL reads back as the data
   *   type's empty shape (an empty array for maps and lists); getOutputValue()
   *   is the value-level truth. A list-definition value comes back with
   *   untyped items - the effective rebuild keeps core's default item
   *   definition, while a multiple definition's items keep their data
   *   type - and validateOutputs() checks each item declared as an
   *   output definition.
   */
  public function getOutputData(string $name): TypedDataInterface;

  /**
   * Validates the output values against their definitions.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationList
   *   A list of constraint violations, if any.
   */
  public function validateOutputs(): ConstraintViolationList;

}
