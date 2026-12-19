<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'soundcloud' platform.
 */
#[Platform(
  id: 'soundcloud',
  name: new TranslatableMarkup('SoundCloud'),
  urlPrefix: 'https://soundcloud.com/',
)]
class Soundcloud extends PlatformBase {}
