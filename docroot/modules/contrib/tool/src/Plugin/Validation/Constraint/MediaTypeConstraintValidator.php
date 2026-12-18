<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Accepts every value: MediaType describes a string, it does not check it.
 *
 * @internal
 *   Constraint plugin; its plugin ID in a definition's constraints is the API,
 *   the class is not.
 */
class MediaTypeConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
  }

}
