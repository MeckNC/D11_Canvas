<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Plugin\Validation\Constraint;

use Drupal\node\NodeInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Asks the publish gate, when Canvas publishes.
 */
class PublishChecksConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof NodeInterface || \Drupal::routeMatch()->getRouteName() !== 'canvas.api.auto-save.post') {
      return;
    }
    $gate = \Drupal::service('meck_publish_checks.gate');
    $main = $value->getUntranslated();
    if (!$gate->goesLive($value) && !$gate->goesLive($main) && !$gate->publishesInCanvas($main)) {
      return;
    }
    $allowed = $gate->allowed($main);
    // Canvas saves the page next. See PublishGate::keepApproval().
    $gate->clear($main, $allowed);
    if (!$allowed) {
      $this->context->buildViolation($constraint->message, ['@title' => $value->label()])->addViolation();
    }
  }

}
