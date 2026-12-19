<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'patreon' platform.
 */
#[Platform(
  id: 'patreon',
  name: new TranslatableMarkup('Patreon'),
  urlPrefix: 'https://www.patreon.com/',
)]
class Patreon extends PlatformBase {

}
