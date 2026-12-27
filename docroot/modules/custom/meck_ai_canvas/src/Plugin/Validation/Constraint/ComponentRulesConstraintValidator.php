<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas\Plugin\Validation\Constraint;

use Drupal\canvas\Entity\JavaScriptComponent;
use Drupal\meck_ai_canvas\ComponentRules;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Names each County rule a component breaks.
 */
class ComponentRulesConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof JavaScriptComponent) {
      return;
    }
    $value = $value->toArray();
    foreach (ComponentRules::problems((string) ($value['js']['original'] ?? ''), (string) ($value['css']['original'] ?? ''), (array) ($value['props'] ?? [])) as $problem) {
      $this->context->buildViolation($problem)->atPath('js')->addViolation();
    }
  }

}
