<?php

namespace Drupal\crop\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Supports validating crop type aspect ratio.
 */
#[Constraint(
  id: 'CropTypeAspectRatioValidation',
  label: new TranslatableMarkup('Crop Type aspect ratio', [], ['context' => 'Validation']),
)]
class CropTypeAspectRatioValidationConstraint extends SymfonyConstraint {

  /**
   * The default violation message.
   *
   * @var string
   */
  public $message = 'Invalid aspect ratio format. Should be defined in H:W form.';

}
