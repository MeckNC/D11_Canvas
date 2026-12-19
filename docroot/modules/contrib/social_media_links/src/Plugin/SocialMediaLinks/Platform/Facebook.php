<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'facebook' platform.
 */
#[Platform(
  id: 'facebook',
  name: new TranslatableMarkup('Facebook'),
  urlPrefix: 'https://www.facebook.com/',
)]
class Facebook extends PlatformBase {}
