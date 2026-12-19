<?php

declare(strict_types=1);

namespace Drupal\social_media_links\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations that act on every page.
 */
final class SocialMediaLinksPageHooks {

  /**
   * Implements hook_page_attachments().
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $attachments['#attached']['library'][] = 'social_media_links/social_media_links.theme';
  }

}
