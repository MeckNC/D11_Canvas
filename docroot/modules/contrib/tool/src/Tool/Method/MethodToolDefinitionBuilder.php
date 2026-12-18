<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Utility\Error;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\TypedData\ListInputDefinition;
use Psr\Log\LoggerInterface;

/**
 * Builds tool definitions from #[ToolMethod] attributes on service classes.
 *
 * Finds the attributed methods, including __invoke() for a class-level
 * attribute, and adds what only a service method needs: the plugin ID, the
 * label and description, the provider, and the access declaration. How the
 * method's signature becomes inputs and outputs is TypedMethodDescriber's job.
 *
 * With a logger, a method that cannot be exposed is logged and skipped, so
 * one broken tool does not take down every other tool on the site. Without
 * one, the first such method throws.
 *
 * @internal
 */
final class MethodToolDefinitionBuilder {

  /**
   * Constructs a MethodToolDefinitionBuilder.
   *
   * @param \Drupal\tool\Tool\Method\TypedMethodDescriber $describer
   *   Describes a method's signature as inputs and outputs.
   * @param \Psr\Log\LoggerInterface|null $logger
   *   Logs methods that are skipped. NULL throws for them instead.
   */
  public function __construct(
    private readonly TypedMethodDescriber $describer,
    private readonly ?LoggerInterface $logger = NULL,
  ) {}

  /**
   * Builds definitions for every attributed method of the given services.
   *
   * @param array<string, class-string> $services
   *   Service classes keyed by service ID.
   * @param array<string, mixed> $plugin_definitions
   *   Definitions of tool plugin classes, keyed by plugin ID. A method tool
   *   may not reuse one of these IDs.
   *
   * @return array<string, \Drupal\tool\Tool\Method\MethodToolDefinition>
   *   Tool definitions keyed by plugin ID.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   Without a logger, when a method cannot be exposed as a tool or its ID
   *   is already taken.
   */
  public function build(array $services, array $plugin_definitions = []): array {
    $definitions = [];
    foreach ($services as $service_id => $class) {
      try {
        $found = $this->attributedMethods($service_id, $class);
      }
      catch (InvalidPluginDefinitionException $e) {
        $this->skip($service_id, $e);
        continue;
      }
      foreach ($found as [$method, $reflected, $output_attributes]) {
        $where = sprintf('%s::%s()', $class, $method->getName());
        try {
          $attribute = $reflected->newInstance();
        }
        catch (InvalidPluginDefinitionException $e) {
          $this->skip($service_id, $e);
          continue;
        }
        catch (\Error | \InvalidArgumentException $e) {
          $this->skip($service_id, self::unreadableAttribute($service_id, $where, $e));
          continue;
        }
        $id = $attribute->id;
        if (!$method->isPublic()) {
          $this->skip($id ?? $service_id, new InvalidPluginDefinitionException($id ?? $service_id, sprintf('%s carries #[ToolMethod] but is not public, so it cannot be called.', $where)));
          continue;
        }
        if ($id === NULL) {
          $this->skip($service_id, new InvalidPluginDefinitionException($service_id, sprintf('%s::%s() has no tool ID. Set id on #[ToolMethod].', $class, $method->getName())));
          continue;
        }
        try {
          $definition = $this->buildDefinition($id, $service_id, $method, $attribute, $output_attributes);
          if (isset($plugin_definitions[$id])) {
            throw new InvalidPluginDefinitionException($id, sprintf('The tool "%s" is defined both by a plugin class and by %s::%s().', $id, $service_id, $method->getName()));
          }
          if (isset($definitions[$id])) {
            throw new InvalidPluginDefinitionException($id, sprintf('%s::%s() and %s::%s() both define the tool "%s".', $services[$definitions[$id]->getServiceId()], $definitions[$id]->getMethod(), $class, $method->getName(), $id));
          }
        }
        catch (InvalidPluginDefinitionException $e) {
          $this->skip($id, $e);
          continue;
        }
        catch (\Error | \InvalidArgumentException $e) {
          $this->skip($id, self::unreadableAttribute($id, $where, $e));
          continue;
        }
        $definitions[$id] = $definition;
      }
    }
    return $definitions;
  }

  /**
   * Finds the methods of a service class that carry #[ToolMethod].
   *
   * @param string $service_id
   *   The service ID.
   * @param class-string $class
   *   The service class.
   *
   * @return list<array{\ReflectionMethod, \ReflectionAttribute<\Drupal\tool\Attribute\ToolMethod>, \ReflectionAttribute[]}>
   *   The method, its #[ToolMethod] attribute, and the #[ToolOutput]
   *   attributes next to it. A class-level attribute is paired with
   *   __invoke(). Attributes are not instantiated here, so one that fails
   *   to instantiate skips only its own tool.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   When the class carries #[ToolMethod] but has no public __invoke().
   */
  private function attributedMethods(string $service_id, string $class): array {
    $reflection = new \ReflectionClass($class);
    $found = [];
    foreach ($reflection->getAttributes(ToolMethod::class) as $attribute) {
      if (!$reflection->hasMethod('__invoke') || !$reflection->getMethod('__invoke')->isPublic()) {
        throw new InvalidPluginDefinitionException($service_id, sprintf('%s carries #[ToolMethod] on the class but has no public __invoke() method.', $class));
      }
      $found[] = [
        $reflection->getMethod('__invoke'),
        $attribute,
        $reflection->getAttributes(ToolOutput::class),
      ];
    }
    // Every method, so a non-public one is reported instead of ignored.
    foreach ($reflection->getMethods() as $method) {
      foreach ($method->getAttributes(ToolMethod::class) as $attribute) {
        $found[] = [$method, $attribute, $method->getAttributes(ToolOutput::class)];
      }
    }
    return $found;
  }

  /**
   * Wraps an attribute that PHP could not instantiate as a definition error.
   *
   * A mistyped argument name or a missing required argument surfaces as an
   * \Error from ReflectionAttribute::newInstance(), and an attribute's own
   * validation as an \InvalidArgumentException.
   */
  public static function unreadableAttribute(string $id, string $where, \Throwable $e): InvalidPluginDefinitionException {
    return new InvalidPluginDefinitionException($id, sprintf('An attribute on %s cannot be read: %s', $where, $e->getMessage()), 0, $e);
  }

  /**
   * Logs a method that cannot be exposed, or throws without a logger.
   *
   * @param string $id
   *   The tool ID, or the service ID when no tool ID is known yet.
   * @param \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException $e
   *   Why the method cannot be exposed.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   When no logger was given.
   */
  private function skip(string $id, InvalidPluginDefinitionException $e): void {
    if ($this->logger === NULL) {
      throw $e;
    }
    Error::logException($this->logger, $e, 'Skipped the tool %plugin_id: @message', ['%plugin_id' => $id]);
  }

  /**
   * Builds the definition for one attributed method.
   *
   * @param string $id
   *   The tool ID.
   * @param string $service_id
   *   The service ID.
   * @param \ReflectionMethod $method
   *   The method, __invoke() for a class-level attribute.
   * @param \Drupal\tool\Attribute\ToolMethod $attribute
   *   The attribute instance.
   * @param \ReflectionAttribute[] $output_attributes
   *   The #[ToolOutput] attributes found next to the #[ToolMethod].
   */
  private function buildDefinition(string $id, string $service_id, \ReflectionMethod $method, ToolMethod $attribute, array $output_attributes): MethodToolDefinition {
    $class = $method->getDeclaringClass()->getName();
    $doc = MethodDocBlock::fromMethod($method);

    $described = $this->describer->describe($method, $id, [], [], $output_attributes);

    if ($attribute->permission === NULL && $attribute->access === NULL && !self::alwaysChecksAnEntity($described)) {
      throw new InvalidPluginDefinitionException($id, sprintf('%s::%s() declares no access check that runs on every call. Set permission or access on #[ToolMethod], or take a required entity parameter with #[ToolEntityInput]. An optional entity input left out, or an empty list of entities, has nothing to check.', $class, $method->getName()));
    }
    if ($attribute->access !== NULL && !$method->getDeclaringClass()->hasMethod($attribute->access)) {
      throw new InvalidPluginDefinitionException($id, sprintf('%s::%s() names the access method "%s", which does not exist on %s.', $class, $method->getName(), $attribute->access, $class));
    }
    if ($attribute->access !== NULL) {
      $access_method = $method->getDeclaringClass()->getMethod($attribute->access);
      if (!$access_method->isPublic() || $access_method->isStatic()) {
        throw new InvalidPluginDefinitionException($id, sprintf('%s::%s() names the access method "%s", which must be public and not static.', $class, $method->getName(), $attribute->access));
      }
    }
    // ToolManager::processDefinition() rejects this too, but there it fails
    // discovery for every tool rather than skipping this one.
    if ($attribute->permission !== NULL && str_contains($attribute->permission, ',') && str_contains($attribute->permission, '+')) {
      throw new InvalidPluginDefinitionException($id, sprintf('%s::%s() declares the permission "%s", which mixes "," and "+". A route-style permission string uses one operator.', $class, $method->getName(), $attribute->permission));
    }

    $description = $attribute->description ?? $doc->summary;
    if ($description === '') {
      throw new InvalidPluginDefinitionException($id, sprintf('%s::%s() has no description. Add a docblock summary or set description on #[ToolMethod].', $class, $method->getName()));
    }

    return new MethodToolDefinition([
      'id' => $id,
      'class' => MethodTool::class,
      'provider' => $this->providerFromClass($class),
      'label' => $this->markup($attribute->label ?? TypedMethodDescriber::humanize($method->getName() === '__invoke' ? $method->getDeclaringClass()->getShortName() : $method->getName())),
      'description' => $this->markup($description),
      'operation' => $attribute->operation,
      'destructive' => $attribute->destructive,
      'input_definitions' => $described['inputs'],
      'output_definitions' => $described['outputs'],
      'signature' => $described['signature'],
      'serviceId' => $service_id,
      'method' => $method->getName(),
      'permission' => $attribute->permission,
      'accessMethod' => $attribute->access,
    ]);
  }

  /**
   * Whether an entity operation is checked on every call, whatever the input.
   *
   * Only a required single entity guarantees that: an optional one may be
   * left out, and a list of entities may be empty.
   *
   * @param array{inputs: array<string, \Drupal\tool\TypedData\InputDefinitionInterface>, signature: \Drupal\tool\Tool\Method\MethodSignature} $described
   *   The described method.
   */
  private static function alwaysChecksAnEntity(array $described): bool {
    foreach (array_keys($described['signature']->entityAccess) as $name) {
      $input = $described['inputs'][$name];
      if ($input->isRequired() && !$input instanceof ListInputDefinition) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Derives the provider from a class namespace, as core's discovery does.
   *
   * Drupal\album\AlbumManager gives "album", and Drupal\Core\... gives "core".
   * A class outside the Drupal namespace has no provider of its own, so it
   * falls back to this module.
   */
  private function providerFromClass(string $class): string {
    if (preg_match('/^Drupal\\\\(\w+)\\\\/', $class, $matches)) {
      return mb_strtolower($matches[1]);
    }
    return 'tool';
  }

  /**
   * Wraps developer-authored text so it renders without translation lookup.
   *
   * Tool definitions require TranslatableMarkup. Passing the docblock text as
   * the source string would register every method description as a
   * translatable source, so it travels as a placeholder instead.
   */
  private function markup(TranslatableMarkup|string $text): TranslatableMarkup {
    if ($text instanceof TranslatableMarkup) {
      return $text;
    }
    return new TranslatableMarkup('@text', ['@text' => Markup::create($text)]);
  }

}
