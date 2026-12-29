<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Plugin\Validation\Constraint;

use Drupal\meck_publish_checks\Fingerprint;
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
    if (!$gate->allowed($main)) {
      $this->context->buildViolation($constraint->message, ['@title' => $value->label()])->addViolation();
      return;
    }
    // Canvas saves this same object next. See PublishGate::keepApproval().
    $value->meckApproved = Fingerprint::of($main);
  }

}
