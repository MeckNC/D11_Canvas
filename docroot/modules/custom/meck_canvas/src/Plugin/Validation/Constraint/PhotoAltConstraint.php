<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Every Canvas photo has alt text or is marked decorative (0.24.0).
 *
 * @see \Drupal\meck_canvas\PhotoAlt
 */
#[Constraint(
  id: 'MeckCanvasPhotoAlt',
  label: new TranslatableMarkup('Canvas photos have alt text', [], ['context' => 'Validation']),
  type: ['entity'],
)]
class PhotoAltConstraint extends SymfonyConstraint {
}
