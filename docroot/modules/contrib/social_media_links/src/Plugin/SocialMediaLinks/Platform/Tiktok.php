<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'tiktok' platform.
 */
#[Platform(
  id: 'tiktok',
  name: new TranslatableMarkup('TikTok'),
  urlPrefix: 'https://www.tiktok.com/',
)]
class Tiktok extends PlatformBase {
}
