<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\Plugin\PluginWithFormsTrait;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Utility\Error;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\Event\ToolOutputTransformEvent;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Exception\InputException;
use Drupal\tool\FailureCategory;
use Drupal\tool\FormattedExecutableResult;
use Drupal\tool\Tool\Method\MethodSignature;
use Drupal\tool\Tool\Method\TypedInvocationTrait;
use Drupal\tool\ToolMessages;
use Drupal\tool\TypedInputsTrait;
use Drupal\tool\TypedOutputsTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Base class for tool plugins.
 *
 * @api
 */
abstract class ToolBase extends PluginBase implements ToolCallInterface, ContainerFactoryPluginInterface {
  use PluginWithFormsTrait;
  use TypedInputsTrait {
    TypedInputsTrait::setInputValue as doSetInputValue;
  }
  use TypedOutputsTrait;
  use TypedInvocationTrait;

  /**
   * The result of the tool execution.
   *
   * @var \Drupal\tool\ExecutableResult|null
   */
  protected ?ExecutableResult $result;

  /**
   * The memoized formatted result.
   *
   * Computed once per execution by getFormattedResult() and reset by
   * execute(), so repeated getters do not re-run the output transform
   * event pipeline.
   *
   * @var \Drupal\tool\FormattedExecutableResult|null
   */
  protected ?FormattedExecutableResult $formattedResult = NULL;

  /**
   * Whether execute() has been called on this instance.
   *
   * Distinct from a result being available: setFailureResult() records a
   * result without executing.
   *
   * @var bool
   */
  protected bool $executed = FALSE;

  /**
   * The invoker, or NULL when called directly from PHP.
   */
  protected ?Invoker $invoker = NULL;

  /**
   * Constructs a ToolBase object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Symfony\Contracts\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   The event dispatcher.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The tool logger channel. Subclasses redeclaring this property must use
   *   the exact type LoggerChannelInterface; any other type is a fatal
   *   property type mismatch.
   */
  final public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected AccountInterface $currentUser,
    protected EventDispatcherInterface $eventDispatcher,
    protected LoggerChannelInterface $logger,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->setConfiguration($configuration);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('current_user'),
      $container->get('event_dispatcher'),
      $container->get('logger.channel.tool'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function setInvoker(string|Invoker $invoker): static {
    $this->invoker = Invoker::from($invoker);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getInvoker(): ?Invoker {
    return $this->invoker;
  }

  /**
   * {@inheritdoc}
   */
  public function hasInvoker(): bool {
    return $this->invoker !== NULL;
  }

  /**
   * {@inheritdoc}
   *
   * Overrides the trait implementation to dispatch a ToolInputTransformEvent,
   * allowing subscribers to transform the value based on the invoker identity
   * before it is stored.
   */
  public function setInputValue(string $name, $value): static {
    $definition = $this->getInputDefinition($name);
    $event = new ToolInputTransformEvent($name, $value, $this, $this->invoker, $definition);
    $this->eventDispatcher->dispatch($event);
    $value = $event->getValue();

    $this->doSetInputValue($name, $value);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function checkRequirements(): void {
    // No requirements by default.
  }

  /**
   * {@inheritdoc}
   */
  public function execute(): static {
    $this->executed = TRUE;
    $this->formattedResult = NULL;
    try {
      $this->result = $this->doExecute($this->getExecutableValues());
    }
    catch (InputException $e) {
      // A rejected input, from validation in getExecutableValues() or from
      // the tool's own check in doExecute(). The exception carries the
      // violations with the input's name on each path (#3583085); its
      // message is plain text already. Without violations the reason is the
      // message.
      $violations = $e->getViolations();
      $this->result = ExecutableResult::failure(
        $violations->count() > 0 ? ToolMessages::invalidInput($violations) : new TranslatableMarkup('Invalid input: @message', ['@message' => $e->getMessage()]),
        NULL,
        FailureCategory::Input,
        $violations,
      );
    }
    catch (\InvalidArgumentException $e) {
      // An \InvalidArgumentException a tool throws itself: curated reason
      // text invokers surface so the caller can correct their input.
      $this->result = ExecutableResult::failure(new TranslatableMarkup('Invalid input: @message', ['@message' => $e->getMessage()]), NULL, FailureCategory::Input);
    }
    catch (\Throwable $e) {
      // Unexpected exceptions may carry internals (paths, service names,
      // query fragments) that must not flow into results read by end users
      // or LLMs. Log the detail and surface only the exception type.
      Error::logException($this->logger, $e);
      $this->result = ExecutableResult::failure(ToolMessages::unexpectedFailure($e), NULL, FailureCategory::Runtime);
    }
    // The declared values the result carries become the outputs, on a
    // failure as well as a success, so a caller reads them through
    // getOutputValue() either way. Every path resets them, so a failure
    // never shows the outputs of an earlier execution (#3583039).
    if ($provided_definitions = $this->getOutputDefinitions()) {
      $this->outputs = [];
      foreach ($this->result->getContextValues() as $context_name => $value) {
        if (!isset($provided_definitions[$context_name])) {
          continue;
        }
        try {
          $this->setOutputValue($context_name, $value);
        }
        catch (\Throwable $e) {
          if ($this->result->isSuccess()) {
            throw $e;
          }
          // A failure may be partial and is not held to its output
          // definitions, but a value its output cannot store, such as a
          // string for a list, must not turn the failure into an exception
          // that hides its message (#3582942). The value is left out.
          // @todo Leave the value out of the formatted result too in
          //   https://git.drupalcode.org/project/tool/-/work_items/3583124
          Error::logException($this->logger, $e);
        }
      }
    }
    // Only a success promises its outputs.
    if ($this->result->isSuccess()) {
      $this->failOnOutputViolations();
    }
    return $this;
  }

  /**
   * Replaces a successful result with a failure when the outputs are invalid.
   *
   * The output definitions are the tool's contract with its caller. A
   * required output that was never set, or a value that fails its
   * definition, is a bug in the tool, not something the caller can fix by
   * changing its arguments, so the failure is categorized as Runtime and
   * the detail is logged against the tool. The failure carries no values,
   * so the outputs are cleared with it: a caller cannot read the rejected
   * values back through getOutputValue().
   */
  private function failOnOutputViolations(): void {
    $violations = $this->validateOutputs();
    if ($violations->count() === 0) {
      return;
    }
    $this->logger->error('Tool @tool returned invalid outputs: @violations', [
      '@tool' => $this->getPluginId(),
      '@violations' => (string) $violations,
    ]);
    // The list's own string form prefixes every violation with its
    // typed-data root class, which is log detail, not caller detail
    // (#3583057): the result message carries each violation as its path and
    // reason, rendered once as plain text (#3583065), and the violations
    // ride on the result for callers that read them.
    $this->outputs = [];
    $this->result = ExecutableResult::failure(
      new TranslatableMarkup("Tool execution failed:\n@violations", ['@violations' => ToolMessages::violationList($violations)]),
      NULL,
      FailureCategory::Runtime,
      $violations,
    );
  }

  /**
   * Executes the tool with the provided values.
   *
   * Called by execute() with the validated input values. A plugin either
   * overrides this and returns an ExecutableResult, or declares a public
   * typed __invoke() and leaves this alone: the parameters of __invoke()
   * are then the inputs, its return value the output, and this default
   * calls it with the values as named arguments. Discovery rejects a plugin
   * that does neither. See docs/developers/creating-a-tool.md.
   *
   * @param array $values
   *   The values to execute the tool with.
   *
   * @return \Drupal\tool\ExecutableResult
   *   The result of the tool execution.
   */
  protected function doExecute(array $values): ExecutableResult {
    $definition = $this->getPluginDefinition();
    assert($definition instanceof ToolDefinition);
    return $this->invokeTyped(
      \Closure::fromCallable([$this, '__invoke']),
      $values,
      new TranslatableMarkup('@label completed.', ['@label' => $definition->getLabel()]),
      static::class . '::__invoke()',
    );
  }

  /**
   * The signature of the typed method behind this tool.
   *
   * @throws \LogicException
   *   When the plugin has no typed method, which discovery guarantees never
   *   reaches execution for a plugin created through the tool manager.
   *
   * @internal
   *   Read at execution; MethodSignature is not a public API.
   */
  protected function typedMethodSignature(): MethodSignature {
    $definition = $this->getPluginDefinition();
    assert($definition instanceof ToolDefinition);
    $signature = $definition->getSignature();
    if ($signature === NULL) {
      throw new \LogicException(sprintf('%s neither overrides doExecute() nor declares a public __invoke() method.', static::class));
    }
    return $signature;
  }

  /**
   * {@inheritdoc}
   */
  public function access(?AccountInterface $account = NULL, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $account = $account ?? $this->currentUser;
    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    $definition = $this->getPluginDefinition();
    $permission_access = ToolManager::checkPermission($definition, $account);
    if (!$permission_access->isAllowed()) {
      return $return_as_object ? $permission_access : FALSE;
    }
    try {
      $values = $this->getExecutableValues();
    }
    catch (\InvalidArgumentException) {
      // Fail closed on invalid input rather than letting the exception reach a
      // caller that expects an access result (#3582961). The reason stays
      // generic because the violations are TranslatableMarkup with render
      // placeholders in them; ::validateInputs() is where a caller gets the
      // detail. Not cacheable because ::setInputValue() can turn this into
      // a grant.
      $access = AccessResult::forbidden('Tool input validation failed.')
        ->setCacheMaxAge(0);
      return $return_as_object ? $access : FALSE;
    }
    catch (\Throwable $e) {
      // Anything else, such as an unknown constraint, fails closed too. The
      // detail goes to the log, not the access reason (#3583090).
      Error::logException($this->logger, $e);
      $access = AccessResult::forbidden('Tool input validation failed.')
        ->setCacheMaxAge(0);
      return $return_as_object ? $access : FALSE;
    }

    $check = $this->checkAccess($values, $account, TRUE);
    // A bare bool carries no cacheability metadata, so it must not be cached.
    $result = $permission_access->andIf(is_bool($check) ? AccessResult::allowedIf($check)->setCacheMaxAge(0) : $check);
    // The operations a typed tool declares with #[ToolEntityInput] hold
    // whatever checkAccess() decides, so an override cannot drop them.
    if ($definition->getSignature()?->entityAccess) {
      $result = $result->andIf($this->declaredEntityAccess($values, $account)[0]);
    }
    return $return_as_object ? $result : $result->isAllowed();
  }

  /**
   * Checks whether an account may run this tool with the given values.
   *
   * By default, allows access when the tool declares a permission: a
   * permission-only tool needs no override. A tool with no declared
   * permission must override this method, or ::access() itself, to grant
   * access; discovery rejects a definition with no access rule at all. An
   * override decides on its own authority - ::access() has already
   * required the declared permission before calling this, so there is no
   * need to call the parent or to check that permission again; whatever an
   * override returns is combined with the permission result through
   * andIf().
   *
   * ::access() calls this only once the account satisfies the permission the
   * tool declares and the inputs have been resolved and validated, so the
   * values are valid by the time this runs and the account is already
   * resolved. An implementation is free to ignore the values and answer on
   * the account alone.
   *
   * @param array $values
   *   The resolved and validated executable values, keyed by input name.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account to check access for, already resolved by ::access().
   * @param bool $return_as_object
   *   Whether to return the result as an AccessResult object or a boolean.
   *
   * @return bool|\Drupal\Core\Access\AccessResultInterface
   *   Returns an AccessResult object or a boolean indicating access status.
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    $definition = $this->getPluginDefinition();
    // ::access() has already required the declared permission; without a
    // declared permission this default has nothing to grant on.
    $access = AccessResult::allowedIf($definition->getPermission() !== NULL);
    return $return_as_object ? $access : $access->isAllowed();
  }

  /**
   * {@inheritdoc}
   */
  public function getResultMessage(): TranslatableMarkup {
    if (!isset($this->result)) {
      throw new \BadMethodCallException('The action message cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result->getMessage();
  }

  /**
   * {@inheritdoc}
   */
  public function getResultStatus(): bool {
    if (!isset($this->result)) {
      throw new \BadMethodCallException('The action status cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result->isSuccess();
  }

  /**
   * {@inheritdoc}
   */
  public function getResult(): ExecutableResult {
    if (!isset($this->result)) {
      throw new \BadMethodCallException('The action result cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result;
  }

  /**
   * {@inheritdoc}
   */
  public function hasResult(): bool {
    return isset($this->result);
  }

  /**
   * {@inheritdoc}
   */
  public function hasExecuted(): bool {
    return $this->executed;
  }

  /**
   * {@inheritdoc}
   */
  public function setFailureResult(TranslatableMarkup $message, FailureCategory $category = FailureCategory::Input, ?ConstraintViolationListInterface $violations = NULL): static {
    if (isset($this->result)) {
      throw new \LogicException('Cannot set a failure result: the tool already has a result.');
    }
    $this->result = ExecutableResult::failure($message, NULL, $category, $violations);
    $this->formattedResult = NULL;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormattedResult(): FormattedExecutableResult {
    if ($this->formattedResult !== NULL) {
      return $this->formattedResult;
    }
    $result = $this->getResult();

    // Dispatch per-output-value transform events.
    $context_values = $result->getContextValues();
    $transformed_values = [];
    $hints = [];
    $output_definitions = $this->getOutputDefinitions();
    try {
      foreach ($context_values as $name => $value) {
        // Result values without a declared output definition pass through
        // untransformed, mirroring the isset() filter in execute().
        if (!isset($output_definitions[$name])) {
          $transformed_values[$name] = $value;
          continue;
        }
        // An optional output holding null is absent, not a null value, unless
        // the output carries null; it is left out the way execute() left it
        // unset (#3583043).
        if ($value === NULL && !$output_definitions[$name]->isRequired() && !$output_definitions[$name]->isNullable()) {
          continue;
        }
        $output_event = new ToolOutputTransformEvent($name, $value, $this, $this->invoker, $output_definitions[$name]);
        $this->eventDispatcher->dispatch($output_event);
        $transformed_values[$name] = $output_event->getValue();
        if ($output_event->getMessages()) {
          $hints = array_merge($hints, $output_event->getMessages());
        }
      }
    }
    catch (\Throwable $e) {
      // The tool has run, so a transform failure is not an input problem,
      // even for a handle exception. It is handled the way execute() handles
      // a throwing doExecute(): log the detail and surface only the type. The
      // tool has a result, which setFailureResult() refuses to replace, so the
      // result is set here. A failure the tool returned itself is kept: its
      // reason is more useful than the exception type.
      Error::logException($this->logger, $e);
      if ($result->isSuccess()) {
        $this->result = ExecutableResult::failure(ToolMessages::unexpectedFailure($e), $context_values, FailureCategory::Runtime);
      }
      return $this->formattedResult = new FormattedExecutableResult($this->result);
    }

    return $this->formattedResult = new FormattedExecutableResult(
      $result,
      $transformed_values,
      $hints,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormClass($operation) {
    /** @var \Drupal\tool\Tool\ToolDefinition $tool_definition */
    $tool_definition = $this->getPluginDefinition();
    return $tool_definition->getForm($operation);
  }

}
