<?php

namespace Drupal\jsonapi_extras\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * The constraint object.
 */
#[Constraint(
  id: 'jsonapi_extras__duplicate_field',
  label: new TranslatableMarkup('Duplicate field', [], ['context' => 'Validation'])
)]
class DuplicateFieldConstraint extends SymfonyConstraint {

  /**
   * The error message for the constraint.
   *
   * @var string
   */
  public $message = 'The override must be unique.';

}
