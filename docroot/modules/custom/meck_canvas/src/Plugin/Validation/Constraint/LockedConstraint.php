<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Locked page parts stay as they are (0.30.0).
 *
 * @see \Drupal\meck_canvas\Locks
 */
#[Constraint(
  id: 'MeckCanvasLocked',
  label: new TranslatableMarkup('Locked page parts stay as they are', [], ['context' => 'Validation']),
  type: ['entity'],
)]
class LockedConstraint extends SymfonyConstraint {
}
