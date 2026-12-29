<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Plugin\Validation\Constraint;

use Drupal\content_moderation\Plugin\Validation\Constraint\ModerationStateConstraint;

/**
 * Core's check of the workflow step, which knows what "Publish" in Canvas does.
 *
 * It takes the place of core's own. See ConstraintHooks.
 */
class CanvasModerationStateConstraint extends ModerationStateConstraint {}
