<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'amazon' platform.
 */
#[Platform(
  id: 'amazon',
  name: new TranslatableMarkup('Amazon'),
  urlPrefix: 'https://www.amazon.com/',
)]
class Amazon extends PlatformBase {

}
