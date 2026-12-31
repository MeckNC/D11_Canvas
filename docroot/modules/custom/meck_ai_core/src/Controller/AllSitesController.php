<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core\Controller;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\meck_ai_core\AllSites;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The parent site's on or off for the AI of every site. Never cached.
 */
final class AllSitesController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    #[Autowire(service: 'meck_ai_core.all_sites')]
    private readonly AllSites $allSites,
  ) {}

  public function feed(): JsonResponse {
    if (!$this->allSites->isParent()) {
      throw new NotFoundHttpException();
    }
    return new JsonResponse($this->allSites->feed(), 200, ['Cache-Control' => 'no-store, private']);
  }

}
