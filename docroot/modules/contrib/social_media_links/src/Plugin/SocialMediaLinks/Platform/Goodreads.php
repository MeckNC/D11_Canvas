<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'goodreads' platform.
 */
#[Platform(
  id: 'goodreads',
  name: new TranslatableMarkup('Goodreads'),
  urlPrefix: 'https://www.goodreads.com/',
)]
class Goodreads extends PlatformBase {
}
