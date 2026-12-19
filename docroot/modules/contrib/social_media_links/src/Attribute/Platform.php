<?php

declare(strict_types=1);

namespace Drupal\social_media_links\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a platform attribute object.
 *
 * Plugin namespace: Plugin\SocialMediaLinks\Platform.
 *
 * @see \Drupal\social_media_links\PlatformInterface
 * @see \Drupal\social_media_links\PlatformBase
 * @see \Drupal\social_media_links\SocialMediaLinksPlatformManager
 * @see plugin_api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class Platform extends Plugin {

  /**
   * Constructs a Platform attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $name
   *   The name of the platform.
   * @param string|null $iconName
   *   (optional) The name of the icon. In most cases it is equal to the ID of
   *   the platform, which is used when no icon name is set.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $fieldDescription
   *   (optional) The description for the platform value field.
   * @param string|null $urlPrefix
   *   (optional) The URL prefix of the platform.
   * @param string|null $urlSuffix
   *   (optional) The URL suffix of the platform.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   (optional) A description of the platform.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup $name,
    public readonly ?string $iconName = NULL,
    public readonly ?TranslatableMarkup $fieldDescription = NULL,
    public readonly ?string $urlPrefix = NULL,
    public readonly ?string $urlSuffix = NULL,
    public readonly ?TranslatableMarkup $description = NULL,
    public readonly ?string $deriver = NULL,
  ) {}

}
