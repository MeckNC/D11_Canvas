<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolProperty;

/**
 * A getter-based value object, the shape of Dries's photo album classes.
 */
final class Image {

  public function __construct(
    private readonly string $title,
    private readonly string $url,
    private readonly ?string $caption = NULL,
    private readonly int $width = 0,
    private readonly int $height = 0,
    private readonly ?int $date = NULL,
    private readonly ?string $credit = NULL,
  ) {}

  /**
   * Gets the title.
   */
  #[ToolProperty(example: 'Sunrise over the lake')]
  public function getTitle(): string {
    return $this->title;
  }

  /**
   * Gets the image page.
   *
   * @return string
   *   The image's own page. Absolute, so a client on another origin can
   *   follow it.
   */
  #[ToolProperty(data_type: 'uri')]
  public function getUrl(): string {
    return $this->url;
  }

  /**
   * Gets the caption.
   *
   * @return string|null
   *   Inline prose, or NULL when the image has none.
   */
  #[ToolProperty(media_type: 'text/html')]
  public function getCaption(): ?string {
    return $this->caption;
  }

  /**
   * When the photo was taken, or NULL when the file carries no date.
   */
  #[ToolProperty(data_type: 'timestamp')]
  public function getDate(): ?int {
    return $this->date;
  }

  /**
   * Who took the photo, when the file says.
   */
  #[ToolProperty(omit_when_null: TRUE)]
  public function getCredit(): ?string {
    return $this->credit;
  }

  /**
   * Whether the image is wider than it is tall. Unmarked, so not published.
   */
  public function isLandscape(): bool {
    return $this->width > $this->height;
  }

  /**
   * Whether the image has a caption.
   */
  #[ToolProperty]
  public function hasCaption(): bool {
    return $this->caption !== NULL;
  }

  #[ToolProperty]
  // phpcs:ignore Drupal.Commenting.FunctionComment.Missing
  public function getWidth(): int {
    return $this->width;
  }

  /**
   * How many times getExpensive() ran, so tests can prove it did not.
   */
  public static int $expensiveCalls = 0;

  /**
   * A getter that would query or read the filesystem in a real class.
   */
  #[ToolProperty]
  public function getExpensive(): string {
    self::$expensiveCalls++;
    return 'expensive';
  }

  /**
   * Returns a copy with another title. Fluent, so not a member.
   */
  public function withTitle(string $title): static {
    return new static($title, $this->url, $this->caption, $this->width, $this->height, $this->date, $this->credit);
  }

  /**
   * Not a member: does not look like a getter.
   */
  public function toArray(): array {
    return ['title' => $this->title, 'url' => $this->url];
  }

}
