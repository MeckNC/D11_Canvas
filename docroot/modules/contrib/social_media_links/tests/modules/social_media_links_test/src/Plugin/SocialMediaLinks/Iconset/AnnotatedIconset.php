<?php

declare(strict_types=1);

namespace Drupal\social_media_links_test\Plugin\SocialMediaLinks\Iconset;

use Drupal\social_media_links\IconsetBase;
use Drupal\social_media_links\IconsetInterface;

/**
 * Provides an iconset that is declared with an annotation only.
 *
 * @Iconset(
 *   id = "social_media_links_test_annotated",
 *   name = "Annotated iconset",
 *   publisher = "Example",
 *   publisherUrl = "https://example.com/",
 *   downloadUrl = "https://example.com/download",
 * )
 */
final class AnnotatedIconset extends IconsetBase implements IconsetInterface {

  /**
   * {@inheritdoc}
   */
  public function getStyle() {
    return ['normal' => 'Normal'];
  }

  /**
   * {@inheritdoc}
   */
  public function getIconPath($icon_name, $style) {
    return 'icons/' . $icon_name . '.png';
  }

}
