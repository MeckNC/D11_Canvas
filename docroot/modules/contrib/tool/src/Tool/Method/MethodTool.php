<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Exception\InputException;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * A tool that calls a #[ToolMethod] attributed method on a service.
 *
 * One plugin class serves every attributed method. The definition names the
 * service and the method; the shared invocation code maps the validated
 * input values onto the method arguments by name and publishes the return
 * value as the output.
 *
 * @see \Drupal\tool\Attribute\ToolMethod
 * @internal
 *   The plugin class of every method tool; callers hold a ToolInterface.
 */
final class MethodTool extends ToolBase {

  /**
   * The service that owns the method.
   *
   * Protected rather than private so DependencySerializationTrait can
   * serialize the plugin without the service instance.
   */
  protected object $service;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    assert($plugin_definition instanceof MethodToolDefinition);
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->service = $container->get($plugin_definition->getServiceId());
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * ToolBase reports an \InvalidArgumentException to the caller as an input
   * error with its message, which suits a plugin written as a tool. A
   * service method was not written for that audience: its message can name
   * services or query internals, and it usually signals a bug rather than a
   * caller mistake. So only an InputException keeps that treatment; any
   * other \InvalidArgumentException is logged and reported as a failed run.
   */
  protected function doExecute(array $values): ExecutableResult {
    $definition = $this->definition();
    $where = $this->service::class . '::' . $definition->getMethod() . '()';
    try {
      return $this->invokeTyped(
        $this->service->{$definition->getMethod()}(...),
        $values,
        new TranslatableMarkup('@label completed.', ['@label' => $definition->getLabel()]),
        $where,
      );
    }
    catch (InputException $e) {
      throw $e;
    }
    catch (\InvalidArgumentException $e) {
      throw new \RuntimeException(sprintf('%s threw %s: %s', $where, $e::class, $e->getMessage()), 0, $e);
    }
  }

  /**
   * {@inheritdoc}
   *
   * Every check the attribute declares must allow access. ::access() requires
   * the declared permission through ToolManager::checkPermission() and the
   * operation on every entity passed for a #[ToolEntityInput] parameter, so
   * this covers the custom access method. Discovery rejects a method with no
   * checks, so the bare allowed result only reaches a caller combined with
   * the permission or an entity operation.
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $definition = $this->definition();

    $access = AccessResult::allowed();
    if ($definition->getAccessMethod() !== NULL) {
      $result = $this->service->{$definition->getAccessMethod()}($values, $account, $this->getInvoker());
      if (!$result instanceof AccessResultInterface) {
        throw new \LogicException(sprintf('%s::%s() must return an AccessResultInterface.', $this->service::class, $definition->getAccessMethod()));
      }
      $access = $access->andIf($result);
    }

    return $return_as_object ? $access : $access->isAllowed();
  }

  /**
   * {@inheritdoc}
   */
  protected function typedMethodSignature(): MethodSignature {
    return $this->definition()->getSignature();
  }

  /**
   * The typed plugin definition.
   */
  private function definition(): MethodToolDefinition {
    $definition = $this->getPluginDefinition();
    assert($definition instanceof MethodToolDefinition);
    return $definition;
  }

}
