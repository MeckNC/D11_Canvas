<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Plugin\Validation\Constraint;

use Drupal\content_moderation\Plugin\Validation\Constraint\ModerationStateConstraintValidator;
use Drupal\node\NodeInterface;
use Symfony\Component\Validator\Constraint;

/**
 * Lets Canvas publish a page that keeps the state it has.
 *
 * Canvas checks the page with its old state, and the save then publishes it.
 * There is no step from "Ready to publish" to itself, so core refused every
 * edit of a ready page.
 */
class CanvasModerationStateConstraintValidator extends ModerationStateConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate($value, Constraint $constraint): void {
    $node = $value->getEntity();
    if ($node instanceof NodeInterface && !$value->isEmpty() && \Drupal::service('meck_publish_checks.gate')->keepsStateInCanvas($node->getUntranslated())) {
      return;
    }
    parent::validate($value, $constraint);
  }

}
