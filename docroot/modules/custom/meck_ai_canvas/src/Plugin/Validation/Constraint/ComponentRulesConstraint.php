<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * A component written in Canvas follows the County rules.
 */
#[Constraint(
  id: 'MeckComponentRules',
  label: new TranslatableMarkup('County component rules', [], ['context' => 'Validation']),
)]
class ComponentRulesConstraint extends SymfonyConstraint {
}
