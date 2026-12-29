<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\meck_publish_checks\Plugin\Validation\Constraint\CanvasModerationStateConstraint;

/**
 * "Publish" in Canvas works for a page that is ready to publish.
 *
 * On its own, because constraints are read early, before the checks and their
 * AI service are needed.
 */
final class ConstraintHooks {

  #[Hook('validation_constraint_alter')]
  public function alter(array &$definitions): void {
    if (isset($definitions['ModerationState'])) {
      $definitions['ModerationState']['class'] = CanvasModerationStateConstraint::class;
    }
  }

}
