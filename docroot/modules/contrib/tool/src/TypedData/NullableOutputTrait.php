<?php

declare(strict_types=1);

namespace Drupal\tool\TypedData;

/**
 * Lets an output definition say that a present value may be null.
 *
 * JSON Schema keeps key presence (the parent's required list) apart from
 * nullability (null in the property's type). required covers the first; this
 * trait covers the second. It defaults to FALSE: null means absence, so an
 * optional output holding null is left out of the result and a required one
 * is missing. Declaring TRUE makes null a value the output carries
 * (#3583043).
 *
 * @internal
 *   Shared implementation of the definition classes; not a public API.
 */
trait NullableOutputTrait {

  /**
   * Whether the output may hold null when it is present.
   *
   * @return bool
   *   TRUE when null is a value this output carries; FALSE, the default,
   *   when null means the output is absent.
   */
  public function isNullable(): bool {
    return $this->definition['nullable'] ?? FALSE;
  }

  /**
   * Sets whether the output may hold null when it is present.
   *
   * @param bool $nullable
   *   TRUE to allow null.
   *
   * @return static
   *   The definition.
   */
  public function setNullable(bool $nullable = TRUE): static {
    $this->definition['nullable'] = $nullable;
    return $this;
  }

}
