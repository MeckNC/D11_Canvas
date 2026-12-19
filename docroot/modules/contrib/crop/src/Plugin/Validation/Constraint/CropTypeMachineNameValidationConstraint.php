<?php

namespace Drupal\crop\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Supports validating crop type machine name.
 */
#[Constraint(
  id: 'CropTypeMachineNameValidation',
  label: new TranslatableMarkup('Crop Type machine name', [], ['context' => 'Validation']),
)]
class CropTypeMachineNameValidationConstraint extends SymfonyConstraint {

  /**
   * The default violation message.
   *
   * @var string
   */
  public $message = 'Invalid machine-readable name.';

}
