<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Controller;

use Drupal\meck_canvas\Picker;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * The "+ Add" picker's list (0.29.0).
 */
final class PickerController {

  public function data(): JsonResponse {
    $response = new JsonResponse(Picker::data());
    $response->setPrivate();
    $response->setMaxAge(300);
    return $response;
  }

}
