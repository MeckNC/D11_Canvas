<?php

declare(strict_types=1);

namespace Drupal\meck_component_base\Routing;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\meck_component_base\Controller\HeroPhotoController;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Routing\Route;

/**
 * The address of the hero photos, in this site's own files folder.
 */
final class HeroPhotoRoutes implements ContainerInjectionInterface {

  public function __construct(protected StreamWrapperManagerInterface $wrappers) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('stream_wrapper_manager'));
  }

  /**
   * The route.
   */
  public function routes(): array {
    return [
      'meck_component_base.hero_photo' => new Route(
        '/' . $this->wrappers->getViaScheme('public')->getDirectoryPath() . '/meck-hero/{name}',
        ['_controller' => HeroPhotoController::class . '::send'],
        ['_access' => 'TRUE', 'name' => '[0-9a-f]{24}\.webp'],
      ),
    ];
  }

}
