<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\meck_canvas\Glossary;
use Drupal\meck_canvas\GlossarySync;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The glossary feed, on the parent site only (0.27.0).
 *
 * Holds only translation terms and County names: no personal data.
 */
final class GlossaryFeedController {

  public function feed(): CacheableJsonResponse {
    if (!GlossarySync::isParent()) {
      throw new NotFoundHttpException();
    }
    $response = new CacheableJsonResponse(GlossarySync::feed());
    $response->addCacheableDependency((new CacheableMetadata())
      ->setCacheTags(['config:' . Glossary::CONFIG])
      ->setCacheMaxAge(300));
    return $response;
  }

}
