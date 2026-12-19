<?php

declare(strict_types=1);

namespace Drupal\social_media_links\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;

/**
 * Defines an iconset attribute object.
 *
 * Plugin namespace: Plugin\SocialMediaLinks\Iconset.
 *
 * @see \Drupal\social_media_links\IconsetInterface
 * @see \Drupal\social_media_links\IconsetBase
 * @see \Drupal\social_media_links\SocialMediaLinksIconsetManager
 * @see plugin_api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class Iconset extends Plugin {

  /**
   * Constructs an Iconset attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param string $name
   *   The name of the iconset.
   * @param string|null $publisher
   *   (optional) The name of the publisher.
   * @param string|null $publisherUrl
   *   (optional) The URL of the website of the publisher.
   * @param string|null $downloadUrl
   *   (optional) The URL to download the iconset.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly string $name,
    public readonly ?string $publisher = NULL,
    public readonly ?string $publisherUrl = NULL,
    public readonly ?string $downloadUrl = NULL,
    public readonly ?string $deriver = NULL,
  ) {}

}
