<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * An AI draft is not published with facts still missing.
 */
#[Constraint(
  id: 'MeckAiNoPlaceholders',
  label: new TranslatableMarkup('No placeholders on a published page', [], ['context' => 'Validation']),
  type: ['entity'],
)]
class NoPlaceholdersConstraint extends SymfonyConstraint {
}
