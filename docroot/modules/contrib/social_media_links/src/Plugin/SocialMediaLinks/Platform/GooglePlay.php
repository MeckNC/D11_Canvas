<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'GooglePlay' platform.
 */
#[Platform(
  id: 'googleplay',
  name: new TranslatableMarkup('Google Play'),
  urlPrefix: 'https://play.google.com/',
)]
class GooglePlay extends PlatformBase {
}
