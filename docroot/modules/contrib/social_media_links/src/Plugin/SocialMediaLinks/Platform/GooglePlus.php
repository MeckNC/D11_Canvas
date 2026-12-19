<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'GooglePlus' platform.
 */
#[Platform(
  id: 'googleplus',
  name: new TranslatableMarkup('Google+'),
  urlPrefix: 'https://plus.google.com/',
)]
class GooglePlus extends PlatformBase {}
