<?php

declare(strict_types=1);

namespace Drupal\tool\DependencyInjection;

use Composer\Autoload\ClassLoader;
use Drupal\tool\Attribute\ToolMethod;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Records which services have #[ToolMethod] attributed methods.
 *
 * Plugin discovery cannot ask the compiled container which classes back its
 * services, so this pass looks while the container is being built and stores
 * the answer in the "tool.method_tools" parameter as a map of service ID to
 * class. The tool manager reads that parameter at discovery time and builds a
 * definition for each attributed method.
 *
 * Loading every service class would cost far more than inspecting it: on a
 * site with about 900 services, autoloading them takes over 100 ms of a
 * container rebuild while reflecting them takes about 1 ms. So the pass reads
 * each class file first and only loads a class whose source mentions the
 * attribute, which costs about 10 ms and loads nothing else. A service whose
 * class inherits an attributed method without naming the attribute in its own
 * file can opt in with the "tool.methods" tag.
 *
 * @internal
 *   Registered by ToolServiceProvider.
 */
final class ToolMethodPass implements CompilerPassInterface {

  /**
   * The container parameter that holds the discovered services.
   */
  public const PARAMETER = 'tool.method_tools';

  /**
   * A service tag that forces inspection without the source pre-check.
   */
  public const TAG = 'tool.methods';

  /**
   * The Composer class loader, used to find class files without loading them.
   */
  private ?ClassLoader $classLoader = NULL;

  /**
   * {@inheritdoc}
   */
  public function process(ContainerBuilder $container): void {
    $services = [];
    foreach ($container->getDefinitions() as $id => $definition) {
      if ($definition->isAbstract() || $definition->isSynthetic()) {
        continue;
      }
      $class = $this->resolveClassName($container, $definition);
      if ($class === NULL || (!$definition->hasTag(self::TAG) && !$this->sourceMentionsAttribute($class))) {
        continue;
      }
      if ($this->classIsLoadable($class) && $this->hasToolMethod($class)) {
        $services[$id] = $class;
        // A tool instance fetches its service by ID at run time, which a
        // private service would be removed or inlined before allowing.
        $definition->setPublic(TRUE);
      }
    }
    $container->setParameter(self::PARAMETER, $services);
  }

  /**
   * Finds the class name of a definition, following parent definitions.
   *
   * Does not load the class.
   */
  private function resolveClassName(ContainerBuilder $container, Definition $definition): ?string {
    while ($definition->getClass() === NULL && $definition instanceof ChildDefinition) {
      if (!$container->hasDefinition($definition->getParent())) {
        return NULL;
      }
      $definition = $container->getDefinition($definition->getParent());
    }
    $class = $definition->getClass();
    if ($class === NULL) {
      return NULL;
    }
    $class = $container->getParameterBag()->resolveValue($class);
    return is_string($class) ? ltrim($class, '\\') : NULL;
  }

  /**
   * Whether the class file names the attribute, checked without loading it.
   *
   * A class the loader cannot locate, such as one defined at run time, is
   * treated as a candidate so it is never skipped by mistake.
   */
  private function sourceMentionsAttribute(string $class): bool {
    $file = $this->classLoader()?->findFile($class);
    if (!is_string($file) || !is_readable($file)) {
      return TRUE;
    }
    return str_contains((string) file_get_contents($file), 'ToolMethod');
  }

  /**
   * The Composer class loader registered for this process, if any.
   */
  private function classLoader(): ?ClassLoader {
    if ($this->classLoader === NULL) {
      foreach (spl_autoload_functions() as $function) {
        if (is_array($function) && $function[0] instanceof ClassLoader) {
          $this->classLoader = $function[0];
          break;
        }
      }
    }
    return $this->classLoader;
  }

  /**
   * Whether the class can be loaded.
   *
   * @phpstan-assert-if-true class-string $class
   */
  private function classIsLoadable(string $class): bool {
    try {
      return class_exists($class);
    }
    catch (\Throwable) {
      // A class whose parent or interface is missing throws while loading.
      // Such a service cannot be instantiated either, so it holds no tools.
      return FALSE;
    }
  }

  /**
   * Checks whether the class or one of its methods has #[ToolMethod].
   *
   * Non-public methods count, so discovery can report them rather than the
   * service being left out without a word.
   *
   * @param class-string $class
   *   The class to inspect.
   */
  private function hasToolMethod(string $class): bool {
    $reflection = new \ReflectionClass($class);
    if ($reflection->getAttributes(ToolMethod::class) !== []) {
      return TRUE;
    }
    foreach ($reflection->getMethods() as $method) {
      if ($method->getAttributes(ToolMethod::class) !== []) {
        return TRUE;
      }
    }
    return FALSE;
  }

}
