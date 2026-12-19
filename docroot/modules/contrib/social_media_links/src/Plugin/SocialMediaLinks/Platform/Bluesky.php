<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'bluesky' platform.
 */
#[Platform(
  id: 'bluesky',
  name: new TranslatableMarkup('Bluesky'),
  urlPrefix: 'https://bsky.app/profile/',
)]
class Bluesky extends PlatformBase {}
