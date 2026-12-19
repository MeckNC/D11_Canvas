<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'twitter' platform.
 */
#[Platform(
  id: 'twitter',
  name: new TranslatableMarkup('X'),
  iconName: 'x-twitter',
  description: new TranslatableMarkup('Previously known as Twitter.'),
  urlPrefix: 'https://x.com/',
)]
class Twitter extends PlatformBase {}
