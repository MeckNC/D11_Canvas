<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\tool\ExecutableResult;
use Drupal\tool\FormattedExecutableResult;

/**
 * The outcome of running one tool call through the runner.
 *
 * ToolRunner::run() returns one of these for every call, denied or
 * completed: the result, the formatted result the wire consumers read
 * (message, hints, transformed context values), and the resolved input
 * values as the transform pipeline left them.
 *
 * In this phase the invocation is a view over the tool instance the runner
 * drove (https://git.drupalcode.org/project/tool/-/work_items/3583078,
 * phase 1). The per-call state it exposes is intended to move into it, so
 * code written against this class does not change when that happens.
 *
 * @api
 */
final class ToolInvocation {

  /**
   * Constructs a ToolInvocation.
   *
   * @param \Drupal\tool\Tool\ToolInterface|null $tool
   *   The instance the runner drove, or NULL when the call was denied
   *   before the tool was instantiated.
   * @param \Drupal\tool\ExecutableResult|null $result
   *   The result, for an invocation without an instance.
   */
  private function __construct(
    private readonly ?ToolInterface $tool,
    private readonly ?ExecutableResult $result,
  ) {
  }

  /**
   * Builds the invocation for a call that reached the tool instance.
   *
   * The instance carries the result, including a failure the runner seeded
   * for a call that never executed.
   *
   * @internal
   *   Runner-only; not part of the public API.
   */
  public static function forTool(ToolInterface $tool): self {
    return new self($tool, NULL);
  }

  /**
   * Builds the invocation for a call denied before instantiation.
   *
   * @internal
   *   Runner-only; not part of the public API.
   */
  public static function forFailure(ExecutableResult $result): self {
    return new self(NULL, $result);
  }

  /**
   * Gets the result of the call.
   */
  public function getResult(): ExecutableResult {
    return $this->result ?? $this->tool->getResult();
  }

  /**
   * Gets the formatted result: the message, hints, and wire-shaped values.
   *
   * A call denied before instantiation formats as its bare result: no
   * output was produced, so there is nothing to transform.
   */
  public function getFormattedResult(): FormattedExecutableResult {
    if ($this->tool !== NULL) {
      return $this->tool->getFormattedResult();
    }
    return new FormattedExecutableResult($this->result);
  }

  /**
   * Gets the instance the runner drove, or NULL for a pre-instance denial.
   *
   * The deprecation-window bridge for invokers whose own public API exposes
   * the instance - the ai connector's getPluginInstance() is read directly
   * by ai_agents - so this call's outcome can become the instance such
   * consumers see. New code reads the invocation itself; this accessor
   * leaves with the stateful instance path (#3583078, phase 3).
   *
   * @internal
   *   Deprecation-window bridge for the stateful instance path; removed
   *   in a later phase, not frozen by rc1.
   */
  public function getTool(): ?ToolInterface {
    return $this->tool;
  }

  /**
   * Whether the call reached execute().
   *
   * FALSE for every pre-execution outcome: a denial before instantiation,
   * invalid input, or an access denial. Invokers that present executed
   * failures differently from pre-execution refusals branch on this.
   */
  public function hasExecuted(): bool {
    return $this->tool !== NULL && $this->tool->hasExecuted();
  }

  /**
   * Whether the call processed caller input at all.
   *
   * FALSE for a call denied before the tool was instantiated: no input was
   * stored, so the input readers below have nothing to answer with.
   */
  public function hasResolvedInputs(): bool {
    return $this->tool !== NULL;
  }

  /**
   * Gets an input value as the transform pipeline resolved it.
   *
   * Readable on failed calls too: a consumer that mirrors resolved values,
   * such as the ai connector's context mirroring, reads them whether or
   * not the call went on to execute.
   *
   * @throws \BadMethodCallException
   *   When the call was denied before the tool was instantiated.
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   When the input has no value and no default.
   */
  public function getInputValue(string $name): mixed {
    if ($this->tool === NULL) {
      throw new \BadMethodCallException('The call was denied before the tool was instantiated; no input was processed.');
    }
    return $this->tool->getInputValue($name);
  }

  /**
   * Gets the input definitions, with any per-call refinements applied.
   *
   * @return \Drupal\tool\TypedData\InputDefinitionInterface[]
   *   The input definitions, keyed by name.
   *
   * @throws \BadMethodCallException
   *   When the call was denied before the tool was instantiated.
   */
  public function getInputDefinitions(): array {
    if ($this->tool === NULL) {
      throw new \BadMethodCallException('The call was denied before the tool was instantiated; no input was processed.');
    }
    return $this->tool->getInputDefinitions();
  }

}
