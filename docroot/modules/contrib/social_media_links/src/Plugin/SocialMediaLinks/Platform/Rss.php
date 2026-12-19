<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;

/**
 * Provides 'rss' platform.
 */
#[Platform(
  id: 'rss',
  name: new TranslatableMarkup('RSS'),
)]
class Rss extends Contact {

}
