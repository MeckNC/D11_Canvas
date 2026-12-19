<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Validation\Constraint;

use Drupal\content_translation\Plugin\Validation\Constraint\ContentTranslationSynchronizedFieldsConstraint;

/**
 * Core's synchronized-fields rule, minus Canvas pages (0.25.0).
 *
 * Replaces ContentTranslationSynchronizedFields (meck_canvas's
 * validation_constraint_alter hook) so the rule is skipped for entities with
 * a Canvas layout.
 *
 * @see \Drupal\meck_canvas\Plugin\Validation\Constraint\CanvasSynchronizedFieldsConstraintValidator
 */
class CanvasSynchronizedFieldsConstraint extends ContentTranslationSynchronizedFieldsConstraint {

  /**
   * {@inheritdoc}
   */
  public function validatedBy(): string {
    return CanvasSynchronizedFieldsConstraintValidator::class;
  }

}
