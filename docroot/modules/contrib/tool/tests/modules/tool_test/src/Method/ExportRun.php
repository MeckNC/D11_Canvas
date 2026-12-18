<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

/**
 * An export run with no #[ToolProperty], as a domain class would have.
 */
final class ExportRun {

  /**
   * Constructs an ExportRun.
   *
   * @param string $langcode
   *   The language that was exported.
   * @param \Drupal\tool_test\Method\ExportedDocument[] $documents
   *   The files that were written.
   * @param string $directory
   *   Where the files were written. Internal, never published.
   */
  public function __construct(
    public readonly string $langcode,
    public readonly array $documents,
    public readonly string $directory,
  ) {}

}
