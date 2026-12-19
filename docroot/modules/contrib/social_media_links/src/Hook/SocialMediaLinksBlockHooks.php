<?php

declare(strict_types=1);

namespace Drupal\social_media_links\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for the Social Media Links block.
 */
final class SocialMediaLinksBlockHooks {

  /**
   * Implements hook_preprocess_HOOK() for block.html.twig.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(&$variables): void {
    if ($variables['plugin_id'] === 'social_media_links_block') {
      // Ensure that the css class "block-social-media-links" always exist,
      // no mather was theme is used. Because our styles use this class.
      $variables['attributes']['class'][] = 'block-social-media-links';
    }
  }

}
