<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Canvas publishes only pages that have passed the publishing checks.
 *
 * Other forms save the page as "Ready to publish" instead. In Canvas the
 * working copy stays open, so nothing is lost there either.
 */
#[Constraint(
  id: 'MeckPublishChecks',
  label: new TranslatableMarkup('Publishing checks', [], ['context' => 'Validation']),
  type: ['entity'],
)]
class PublishChecksConstraint extends SymfonyConstraint {

  public string $message = 'Not published: "@title" has not passed the publishing checks yet.';

}
