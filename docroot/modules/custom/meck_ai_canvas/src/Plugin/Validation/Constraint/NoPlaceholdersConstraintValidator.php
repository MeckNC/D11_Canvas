<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas\Plugin\Validation\Constraint;

use Drupal\meck_ai_canvas\Placeholders;
use Drupal\node\NodeInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Names the placeholders left on an AI draft that is being published.
 */
class NoPlaceholdersConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if ($value instanceof NodeInterface && ($problem = Placeholders::problem($value)) !== NULL) {
      $this->context->buildViolation($problem)->atPath('title')->addViolation();
    }
  }

}
