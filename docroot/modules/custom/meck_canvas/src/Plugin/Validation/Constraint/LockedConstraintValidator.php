<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Validation\Constraint;

use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\meck_canvas\Locks;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Refuses changes to locked page parts by people who may not lock (0.30.0).
 */
class LockedConstraintValidator extends ConstraintValidator {

  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof FieldableEntityInterface || $value->isNew() || \Drupal::currentUser()->hasPermission(Locks::PERMISSION) || !Locks::get($value)) {
      return;
    }
    $original = \Drupal::entityTypeManager()->getStorage($value->getEntityTypeId())->loadUnchanged($value->id());
    if (!$original instanceof FieldableEntityInterface) {
      return;
    }
    if ($original->isTranslatable() && $original->hasTranslation($value->language()->getId())) {
      $original = $original->getTranslation($value->language()->getId());
    }
    foreach (Locks::changed($value, $original) as $label) {
      $this->context->buildViolation('“@label” is locked by an administrator. Undo your changes to it before publishing.', ['@label' => $label !== '' ? $label : 'A locked part'])
        ->addViolation();
    }
  }

}
