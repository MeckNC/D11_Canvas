<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'slideshare' platform.
 */
#[Platform(
  id: 'slideshare',
  name: new TranslatableMarkup('SlideShare'),
  urlPrefix: 'https://www.slideshare.net/',
)]
class Slideshare extends PlatformBase {}
