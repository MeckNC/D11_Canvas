<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'Flickr' platform.
 */
#[Platform(
  id: 'flickr',
  name: new TranslatableMarkup('Flickr'),
  urlPrefix: 'https://www.flickr.com/photos/',
)]
class Flickr extends PlatformBase {}
