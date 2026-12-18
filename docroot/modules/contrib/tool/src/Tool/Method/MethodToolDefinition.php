<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

use Drupal\tool\Tool\ToolDefinition;

/**
 * The definition of a tool backed by a service method.
 *
 * Carries what MethodTool needs at run time on top of the regular tool
 * definition: which service to call, which method, and how to decide access.
 * The method signature itself lives on the parent, shared with plugins that
 * declare __invoke().
 *
 * @api
 */
final class MethodToolDefinition extends ToolDefinition {

  /**
   * The container ID of the service that owns the method.
   */
  protected string $serviceId;

  /**
   * The method to call.
   */
  protected string $method;

  /**
   * A public access method on the service, if any.
   */
  protected ?string $accessMethod = NULL;

  /**
   * Gets the service ID.
   */
  public function getServiceId(): string {
    return $this->serviceId;
  }

  /**
   * Gets the method name.
   */
  public function getMethod(): string {
    return $this->method;
  }

  /**
   * Gets the access method name, if any.
   */
  public function getAccessMethod(): ?string {
    return $this->accessMethod;
  }

  /**
   * {@inheritdoc}
   *
   * A method tool always has a signature.
   *
   * @internal
   *   Set by discovery and read at execution; MethodSignature is not a
   *   public API.
   */
  public function getSignature(): MethodSignature {
    assert($this->signature !== NULL);
    return $this->signature;
  }

  /**
   * Gets the parameter names in declaration order.
   *
   * @return string[]
   *   The parameter names.
   */
  public function getParameters(): array {
    return $this->getSignature()->parameters;
  }

  /**
   * Gets entity access operations keyed by input name.
   *
   * @return array<string, string>
   *   The operations.
   */
  public function getEntityAccess(): array {
    return $this->getSignature()->entityAccess;
  }

  /**
   * Gets the output name for the return value, or NULL for a void method.
   */
  public function getOutputName(): ?string {
    return $this->getSignature()->outputName;
  }

  /**
   * Whether the return value is an array keyed by the declared outputs.
   */
  public function returnsOutputMap(): bool {
    return $this->getSignature()->returnsOutputMap;
  }

  /**
   * Gets the classes input values are converted into, keyed by input name.
   *
   * @return array<string, class-string>
   *   The converter classes.
   */
  public function getArgumentConverters(): array {
    return $this->getSignature()->argumentConverters;
  }

}
