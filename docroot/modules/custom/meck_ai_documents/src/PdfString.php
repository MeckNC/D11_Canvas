<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

/**
 * A string in a PDF, as bytes.
 */
final class PdfString {

  public function __construct(public readonly string $bytes) {}

}
