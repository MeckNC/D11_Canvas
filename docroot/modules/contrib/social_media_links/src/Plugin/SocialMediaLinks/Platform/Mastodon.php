<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'Mastodon' platform.
 */
#[Platform(
  id: 'mastodon',
  name: new TranslatableMarkup('Mastodon'),
  urlPrefix: 'https://',
)]
class Mastodon extends PlatformBase {}
