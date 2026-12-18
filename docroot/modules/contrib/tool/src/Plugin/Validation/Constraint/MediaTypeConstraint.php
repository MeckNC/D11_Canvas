<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;
use Symfony\Component\Validator\Exception\MissingOptionsException;

/**
 * Says what a string contains, such as "text/html" or "text/markdown".
 *
 * An annotation, not an assertion. JSON Schema's "contentMediaType" keyword
 * describes a string and validates nothing, and this constraint is the same:
 * its validator accepts every value. It is carried as a constraint because
 * the constraints array is the one channel an input or output definition
 * has for facts about a value beyond its type, and the normalizer reads it
 * from there to emit the keyword. A consumer walking the constraints array
 * to enforce them can skip it.
 *
 * With it, a front end can tell a caption that carries markup from a title
 * that does not, and a model knows which strings are safe to quote verbatim.
 * It does not make markup safe to render: a consumer still filters a
 * "text/html" value, for example through a text format or Xss::filterAdmin().
 *
 * The media type describes the string's own content, not the resource a URI
 * points to. JSON Schema defines contentMediaType only for the former; Drupal
 * Canvas also reads it on URIs as the target's media type, such as "image/*".
 *
 * @code
 * 'constraints' => ['MediaType' => ['type' => 'text/html']]
 * @endcode
 * @internal
 *   Constraint plugin; its plugin ID in a definition's constraints is the API,
 *   the class is not.
 */
#[Constraint(
  id: 'MediaType',
  label: new TranslatableMarkup('Media type', [], ['context' => 'Validation']),
)]
class MediaTypeConstraint extends SymfonyConstraint {

  /**
   * The media type, such as "text/html".
   */
  public string $type;

  /**
   * Constructs the constraint from plugin configuration.
   *
   * Cores without named-argument support (Drupal 10) pass the whole options
   * array as the first positional argument, so it is accepted and unpacked
   * here; cores with it (11.x) spread the options as named arguments.
   */
  #[HasNamedArguments]
  public function __construct(mixed $type = NULL, ?array $groups = NULL, mixed $payload = NULL) {
    if (is_array($type)) {
      $type = $type['type'] ?? NULL;
    }
    if (!is_string($type) || $type === '') {
      throw new MissingOptionsException(sprintf('The option "type" must be set for constraint "%s".', static::class), ['type']);
    }
    $this->type = $type;
    parent::__construct(NULL, $groups, $payload);
  }

}
