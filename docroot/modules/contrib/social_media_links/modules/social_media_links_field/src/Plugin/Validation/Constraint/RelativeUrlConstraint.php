<?php

declare(strict_types=1);

namespace Drupal\social_media_links_field\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint as ConstraintAttribute;
use Symfony\Component\Validator\Constraint;

/**
 * Rejects a full URL as the value of a platform that has a URL prefix.
 *
 * The widgets already enforce this through the platform's validateValue()
 * callback. This constraint covers values that do not pass through a widget,
 * such as entities written through JSON:API or REST.
 *
 * @Constraint(
 *   id = "social_media_relative_url",
 *   label = @Translation("Only relative url", context = "Validation"),
 * )
 */
#[ConstraintAttribute(
  id: 'social_media_relative_url',
  label: new TranslatableMarkup('Only relative url', [], ['context' => 'Validation'])
)]
final class RelativeUrlConstraint extends Constraint {

  /**
   * The default violation message.
   *
   * @var string
   */
  public $message = 'The entered value %value is a URL. You should enter only the relative part, the URL prefix is automatically prepended.';

}
