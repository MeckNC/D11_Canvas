<?php

declare(strict_types=1);

namespace Drupal\tool;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\tool\DependencyInjection\ToolMethodPass;

/**
 * Registers the compiler pass that finds #[ToolMethod] attributed services.
 *
 * @internal
 *   Service provider wiring; not a public API.
 */
final class ToolServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    $container->addCompilerPass(new ToolMethodPass());
  }

}
