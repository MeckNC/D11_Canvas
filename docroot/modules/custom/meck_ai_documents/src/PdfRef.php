<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

/**
 * A reference to another object in a PDF.
 */
final class PdfRef {

  public function __construct(public readonly int $number) {}

}
