<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ExecutableResult;

/**
 * Calls a typed method with tool inputs and publishes what it returns.
 *
 * The one place that turns validated input values into named arguments,
 * converts enum and DateTime values, and turns a return value into the
 * output map the definition promised. ToolBase uses it to call a plugin's
 * own __invoke(); MethodTool uses it to call a service method.
 *
 * @internal
 *   Shared by ToolBase and MethodTool. Plugins reach entityInputAccess()
 *   through ToolBase.
 */
trait TypedInvocationTrait {

  /**
   * The signature of the method being called.
   */
  abstract protected function typedMethodSignature(): MethodSignature;

  /**
   * Calls a method with the given values and wraps its return value.
   *
   * A method that returns an ExecutableResult sets its own message, failure
   * category, and output values, so that result is used as is, only
   * normalized when "@return ExecutableResult<T>" documents its outputs.
   *
   * @param callable $method
   *   The method to call.
   * @param array<string, mixed> $values
   *   The validated input values keyed by input name.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $message
   *   The success message.
   * @param string $where
   *   The method, for the developer error when the return shape is wrong.
   */
  protected function invokeTyped(callable $method, array $values, TranslatableMarkup $message, string $where): ExecutableResult {
    $signature = $this->typedMethodSignature();
    $returned = $method(...$this->arguments($values));
    if ($returned instanceof ExecutableResult) {
      return $signature->normalizesResult ? $this->normalizeResult($returned) : $returned;
    }

    if ($signature->returnsOutputMap) {
      if (!is_array($returned)) {
        throw new \LogicException(sprintf('%s declares several outputs and must return an array keyed by output name.', $where));
      }
      $outputs = [];
      foreach (array_intersect_key($returned, $this->getOutputDefinitions()) as $name => $value) {
        $outputs[$name] = ValueObject::normalize($value, only: $signature->outputMembers[$name] ?? NULL, omit_when_null: $signature->omittedWhenNull[$name] ?? []);
      }
      return ExecutableResult::success($message, $outputs);
    }

    if ($signature->outputName === NULL) {
      return ExecutableResult::success($message, []);
    }
    return ExecutableResult::success($message, [
      $signature->outputName => ValueObject::normalize($returned, only: $signature->outputMembers[$signature->outputName] ?? NULL, omit_when_null: $signature->omittedWhenNull[$signature->outputName] ?? []),
    ]);
  }

  /**
   * Publishes the declared outputs of a returned result as plain values.
   */
  private function normalizeResult(ExecutableResult $result): ExecutableResult {
    $signature = $this->typedMethodSignature();
    $values = $result->getContextValues();
    foreach (array_intersect_key($values, $this->getOutputDefinitions()) as $name => $value) {
      $values[$name] = ValueObject::normalize($value, only: $signature->outputMembers[$name] ?? NULL, omit_when_null: $signature->omittedWhenNull[$name] ?? []);
    }
    $normalized = $result->isSuccess()
      ? ExecutableResult::success($result->getMessage(), $values)
      : ExecutableResult::failure($result->getMessage(), $values, $result->getFailureCategory(), $result->getViolations());
    return $normalized->withCacheableDependency($result);
  }

  /**
   * Checks the operation every #[ToolEntityInput] parameter declared.
   *
   * For a checkAccess() override that makes the entity operation its whole
   * rule. Every entity passed for such a parameter, including each item of a
   * list, must grant the operation. When no entity was passed at all, such as
   * an optional entity input left empty, there is nothing to grant access on,
   * so the result is neutral rather than allowed.
   */
  protected function entityInputAccess(array $values, AccountInterface $account): AccessResultInterface {
    [$access, $checked] = $this->declaredEntityAccess($values, $account);
    return $checked ? $access : AccessResult::neutral('No entity was passed to check access on.');
  }

  /**
   * Checks the declared entity operations on the entities that were passed.
   *
   * Starts from allowed, so the result is exactly the conjunction of the
   * checks that ran. ToolBase::access() combines it with the permission and
   * checkAccess(), which is what keeps a call without an entity in check.
   *
   * @return array{0: \Drupal\Core\Access\AccessResultInterface, 1: bool}
   *   The access result, and whether any entity was checked.
   */
  private function declaredEntityAccess(array $values, AccountInterface $account): array {
    $access = AccessResult::allowed();
    $checked = FALSE;
    foreach ($this->typedMethodSignature()->entityAccess as $input => $operation) {
      $value = $values[$input] ?? NULL;
      if ($value === NULL && !$this->getInputDefinition($input)->isRequired()) {
        continue;
      }
      foreach (is_array($value) ? $value : [$value] as $entity) {
        $checked = TRUE;
        if (!$entity instanceof EntityInterface) {
          $access = $access->andIf(AccessResult::forbidden(sprintf('The %s input must be an entity to check %s access.', $input, $operation)));
          continue;
        }
        $access = $access->andIf($entity->access($operation, $account, TRUE));
      }
    }
    return [$access, $checked];
  }

  /**
   * Maps input values onto method arguments by parameter name.
   *
   * An optional input left NULL is not passed, so the method's own default
   * applies rather than an explicit NULL the parameter may not accept. A
   * nullable parameter without a default gets the NULL, since PHP requires
   * an argument for it. Values for enum and DateTime parameters are converted
   * from the scalar the input definition advertised into the object the
   * method expects, and other scalars are cast to the parameter's type.
   *
   * @param array<string, mixed> $values
   *   The validated input values keyed by input name.
   *
   * @return array<string, mixed>
   *   Named arguments for the method call.
   */
  private function arguments(array $values): array {
    $signature = $this->typedMethodSignature();
    $arguments = [];
    foreach ($signature->parameters as $parameter) {
      if (array_key_exists($parameter, $values) && $values[$parameter] !== NULL) {
        $value = $values[$parameter];
        if (isset($signature->argumentConverters[$parameter])) {
          $value = $this->convert($signature->argumentConverters[$parameter], $value);
        }
        elseif (isset($signature->scalarTypes[$parameter])) {
          $value = self::castScalar($signature->scalarTypes[$parameter], $value);
        }
        $arguments[$parameter] = $value;
      }
      elseif (in_array($parameter, $signature->nullableWithoutDefault, TRUE)) {
        $arguments[$parameter] = NULL;
      }
      // A nullable input set to NULL passes the NULL instead of leaving the
      // parameter to its PHP default (#3583106).
      elseif (array_key_exists($parameter, $values) && $this->getInputDefinition($parameter)->isNullable()) {
        $arguments[$parameter] = NULL;
      }
    }
    return $arguments;
  }

  /**
   * Casts a validated scalar to the parameter's native scalar type.
   *
   * Typed data accepts any scalar for a string or a float, and configured
   * values skip input coercion, so TRUE can arrive for a string or "3" for
   * an int. The method is called under strict types, where that would be a
   * TypeError reported as a tool failure rather than the caller's input.
   *
   * @param 'int'|'float'|'string'|'bool' $type
   *   The parameter type.
   * @param mixed $value
   *   The validated input value.
   */
  private static function castScalar(string $type, mixed $value): mixed {
    if (!is_scalar($value) || get_debug_type($value) === $type) {
      return $value;
    }
    return match ($type) {
      'int' => is_numeric($value) || is_bool($value) ? (int) $value : $value,
      'float' => is_numeric($value) || is_bool($value) ? (float) $value : $value,
      'string' => (string) $value,
      'bool' => (bool) $value,
    };
  }

  /**
   * Converts an advertised scalar into the enum case or DateTime object.
   *
   * A list converts each of its items.
   *
   * @param class-string $class
   *   The enum or DateTime class.
   * @param mixed $value
   *   The validated input value.
   */
  private function convert(string $class, mixed $value): mixed {
    if (is_array($value)) {
      return array_map(fn(mixed $item): mixed => $this->convert($class, $item), $value);
    }
    if (is_a($class, \BackedEnum::class, TRUE)) {
      return $class::from($value);
    }
    if (is_a($class, \UnitEnum::class, TRUE)) {
      return constant($class . '::' . $value);
    }
    if (is_a($class, \DateTimeInterface::class, TRUE)) {
      $spelling = is_int($value) ? '@' . $value : (string) $value;
      return new $class($spelling, new \DateTimeZone('UTC'));
    }
    return $value;
  }

}
