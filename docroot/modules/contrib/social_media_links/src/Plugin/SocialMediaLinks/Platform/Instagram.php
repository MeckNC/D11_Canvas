<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'instagram' platform.
 */
#[Platform(
  id: 'instagram',
  name: new TranslatableMarkup('Instagram'),
  urlPrefix: 'https://www.instagram.com/',
)]
class Instagram extends PlatformBase {}
