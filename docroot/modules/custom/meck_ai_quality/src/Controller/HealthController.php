<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * "Check now" in the County AI Center (A12).
 */
final class HealthController extends ControllerBase {

  /**
   * Runs the health checks and goes back to the AI Center.
   */
  public function now(): RedirectResponse {
    try {
      \Drupal::service('meck_ai_quality.health')->run();
      $this->messenger()->addStatus($this->t('The site was checked.'));
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addWarning($this->t('The site was not checked: @reason.', ['@reason' => $e->getMessage()]));
    }
    return $this->redirect('meck_ai_core.center');
  }

}
