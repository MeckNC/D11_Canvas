<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

/**
 * One exported file, with no #[ToolProperty], as a domain class would have.
 */
final class ExportedDocument {

  /**
   * Constructs an ExportedDocument.
   *
   * @param string $uri
   *   The URI of the written file.
   * @param string[] $problems
   *   What the post-write check found wrong with the file.
   * @param string $checksum
   *   The file checksum. Internal, never published.
   */
  public function __construct(
    public readonly string $uri,
    public readonly array $problems,
    public readonly string $checksum,
  ) {}

}
